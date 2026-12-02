<?php

namespace App\Http\Controllers;

use App\Models\Output;
use App\Models\Project;
use App\Models\WorkflowVersion;
use App\Services\GenerationGate;
use App\Services\Pipeline;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    public function index(Request $r)
    {
        return view('projects.index', ['projects' => Project::where('user_id', $r->user()->id)->latest()->paginate(12)]);
    }

    public function create()
    {
        return view('projects.create', ['versions' => WorkflowVersion::with('workflow')->whereNotNull('published_at')->get()]);
    }

    public function store(Request $r)
    {
        $data = $r->validate(['title' => 'required|string|max:160', 'brief' => 'required|string|max:100000', 'provider' => ['required', Rule::in(array_keys(config('ads.providers')))], 'workflow_version_id' => ['nullable', Rule::exists('workflow_versions', 'id')->whereNotNull('published_at')], 'audience' => 'nullable|string|max:2000', 'brand' => 'nullable|string|max:2000', 'notes' => 'nullable|string|max:10000']);
        $project = Project::create(['user_id' => $r->user()->id, 'title' => $data['title'], 'brief' => $data['brief'], 'provider' => $data['provider'], 'workflow_version_id' => $data['workflow_version_id'] ?? null, 'settings' => array_intersect_key($data, array_flip(['audience', 'brand', 'notes']))]);

        return redirect()->route('projects.show', $project)->with('success', 'Brief saved. You can return to it when your workflow is ready.');
    }

    public function show(Request $r, Project $project, GenerationGate $gate)
    {
        $this->own($r, $project);
        if ($project->settings['studio'] ?? false) {
            return redirect()->route('studio.show', $project);
        }
        $project->load(['workflowVersion.workflow', 'runs.stages', 'outputs']);

        return view('projects.show', compact('project') + ['blocked' => $gate->reason($project)]);
    }

    public function update(Request $r, Project $project)
    {
        $this->own($r, $project);
        $data = $r->validate(['provider' => ['required', Rule::in(array_keys(config('ads.providers')))], 'workflow_version_id' => ['nullable', Rule::exists('workflow_versions', 'id')->whereNotNull('published_at')]]);
        abort_if($project->runs()->whereIn('status', ['queued', 'running'])->exists(), 409, 'Wait for the current run to finish.');
        $project->update($data);

        return back()->with('success', 'Project configuration saved. Previous runs retain their original settings.');
    }

    public function run(Request $r, Project $project, Pipeline $pipeline)
    {
        $this->own($r, $project);
        $pipeline->start($project);

        return back()->with('success', 'Run queued.');
    }

    public function retry(Request $r, Project $project, Pipeline $pipeline)
    {
        $this->own($r, $project);
        $pipeline->resume($project);

        return back()->with('success', 'Unfinished stages queued. Completed checkpoints were preserved.');
    }

    public function export(Request $r, Project $project, Output $output, string $format)
    {
        $this->own($r, $project);
        abort_unless($output->project_id === $project->id, 404);
        abort_unless(in_array($format, ['txt', 'json']), 404);
        $content = $format === 'json' ? json_encode(['version' => $output->version, 'prompt' => $output->content, 'structured' => $output->structured], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) : $output->content;

        return response($content)->header('Content-Type', $format === 'json' ? 'application/json; charset=UTF-8' : 'text/plain; charset=UTF-8')->header('Content-Disposition', 'attachment; filename="project-'.$project->id.'-v'.$output->version.'.'.$format.'"');
    }

    private function own(Request $r, Project $project): void
    {
        abort_unless($project->user_id === $r->user()->id, 404);
    }
}
