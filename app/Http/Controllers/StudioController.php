<?php

namespace App\Http\Controllers;

use App\Jobs\RunStudioGraph;
use App\Models\Project;
use App\Models\StudioAsset;
use App\Models\StudioRun;
use App\Models\Workflow;
use App\Models\WorkflowVersion;
use App\Services\ClaudePrompt;
use App\Services\StudioEngine;
use App\Services\StudioProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Process\Process;
use ZipArchive;

class StudioController extends Controller
{
    public function index(): View
    {
        $workflows = Workflow::with(['versions' => fn ($q) => $q->whereNotNull('published_at')->orderByDesc('version')])->get()->filter(fn ($w) => isset($w->versions->first()?->input_schema['studio']));

        return view('studio.index', compact('workflows'));
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $rules = ['title' => 'required|string|max:160', 'brief' => 'required|string|max:12000', 'audience' => 'required|string|max:2000', 'language' => ['required', Rule::in(['English', 'Spanish'])], 'workflow_version_id' => ['required', Rule::exists('workflow_versions', 'id')->whereNotNull('published_at')]];
        foreach (['intake', 'creative', 'validator', 'assembler'] as $role) {
            $rules["models.$role.provider"] = ['required', Rule::in(['anthropic', 'openai', 'grok'])];
            $rules["models.$role.model"] = ['nullable', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._:\/-]+$/'];
        }
        $data = $request->validate($rules);
        $version = WorkflowVersion::findOrFail($data['workflow_version_id']);
        abort_unless(isset($version->input_schema['studio']), 422);
        $project = Project::create(['user_id' => $request->user()->id, 'title' => $data['title'], 'brief' => $data['brief'], 'provider' => $data['models']['creative']['provider'], 'workflow_version_id' => $version->id, 'settings' => ['audience' => $data['audience'], 'language' => $data['language'], 'models' => $data['models'], 'studio' => true]]);

        if ($request->expectsJson()) {
            return response()->json(['project_url' => route('studio.show', $project), 'upload_url' => route('studio.upload', $project)], 201);
        }

        return redirect()->route('studio.show', $project)->with('success', 'Brief saved. Add your asset pack, then start production.');
    }

    public function show(Request $request, Project $project, StudioEngine $engine): View
    {
        $this->own($request, $project);
        $assets = StudioAsset::where('project_id', $project->id)->orderBy('id')->get();
        $runs = StudioRun::where('project_id', $project->id)->latest()->orderByDesc('id')->get();
        $run = $request->integer('run') ? $runs->firstWhere('id', $request->integer('run')) : $runs->first();
        $characterAssets = $assets->where('kind', 'character')->whereIn('id', collect($run?->input['assets'] ?? [])->where('kind', 'character')->pluck('id'));
        $uploadedCharacters = $assets->where('kind', 'character')->whereIn('id', $project->settings['character_asset_ids'] ?? []);
        $libraryAssets = $assets->whereNotIn('id', $project->settings['superseded_asset_ids'] ?? [])->whereNotIn('kind', ['character', 'voiceover'])->concat($uploadedCharacters->isNotEmpty() ? $uploadedCharacters : $characterAssets)->sortBy('id')->values();
        $assets = $assets->whereNotIn('id', $project->settings['superseded_asset_ids'] ?? []);
        $deliverable = $run && ! empty($run->result['deliverable']) ? app(ClaudePrompt::class)->forChat($run->result['deliverable']) : null;
        $workflow = $project->workflowVersion->input_schema['studio'];
        $configuration = $engine->configurationErrors($project->settings['models'], $workflow['slug'], ($project->settings['audio_source'] ?? '') === 'uploaded');
        $voiceoverAsset = $assets->where('kind', 'voiceover')->firstWhere('id', $project->settings['voiceover_asset_id'] ?? null);
        if (($project->settings['audio_source'] ?? '') === 'uploaded' && ! $voiceoverAsset) {
            $configuration[] = 'Upload your voiceover before starting production.';
        }
        $progress = $run && is_file($run->directory().'/progress.json') ? json_decode(file_get_contents($run->directory().'/progress.json'), true) : null;
        $usageByRun = $runs->mapWithKeys(function (StudioRun $history): array {
            $path = $history->directory().'/usage.jsonl';

            return [$history->id => is_file($path) ? array_values(array_filter(array_map(fn ($line) => json_decode($line, true), file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES)), 'is_array')) : []];
        });
        $usage = $usageByRun->get($run?->id, []);
        $meter = app(StudioProgress::class);
        $cost = $meter->cost($usage);
        $projectCost = $meter->cost($usageByRun->flatten(1)->all());
        $baseline = [];
        foreach ($runs->where('status', 'complete')->where('id', '!=', $run?->id) as $previous) {
            if ($usageByRun->get($previous->id)) {
                $baseline = $usageByRun->get($previous->id);
                break;
            }
        }
        $forecast = $run ? $meter->forecast($run->input, $baseline) : null;

