<?php

namespace App\Console\Commands;

use App\Models\Workflow;
use App\Models\WorkflowVersion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

class ImportWorkflows extends Command
{
    protected $signature = 'ads:import-workflows {csv? : Defaults to workflows/workflows.csv}';

    protected $description = 'Validate a CSV and publish new immutable workflow versions only when settings change';

    public function handle(): int
    {
        $process = new Process([config('studio.python'), '-m', 'ads_graph.catalog', $this->argument('csv') ?: base_path('workflows/workflows.csv')], base_path(), ['PYTHONPATH' => base_path('engine')]);
        $process->run();
        if (! $process->isSuccessful()) {
            $this->error('CSV validation failed: '.$process->getErrorOutput());

            return self::FAILURE;
        }
        $rows = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($rows) {
            foreach ($rows as $row) {
                $catalog = config('workflow_catalog.'.$row['slug'], []);
                $workflow = Workflow::updateOrCreate(['slug' => $row['slug']], ['name' => $catalog['name'] ?? $row['name'], 'description' => $catalog['description'] ?? $row['character']]);
                $latest = $workflow->versions()->orderByDesc('version')->first();
                if (($latest?->input_schema['studio'] ?? null) === $row) {
                    continue;
                }
                WorkflowVersion::create(['workflow_id' => $workflow->id, 'version' => ($latest?->version ?? 0) + 1, 'instructions' => $row['notes'], 'stages' => array_map(fn ($key) => ['key' => $key], ['intake', 'style', 'creative', 'validator', 'assembler']), 'input_schema' => ['studio' => $row], 'output_contract' => ['type' => 'audio_aligned_storyboard', 'duration' => [40, 50]], 'published_at' => now()]);
            }
        });
        $this->info(count($rows).' workflows validated and synchronized. Existing published versions were preserved.');

        return self::SUCCESS;
    }
}
