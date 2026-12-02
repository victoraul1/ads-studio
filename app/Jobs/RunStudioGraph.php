<?php

namespace App\Jobs;

use App\Models\StudioAsset;
use App\Models\StudioRun;
use App\Services\StudioEngine;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Throwable;

class RunStudioGraph implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1200;

    public int $tries = 1;

    public bool $failOnTimeout = true;

    public function __construct(public int $runId)
    {
        $this->onQueue('ads-studio');
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('studio-run:'.$this->runId))->dontRelease()->expireAfter(1260)];
    }

    public function handle(StudioEngine $engine): void
    {
        $run = StudioRun::findOrFail($this->runId);
        if ($run->status !== 'queued') {
            return;
        }
        $errors = $engine->configurationErrors($run->input['models'], $run->input['workflow']['slug'], ($run->input['audio_source'] ?? '') === 'uploaded');
        if ($errors) {
            $this->failRun(implode(' ', $errors));

            return;
        }
        $run->update(['status' => 'running', 'error' => null]);
        $run->project->update(['status' => 'running']);
        $dir = $run->directory();
        if (! is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        if (($run->input['audio_source'] ?? '') === 'uploaded' && ! is_file($dir.'/uploaded-voiceover')) {
            $asset = StudioAsset::where('project_id', $run->project_id)->where('kind', 'voiceover')->find($run->input['uploaded_audio']['asset_id'] ?? null);
            if (! $asset || ! Storage::disk('local')->exists($asset->path) || ! copy(Storage::disk('local')->path($asset->path), $dir.'/uploaded-voiceover.tmp')) {
                $this->failRun('The uploaded voiceover is unavailable. Restore it before resuming.');

                return;
            }
            rename($dir.'/uploaded-voiceover.tmp', $dir.'/uploaded-voiceover');
        }
        $reference = $run->input['animation_reference'] ?? [];
        if (($reference['source'] ?? null) === 'uploaded' && empty($run->input['copy_revision']) && ! is_file($dir.'/reference-video')) {
            $asset = StudioAsset::where('project_id', $run->project_id)->where('kind', 'reference')->find($reference['asset_id'] ?? null);
            if (! $asset || ! Storage::disk('local')->exists($asset->path) || ! copy(Storage::disk('local')->path($asset->path), $dir.'/reference-video.tmp')) {
                $this->failRun('The selected animation reference is unavailable. Restore it before resuming.');

                return;
            }
            rename($dir.'/reference-video.tmp', $dir.'/reference-video');
        }
        if (! is_file($dir.'/input.json')) {
            file_put_contents($dir.'/input.json', json_encode($run->input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        }
        if (is_file($dir.'/error.json')) {
            unlink($dir.'/error.json');
        }
        $env = ['PYTHONPATH' => base_path('engine'), 'PYTHONDONTWRITEBYTECODE' => '1', 'ADS_GENERATION_ENABLED' => 'true', 'OPENAI_API_KEY' => config('ads.providers.openai.key') ?: '', 'ANTHROPIC_API_KEY' => config('ads.providers.anthropic.key') ?: '', 'XAI_API_KEY' => config('ads.providers.grok.key') ?: '', 'ELEVENLABS_API_KEY' => config('studio.elevenlabs_key'), 'ELEVENLABS_MODEL' => config('studio.elevenlabs_model'), 'LANGSMITH_TRACING' => 'false', 'LANGCHAIN_TRACING_V2' => 'false'];
        $process = new Process([config('studio.python'), '-m', 'ads_graph.cli', $dir], base_path(), $env, null, 1160);
        try {
            $process->run();
            if (! $process->isSuccessful()) {
                $error = is_file($dir.'/error.json') ? json_decode(file_get_contents($dir.'/error.json'), true)['message'] ?? null : null;
                $this->failRun($error ?: 'The engine stopped. Check Python dependencies and worker resources before resuming.');

                return;
            }
            $result = json_decode(file_get_contents($dir.'/result.json'), true, 512, JSON_THROW_ON_ERROR);
            $run->update(['status' => $result['status'], 'result' => $result]);
            $run->project->update(['status' => $result['status']]);
        } catch (Throwable $e) {
            $this->failRun('The engine timed out or stopped unexpectedly. Completed checkpoints remain available. Review provider usage before resuming.');
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->failRun('The worker stopped before completion. Completed checkpoints remain available.');
    }

    private function failRun(string $message): void
    {
        $run = StudioRun::find($this->runId);
        if (! $run || $run->status === 'complete') {
            return;
        }
        $run->update(['status' => 'failed', 'error' => $message]);
        $run->project->update(['status' => 'failed']);
    }
}