        return view('studio.show', compact('project', 'assets', 'runs', 'run', 'workflow', 'configuration', 'progress', 'usage', 'characterAssets', 'uploadedCharacters', 'deliverable', 'cost', 'forecast', 'libraryAssets', 'projectCost', 'voiceoverAsset'));
    }

    public function progress(Request $request, Project $project, StudioRun $run, StudioEngine $engine): JsonResponse
    {
        $this->own($request, $project);
        abort_unless($run->project_id === $project->id, 404);
        $request->merge(['run' => $run->id]);
        $data = $this->show($request, $project, $engine)->getData();

        return response()->json(['status' => $run->status, 'html' => view('studio.progress', $data)->render(), 'project_cost_html' => view('studio.project-cost', $data)->render()]);
    }

    public function configure(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        $rules = [];
        foreach (['intake', 'creative', 'validator', 'assembler'] as $role) {
            $rules["models.$role.provider"] = ['required', Rule::in(['anthropic', 'openai', 'grok'])];
            $rules["models.$role.model"] = ['required', 'string', 'max:120', 'regex:/^[a-zA-Z0-9._:\/-]+$/'];
        }
        $data = $request->validate($rules);
        $project->update(['settings' => array_merge($project->settings, ['models' => $data['models']])]);

        return back()->with('success', 'Model choices saved for future runs. Existing runs keep their original selections.');
    }

    public function upload(Request $request, Project $project): JsonResponse|RedirectResponse
    {
        $this->own($request, $project);
        $request->validate(['kind' => ['required', Rule::in(['product', 'reference', 'footage', 'final', 'character', 'media', 'voiceover'])], 'files' => 'required|array|min:1|max:7']);
        $kind = $request->string('kind')->toString();
        if ($kind === 'media') {
            $request->validate(['files' => 'required|array|size:1', 'files.*' => 'required|file|mimetypes:image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime|max:102400']);
            $kind = str_starts_with(array_values($request->file('files'))[0]->getMimeType(), 'image/') ? 'product' : 'footage';
        }
        $request->validate(['files' => 'required|array|min:1|max:'.($kind === 'character' ? 7 : 5)]);
        if ($kind === 'voiceover') {
            $request->validate(['files' => 'required|array|size:1', 'files.*' => 'required|file|mimetypes:audio/mpeg,audio/mp3,audio/wav,audio/x-wav,audio/vnd.wave,audio/mp4,audio/x-m4a,video/mp4,audio/ogg,video/webm,audio/webm|max:51200']);
            $this->validateVoiceover(array_values($request->file('files'))[0]->getRealPath());
        } else {
            $request->validate(['files.*' => $kind === 'character' ? 'required|file|mimetypes:image/png|max:10240|dimensions:max_width=10000,max_height=10000' : ($kind === 'product' ? 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:10240|dimensions:max_width=10000,max_height=10000' : 'required|file|mimetypes:video/mp4,video/webm,video/quicktime|max:102400')]);
        }
        if (! in_array($kind, ['product', 'character']) && count($request->file('files')) !== 1) {
            throw ValidationException::withMessages(['files' => 'Upload one video at a time.']);
        }
        $uploaded = DB::transaction(function () use ($request, $project, $kind): array {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $characterIds = $project->settings['character_asset_ids'] ?? [];
            if ($kind === 'character' && count($characterIds) + count($request->file('files')) > 7) {
                throw ValidationException::withMessages(['files' => 'A project can use up to 7 character PNGs. Use workflow defaults to clear this selection before uploading a replacement set.']);
            }
            abort_if(StudioAsset::where('project_id', $project->id)->count() + count($request->file('files')) > 50, 422, 'This project has reached its 50-file limit.');
            if ($kind === 'product' && StudioAsset::where('project_id', $project->id)->where('kind', 'product')->whereNotIn('id', $project->settings['superseded_asset_ids'] ?? [])->count() + count($request->file('files')) > 5) {
                throw ValidationException::withMessages(['files' => 'A project can have up to 5 product images.']);
            }
            $uploaded = [];
            foreach ($request->file('files') as $file) {
                $path = $file->store('studio-assets/'.$project->id, 'local');
                $asset = StudioAsset::create(['project_id' => $project->id, 'kind' => $kind, 'path' => $path, 'name' => mb_substr(basename($file->getClientOriginalName()), 0, 200), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
                $uploaded[] = ['id' => $asset->id, 'name' => $asset->name, 'url' => route('studio.asset', $asset)];
            }

            if ($kind === 'voiceover') {
                $project->update(['settings' => array_merge($project->settings, ['audio_source' => 'uploaded', 'voiceover_asset_id' => $uploaded[0]['id']])]);
            }
            if ($kind === 'character') {
                $project->update(['settings' => array_merge($project->settings, ['character_asset_ids' => array_merge($characterIds, array_column($uploaded, 'id'))])]);
            }

            return $uploaded;
        });

        if ($request->expectsJson()) {
            return response()->json(['assets' => $uploaded], 201);
        }

        if ($kind === 'voiceover') {
            return redirect()->to(route('studio.show', $project).'#project-voiceover')->with('success', 'Voiceover saved. Production will use this recording without ElevenLabs.');
        }
        if ($kind === 'character') {
            return redirect()->to(route('studio.show', $project).'#project-character-images')->with('success', 'Character images saved for future runs. Existing runs keep their original characters.');
        }

        return back()->with('success', 'Assets uploaded. Existing run snapshots remain unchanged.');
    }

    private function validateVoiceover(string $path): void
    {
        try {
            $process = new Process(['ffprobe', '-v', 'error', '-protocol_whitelist', 'file,pipe', '-show_entries', 'format=duration:stream=codec_type', '-of', 'json', $path], timeout: 20);
            $process->mustRun();
            $info = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
            $duration = (float) ($info['format']['duration'] ?? 0);
            if (! is_finite($duration) || $duration <= 0 || ! collect($info['streams'] ?? [])->contains('codec_type', 'audio')) {
                throw new \RuntimeException;
            }
        } catch (\Throwable) {
            throw ValidationException::withMessages(['voiceover' => 'The audio could not be read. Upload a playable MP3, WAV, M4A, MP4, OGG or WebM recording.']);
        }
        if ($duration > 90) {
            throw ValidationException::withMessages(['voiceover' => 'This recording is '.number_format($duration, 2).' seconds; the maximum is 90 seconds. Upload a shorter recording.']);
        }
    }

    public function audioSource(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        $data = $request->validate(['audio_source' => ['required', Rule::in(['uploaded', 'elevenlabs'])]]);
        DB::transaction(function () use ($project, $data): void {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $project->update(['settings' => array_merge($project->settings, $data)]);
        });

        return redirect()->to(route('studio.show', $project).'#project-voiceover')->with('success', 'Voiceover source saved for the next run.');
    }

    public function replaceAsset(Request $request, Project $project, StudioAsset $asset): RedirectResponse
    {
        $this->own($request, $project);
        abort_unless($asset->project_id === $project->id, 404);
        $rule = match ($asset->kind) {
            'character' => 'required|file|mimetypes:image/png|max:10240|dimensions:max_width=10000,max_height=10000',
            'product' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:10240|dimensions:max_width=10000,max_height=10000',
            default => 'required|file|mimetypes:video/mp4,video/webm,video/quicktime|max:102400',
        };
        $request->validate(['file' => $rule]);
        DB::transaction(function () use ($request, $project, $asset): void {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $settings = $project->settings;
            $superseded = $settings['superseded_asset_ids'] ?? [];
            abort_if(in_array($asset->id, $superseded), 422, 'This file has already been replaced. Refresh the project.');
            abort_if(StudioAsset::where('project_id', $project->id)->count() >= 50, 422, 'This project has reached its 50-file limit.');
            $characterIds = $settings['character_asset_ids'] ?? [];
            if ($asset->kind === 'character') {
                if (! $characterIds) {
                    $latest = StudioRun::where('project_id', $project->id)->latest('id')->first();
                    $characterIds = collect($latest?->input['assets'] ?? [])->where('kind', 'character')->pluck('id')->unique()->values()->all();
                }
                abort_unless(in_array($asset->id, $characterIds), 422, 'Select a character from the current project set.');
            }
            $file = $request->file('file');
            $replacement = StudioAsset::create(['project_id' => $project->id, 'kind' => $asset->kind, 'path' => $file->store('studio-assets/'.$project->id, 'local'), 'name' => mb_substr(basename($file->getClientOriginalName()), 0, 200), 'mime' => $file->getMimeType(), 'size' => $file->getSize()]);
            if ($asset->kind === 'character') {
                $settings['character_asset_ids'] = array_map(fn ($id) => $id === $asset->id ? $replacement->id : $id, $characterIds);
            }
            $settings['superseded_asset_ids'] = array_merge($superseded, [$asset->id]);
            $project->update(['settings' => $settings]);
        });

        return redirect()->to(route('studio.show', $project).'#project-asset-library')->with('success', 'Replacement saved for the next run. Previous versions retain the original file. Generate a new prompt when your changes are ready.');
    }

    public function resetCharacters(Request $request, Project $project): RedirectResponse
    {
        $this->own($request, $project);
        DB::transaction(function () use ($project): void {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $project->update(['settings' => array_merge($project->settings, ['character_asset_ids' => []])]);
        });

        return redirect()->to(route('studio.show', $project).'#project-character-images')->with('success', 'Future runs will use the workflow character. Saved run images remain available.');
    }

    public function asset(Request $request, StudioAsset $asset): BinaryFileResponse
    {
        $this->own($request, $asset->project);

        abort_unless(Storage::disk('local')->exists($asset->path), 404);
        if ($request->boolean('download')) {
            return response()->download(Storage::disk('local')->path($asset->path), $this->assetDownloadName($asset), ['Content-Type' => $asset->mime]);
        }

        return response()->file(Storage::disk('local')->path($asset->path), ['Content-Type' => $asset->mime, 'Content-Disposition' => 'inline']);
    }

    public function downloadCharacters(Request $request, Project $project, StudioRun $run): BinaryFileResponse
    {
        $this->own($request, $project);
        abort_unless($run->project_id === $project->id, 404);
        $ids = collect($run->input['assets'] ?? [])->where('kind', 'character')->pluck('id')->unique()->values();
        abort_if($ids->isEmpty(), 404);
        $characters = StudioAsset::where('project_id', $project->id)->where('kind', 'character')->whereIn('id', $ids)->orderBy('id')->get();
        abort_unless($characters->count() === $ids->count() && $characters->every(fn ($asset) => Storage::disk('local')->exists($asset->path)), 404);
        $path = tempnam(sys_get_temp_dir(), 'ads-characters-');
        abort_if($path === false, 500, 'Unable to prepare the character download.');
        try {
            $zip = new ZipArchive;
            abort_unless($zip->open($path, ZipArchive::OVERWRITE) === true, 500, 'Unable to prepare the character download.');
            foreach ($characters as $asset) {
                if (! $zip->addFile(Storage::disk('local')->path($asset->path), $asset->id.'-'.$this->assetDownloadName($asset))) {
                    $zip->close();
                    abort(500, 'Unable to add a character image to the download.');
                }
            }
            abort_unless($zip->close(), 500, 'Unable to finish the character download.');
            clearstatcache(true, $path);

            return response()->download($path, 'characters-run-'.$run->id.'.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend(true);
        } catch (\Throwable $exception) {
            @unlink($path);
            throw $exception;
        }
    }

    private function assetDownloadName(StudioAsset $asset): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', basename(str_replace('\\', '/', $asset->name)));

        return $name ?: 'character-'.$asset->id.'.png';
    }

    public function avatar(Request $request, Workflow $workflow): JsonResponse|RedirectResponse
    {
        abort_unless($request->user()->is_admin, 403);
        $request->validate(['avatar' => 'required|file|mimetypes:image/jpeg,image/png,image/webp|max:5120|dimensions:max_width=6000,max_height=6000']);
        $old = $workflow->avatar_path;
        $workflow->update(['avatar_path' => $request->file('avatar')->store('avatars', 'local')]);
        if ($old) {
            Storage::disk('local')->delete($old);
        }

        if ($request->expectsJson()) {
            return response()->json(['avatar_url' => route('studio.avatar-file', ['workflow' => $workflow, 'v' => hash('sha256', $workflow->avatar_path)])]);
        }

        return back()->with('success', 'Character avatar updated.');
    }

    public function avatarFile(Workflow $workflow): BinaryFileResponse
    {
        abort_unless($workflow->avatar_path, 404);

        return response()->file(Storage::disk('local')->path($workflow->avatar_path));
    }

    public function characterPose(Workflow $workflow, string $pose): BinaryFileResponse
    {
        $reference = config('workflow_characters.'.$workflow->slug, [])[$pose] ?? null;
        abort_unless($reference && Storage::disk('local')->exists($reference['path']), 404);

        return response()->file(Storage::disk('local')->path($reference['path']), ['Content-Type' => 'image/png']);
    }

    public function run(Request $request, Project $project, StudioEngine $engine): RedirectResponse
    {
        $this->own($request, $project);
        $engine->start($project);

        return redirect()->route('studio.show', $project)->with('success', 'Production queued.');
    }

    public function editCopy(Request $request, Project $project, StudioRun $run, StudioEngine $engine): RedirectResponse
    {
        $this->own($request, $project);
        abort_unless($run->project_id === $project->id, 404);
        $data = $request->validate(['copy' => 'required|string|max:4000']);
        $engine->start($project, $run, $data['copy']);

        return redirect()->route('studio.show', $project)->with('success', 'Updated voiceover and Claude prompt queued. Your previous outputs stay available.');
    }

    public function resume(Request $request, Project $project, StudioRun $run, StudioEngine $engine): RedirectResponse
    {
        $this->own($request, $project);
        abort_unless($run->project_id === $project->id, 404);
        DB::transaction(function () use ($project, $run, $engine) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $run->refresh();
            abort_unless($run->status === 'failed' || ($run->status === 'running' && $run->updated_at->lt(now()->subMinutes(25))), 409, 'Only failed or stalled runs can resume.');
            abort_if(StudioRun::where('project_id', $project->id)->where('id', '!=', $run->id)->whereIn('status', ['queued', 'running'])->exists(), 409);
            $errors = $engine->configurationErrors($run->input['models'], $run->input['workflow']['slug'], ($run->input['audio_source'] ?? '') === 'uploaded');
            if ($errors) {
                throw ValidationException::withMessages(['configuration' => $errors]);
            }
            $run->update(['status' => 'queued', 'error' => null]);
            RunStudioGraph::dispatch($run->id)->afterCommit();
        });

        return back()->with('success', 'Resuming from saved graph checkpoints.');
    }

    public function output(Request $request, Project $project, StudioRun $run, string $format): Response
    {
        $this->own($request, $project);
        abort_unless($run->project_id === $project->id, 404);
        if ($format === 'audio') {
            $filename = is_file($run->directory().'/audio.mp4') ? 'audio.mp4' : 'audio.mp3';
            abort_unless(is_file($run->directory().'/'.$filename), 404);

            return response()->file($run->directory().'/'.$filename, [
                'Content-Type' => $filename === 'audio.mp4' ? 'audio/mp4' : 'audio/mpeg',
                'Content-Disposition' => 'inline; filename="'.$filename.'"',
            ]);
        }
        abort_unless(in_array($format, ['json', 'txt']) && $run->status === 'complete', 404);
        $deliverable = app(ClaudePrompt::class)->forChat($run->result['deliverable']);
        $body = $format === 'json' ? json_encode($deliverable, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) : $deliverable['prompt'];

        return response($body)->header('Content-Type', $format === 'json' ? 'application/json' : 'text/plain; charset=utf-8')->header('Content-Disposition', 'attachment; filename="studio-'.$run->id.'.'.$format.'"');
    }

    private function own(Request $request, Project $project): void
    {
        abort_unless($project->user_id === $request->user()->id && ($project->settings['studio'] ?? false), 404);
    }
}
