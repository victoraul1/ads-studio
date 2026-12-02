<?php

namespace App\Jobs;

use App\Contracts\StageHandler;
use App\Exceptions\OutputValidationFailure;
use App\Exceptions\ProviderFailure;
use App\Models\Output;
use App\Models\StageRun;
use App\Models\UsageRecord;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessStage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 180;

    public bool $failOnTimeout = true;

    public function __construct(public int $stageId)
    {
        $this->onQueue(config('ads.queue', 'ads-studio'));
    }

    public function backoff(): array
    {
        return [15, 60];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('stage:'.$this->stageId))->releaseAfter(15)->expireAfter(240)];
    }

    public function handle(): void
    {
        $stage = StageRun::findOrFail($this->stageId);
        $run = $stage->run;
        if ($stage->status === 'complete' || ! in_array($run->status, ['queued', 'running'])) {
            return;
        }
        if ($run->stages()->where('position', '<', $stage->position)->where('status', '!=', 'complete')->exists()) {
            return;
        }
        $provider = $run->input_snapshot['provider'];
        if (! config('ads.generation_enabled') || ! config("ads.providers.$provider.key")) {
            $this->markFailed('configuration', 'Generation is disabled or provider credentials are missing.');

            return;
        }
        $class = config('ads.handlers.'.$stage->stage_key);
        if (! $class || ! is_a($class, StageHandler::class, true)) {
            $this->markFailed('configuration', 'This workflow stage is awaiting its processing integration.');

            return;
        }
        $stage->update(['status' => 'running', 'attempts' => $stage->attempts + 1, 'started_at' => now(), 'safe_error' => null, 'error_kind' => null]);
        $run->update(['status' => 'running', 'started_at' => $run->started_at ?? now()]);
        $run->project->update(['status' => 'running']);
        try {
            $handler = app($class);
            $result = $handler->execute($run, $stage);
            // Save usage even if subsequent output validation fails. Unknown cost stays null.
            if ($result->usage !== null) {
                UsageRecord::create(array_merge(array_intersect_key($result->usage, array_flip(['provider_request_id', 'input_tokens', 'cached_input_tokens', 'output_tokens', 'cost', 'currency', 'pricing_snapshot'])), ['stage_run_id' => $stage->id, 'attempt' => $stage->attempts, 'provider' => $provider, 'model' => $run->input_snapshot['model']]));
            }
            $handler->validate($result, $run->workflow_snapshot['output_contract']);
            $next = $run->stages()->where('position', '>', $stage->position)->first();
            if (! $next && ($result->prompt === null || trim($result->prompt) === '')) {
                throw new OutputValidationFailure('No final prompt.');
            }
            DB::transaction(function () use ($stage, $run, $result, $next) {
                $stage->update(['status' => 'complete', 'checkpoint' => $result->checkpoint, 'finished_at' => now()]);
                if ($next) {
                    self::dispatch($next->id)->afterCommit();
                } else {
                    Output::firstOrCreate(['pipeline_run_id' => $run->id], ['project_id' => $run->project_id, 'version' => ($run->project->outputs()->max('version') ?? 0) + 1, 'content' => $result->prompt, 'structured' => $result->checkpoint]);
                    $run->update(['status' => 'complete', 'finished_at' => now()]);
                    $run->project->update(['status' => 'complete']);
                }
            });
        } catch (ProviderFailure $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $stage->update(['status' => 'retrying', 'error_kind' => 'provider', 'safe_error' => 'Temporary provider or network failure. Retrying within the run budget.']);
                throw $e;
            }
            $this->markFailed('provider', 'The provider request failed. Check the provider configuration or retry later.');
        } catch (OutputValidationFailure $e) {
            $this->markFailed('validation', 'The response did not satisfy the workflow output contract. Completed stages are preserved.');
        } catch (Throwable $e) {
            Log::error('Pipeline integration failure', ['run_id' => $run->id, 'stage_id' => $stage->id, 'exception_type' => get_class($e)]);
            $this->markFailed('internal', 'Processing stopped unexpectedly. Check the application integration before retrying.');
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->markFailed($e instanceof TimeoutExceededException ? 'timeout' : 'provider', 'The processing attempt stopped or exhausted its retry budget. Completed stages are preserved.');
    }

    private function markFailed(string $kind, string $message): void
    {
        DB::transaction(function () use ($kind, $message) {
            $stage = StageRun::find($this->stageId);
            if (! $stage || $stage->status === 'complete') {
                return;
            }
            $stage->update(['status' => 'failed', 'error_kind' => $kind, 'safe_error' => $message, 'finished_at' => now()]);
            $stage->run->update(['status' => 'failed', 'error_kind' => $kind, 'safe_error' => $message, 'finished_at' => now()]);
            $stage->run->project->update(['status' => 'failed']);
        });
    }
}
