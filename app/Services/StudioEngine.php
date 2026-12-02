<?php

namespace App\Services;

use App\Jobs\RunStudioGraph;
use App\Models\Project;
use App\Models\StudioAsset;
use App\Models\StudioRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StudioEngine
{
    public function configurationErrors(array $models, string $slug, bool $uploadedAudio = false): array
    {
        $errors = [];
        if (! config('ads.generation_enabled')) {
            $errors[] = 'Generation is disabled. Configure the dedicated .env and enable ADS_GENERATION_ENABLED.';
        }
        foreach ($models as $role => $choice) {
            if (! config('ads.providers.'.$choice['provider'].'.key')) {
                $errors[] = ucfirst($role).': configure the '.$choice['provider'].' API key.';
            }
            if (empty($choice['model'])) {
                $errors[] = ucfirst($role).': choose a model ID.';
            }
        }
        if (! $uploadedAudio && ! config('studio.elevenlabs_key')) {
            $errors[] = 'Configure ELEVENLABS_API_KEY.';
        }
        if (! $uploadedAudio && ! config('studio.voices.'.$slug)) {
            $errors[] = 'Configure the fixed ElevenLabs voice ID for '.$slug.' in ADS_VOICE_IDS.';
        }

        if ($uploadedAudio && ! config('ads.providers.openai.key')) {
            $errors[] = 'Configure the OpenAI API key to transcribe uploaded voiceovers.';
        }

        return array_values(array_unique($errors));
    }

    public function start(Project $project, ?StudioRun $previous = null, ?string $copy = null): StudioRun
    {
        return DB::transaction(function () use ($project, $previous, $copy) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (StudioRun::where('project_id', $project->id)->whereIn('status', ['queued', 'running'])->exists()) {
                throw ValidationException::withMessages(['run' => 'This project already has an active run.']);
            }
            $workflow = $project->workflowVersion->input_schema['studio'] ?? null;
            abort_unless($workflow, 422, 'Choose a studio workflow first.');
            $models = $project->settings['models'];
            $uploadedAudio = ($project->settings['audio_source'] ?? '') === 'uploaded';
            if ($previous && ($previous->input['audio_source'] ?? '') === 'uploaded') {
                throw ValidationException::withMessages(['copy' => 'This run uses your uploaded recording. Upload a new voiceover and start a new run to change its narration.']);
            }
            if ($previous) {
                $uploadedAudio = false;
            }
            $voiceover = $uploadedAudio ? StudioAsset::where('project_id', $project->id)->where('kind', 'voiceover')->find($project->settings['voiceover_asset_id'] ?? null) : null;
            if ($uploadedAudio && (! $voiceover || ! Storage::disk('local')->exists($voiceover->path))) {
                throw ValidationException::withMessages(['audio' => 'Upload your voiceover before starting production.']);
            }
            $errors = $this->configurationErrors($models, $workflow['slug'], $uploadedAudio);
            if ($errors) {
                throw ValidationException::withMessages(['configuration' => $errors]);
            }
            $assets = StudioAsset::where('project_id', $project->id)->whereIn('kind', ['product', 'reference', 'footage'])->whereNotIn('id', $project->settings['superseded_asset_ids'] ?? [])->orderBy('id')->get();
            $reference = $assets->where('kind', 'reference')->last();
            if ($assets->where('kind', 'product')->count() < 1 || $assets->where('kind', 'product')->count() > 5) {
                throw ValidationException::withMessages(['assets' => 'Upload 1–5 product images. The configured workflow animation reference is used unless you upload an override.']);
            }
            if (! $reference && (empty($workflow['animation']) || empty($workflow['typography']))) {
                throw ValidationException::withMessages(['assets' => 'This workflow has no configured animation style. Upload an animation reference.']);
            }
            $assets = $assets->filter(fn ($asset) => $asset->kind !== 'reference' || $asset->id === $reference?->id)->values();
            $animationReference = $reference
                ? ['source' => 'uploaded', 'asset_id' => $reference->id, 'name' => $reference->name, 'mime' => $reference->mime]
                : ['source' => 'workflow', 'workflow_version_id' => $project->workflow_version_id];
            $poseMetadata = [];
            $poses = config('workflow_characters.'.$workflow['slug'], []);
            $characterIds = $project->settings['character_asset_ids'] ?? [];
            $characterReference = ['source' => 'workflow'];
            if (! $previous && $characterIds) {
                $characters = StudioAsset::where('project_id', $project->id)->where('kind', 'character')->whereIn('id', $characterIds)->orderBy('id')->get();
                if ($characters->count() !== count($characterIds) || $characters->count() > 7 || $characters->contains(fn ($asset) => ! Storage::disk('local')->exists($asset->path))) {
                    throw ValidationException::withMessages(['assets' => 'A selected character image is unavailable. Upload the character set again before starting.']);
                }
                $characterReference = ['source' => 'uploaded'];
                $workflow['character'] = 'Use the project-supplied character PNGs as the visual identity. Preserve their face, hair, outfit and colors. They replace the default workflow character, including any character names or appearance mentioned in the animation reference. The workflow voice and animation motion style remain configured.';
                foreach ($characters as $character) {
                    $assets->push($character);
                    $poseMetadata[$character->id] = ['pose_label' => $character->name, 'suggested_use' => 'User-supplied pose. Select using the filename and inspect the attached PNG before composing the video.'];
                }
            } elseif (! $previous && $poses) {
                foreach ($poses as $pose) {
                    if (! Storage::disk('local')->exists($pose['path'])) {
                        throw ValidationException::withMessages(['assets' => 'A configured character pose is missing. Restore the workflow character pack before starting.']);
                    }
                }
                foreach ($poses as $key => $pose) {
                    $snapshot = 'studio-assets/'.$project->id.'/character-'.Str::uuid().'.png';
                    if (! Storage::disk('local')->copy($pose['path'], $snapshot)) {
                        throw ValidationException::withMessages(['assets' => 'The character pose could not be saved. Please try again.']);
                    }
                    $character = StudioAsset::create(['project_id' => $project->id, 'kind' => 'character', 'path' => $snapshot, 'name' => $pose['name'], 'mime' => 'image/png', 'size' => Storage::disk('local')->size($snapshot)]);
                    $assets->push($character);
                    $poseMetadata[$character->id] = ['pose' => $key, 'pose_label' => $pose['label'], 'suggested_use' => $pose['usage']];
                }
            } elseif (! $previous && $project->workflowVersion->workflow->avatar_path) {
                $avatar = $project->workflowVersion->workflow->avatar_path;
                $snapshot = 'studio-assets/'.$project->id.'/character-'.Str::uuid().'.'.pathinfo($avatar, PATHINFO_EXTENSION);
                Storage::disk('local')->copy($avatar, $snapshot);
                $character = StudioAsset::create(['project_id' => $project->id, 'kind' => 'character', 'path' => $snapshot, 'name' => 'Character reference.'.pathinfo($avatar, PATHINFO_EXTENSION), 'mime' => Storage::disk('local')->mimeType($snapshot), 'size' => Storage::disk('local')->size($snapshot)]);
                $assets->push($character);
            }
            $input = ['character_reference' => $characterReference, 'animation_reference' => $animationReference, 'workflow' => $workflow, 'brief' => $project->brief, 'target' => $project->settings['audience'], 'language' => $project->settings['language'], 'models' => $models, 'voice_id' => config('studio.voices.'.$workflow['slug']), 'assets' => $assets->map(fn ($a) => array_merge(['id' => $a->id, 'kind' => $a->kind, 'name' => $a->name, 'url' => route('studio.asset', $a, false)], $poseMetadata[$a->id] ?? []))->all()];
            $input['audio_source'] = $uploadedAudio ? 'uploaded' : 'elevenlabs';
            if ($voiceover) {
                $input['uploaded_audio'] = ['asset_id' => $voiceover->id, 'name' => $voiceover->name, 'mime' => $voiceover->mime];
            }
            if ($previous && $copy !== null) {
                abort_unless($previous->project_id === $project->id && ! empty($previous->result['style']) && ! empty($previous->result['concept']), 422);
                // Preserve the original brief, style and asset snapshot when editing copy.
                $input = $previous->input;
                $input['models'] = $models;
                $input = array_merge($input, ['style' => $previous->result['style'], 'concept' => $previous->result['concept'], 'copy' => $copy, 'copy_id' => (string) Str::uuid(), 'copy_revision' => true, 'revision' => 0]);
            }
            $run = StudioRun::create(['project_id' => $project->id, 'token' => (string) Str::uuid(), 'status' => 'queued', 'input' => $input]);
            $project->update(['status' => 'queued']);
            RunStudioGraph::dispatch($run->id)->afterCommit();

            return $run;
        });
    }
}
