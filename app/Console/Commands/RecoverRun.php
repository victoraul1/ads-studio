<?php

namespace App\Console\Commands;

use App\Models\PipelineRun;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecoverRun extends Command
{
    protected $signature = 'ads:recover {run : Run ID}';

    protected $description = 'Mark a stalled run as failed for explicit checkpoint resume (stop this app worker first)';

    public function handle(): int
    {
        $run = PipelineRun::findOrFail($this->argument('run'));
        if (! in_array($run->status, ['queued', 'running'])) {
            $this->error('Run is not active.');

            return 1;
        }
        if ($run->updated_at->gt(now()->subMinutes(10))) {
            $this->error('Run is too recent. Wait at least ten minutes after stopping the worker.');

            return 1;
        }
        if (DB::table('jobs')->where('queue', config('ads.queue'))->exists()) {
            $this->error('The queue still contains work. Resolve queued jobs before recovery.');

            return 1;
        }

        return Cache::lock('project:'.$run->project_id, 15)->block(3, function () use ($run) {
            DB::transaction(function () use ($run) {
                $run->stages()->where('status', '!=', 'complete')->update(['status' => 'failed', 'error_kind' => 'interrupted', 'safe_error' => 'Interrupted processing. Resume to continue from saved checkpoints.', 'finished_at' => now()]);
                $run->update(['status' => 'failed', 'error_kind' => 'interrupted', 'safe_error' => 'Interrupted processing. Completed checkpoints are preserved.', 'finished_at' => now()]);
                $run->project->update(['status' => 'failed']);
            });
            $this->info('Run marked as interrupted. Resume it from the project page after checking the cause.');

            return 0;
        });
    }
}
