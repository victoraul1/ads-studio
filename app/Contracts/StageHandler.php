<?php

namespace App\Contracts;

use App\Models\PipelineRun;
use App\Models\StageRun;
use App\Services\StageResult;

interface StageHandler
{
    /** Use immutable run snapshots; treat brief/other external content as untrusted data.
     * Network budget <= 120 seconds, bounded HTTP retries, provider idempotency where supported.
     * Do not log raw requests, credentials or provider responses.
     */
    public function execute(PipelineRun $run, StageRun $stage): StageResult;

    /** Validate the supplied workflow contract; do not use keyword heuristics. */
    public function validate(StageResult $result, array $contract): void;
}
