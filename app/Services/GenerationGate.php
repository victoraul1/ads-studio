<?php

namespace App\Services;

use App\Models\Project;

class GenerationGate
{
    public function reason(Project $project): ?string
    {
        if (! config('ads.generation_enabled')) {
            return 'Generation is not enabled yet. Your brief is saved and ready for later.';
        }
        $v = $project->workflowVersion;
        if (! $v || ! $v->published_at || ! $v->instructions || ! $v->stages || ! $v->output_contract) {
            return 'This project needs a published workflow with approved instructions and an output contract.';
        }
        if (! config('ads.providers.'.$project->provider.'.key') || ! config('ads.providers.'.$project->provider.'.model')) {
            return 'Configure credentials and a model for the selected provider first.';
        }
        foreach ($v->stages as $stage) {
            if (! is_array($stage) || empty($stage['key']) || ! isset(config('ads.handlers', [])[$stage['key']])) {
                return 'The selected workflow is awaiting its processing integration.';
            }
        }

        return null;
    }
}
