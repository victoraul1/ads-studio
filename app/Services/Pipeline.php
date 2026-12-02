<?php

namespace App\Services;

use App\Jobs\ProcessStage;
use App\Models\PipelineRun;
use App\Models\Project;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class Pipeline
{
    public function __construct(private GenerationGate $gate) {}

    public function start(Project $project): PipelineRun
    {
        if ($reason = $this->gate->reason($project)) {
            throw ValidationException::withMessages(['generation' => $reason]);
        }

        return Cache::lock('project:'.$project->id, 15)->block(3, function () use ($project) {
            return DB::transaction(function () use ($project) {
                if ($project->runs()->whereIn('status', ['queued', 'running'])->exists()) {
                    throw ValidationException::withMessages(['generation' => 'A run is already active.']);
                }
                $version = $project->workflowVersion;
                $run = $project->runs()->create(['workflow_version_id' => $version->id, 'input_snapshot' => ['brief' => $project->brief, 'settings' => $project->settings, 'provider' => $project->provider, 'model' => config('ads.providers.'.$project->provider.'.model')], 'workflow_snapshot' => ['instructions' => $version->instructions, 'stages' => $version->stages, 'output_contract' => $version->output_contract], 'status' => 'queued']);
                foreach (array_values($version->stages) as $i => $stage) {
                    $run->stages()->create(['position' => $i, 'stage_key' => $stage['key']]);
                }
                $project->update(['status' => 'queued']);
                ProcessStage::dispatch($run->stages()->firstOrFail()->id)->afterCommit();

                return $run;
            });
        });
    }

    public function resume(Project $project): void
    {
        // Resume uses the immutable run/provider snapshot, never current workflow instructions.
        Cache::lock('project:'.$project->id, 15)->block(3, function () use ($project) {
            DB::transaction(function () use ($project) {
                $run = $project->runs()->latest('id')->first();
                if (! $run || $run->status !== 'failed') {
                    throw ValidationException::withMessages(['generation' => 'There is no failed run to resume.']);
                }
                $provider = $run->input_snapshot['provider'];
                if (! config('ads.generation_enabled') || ! config("ads.providers.$provider.key")) {
                    throw ValidationException::withMessages(['generation' => 'Generation and provider credentials must be configured before retrying.']);
                }
                foreach ($run->workflow_snapshot['stages'] as $definition) {
                    if (! isset(config('ads.handlers', [])[$definition['key']])) {
                        throw ValidationException::withMessages(['generation' => 'Processing integration is not configured.']);
                    }
                }
                $stage = $run->stages()->where('status', '!=', 'complete')->firstOrFail();
                $stage->update(['status' => 'pending', 'safe_error' => null, 'error_kind' => null, 'finished_at' => null]);
                $run->update(['status' => 'queued', 'safe_error' => null, 'error_kind' => null, 'finished_at' => null]);
                $project->update(['status' => 'queued']);
                ProcessStage::dispatch($stage->id)->afterCommit();
            });
        });
    }
}
