<?php

namespace App\Services;

final readonly class StageResult
{
    public function __construct(public array $checkpoint, public ?string $prompt = null, public ?array $usage = null) {}
}
