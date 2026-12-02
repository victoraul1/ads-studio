<?php

namespace App\Services;

class StudioProgress
{
    /** Standard USD per million tokens; verified against provider pricing on 2026-10-22. */
    private const RATES = [
        'anthropic/claude-sonnet-5-5' => [2, 10, 0.1],
        'openai/gpt-4.1-mini' => [0.4, 1.6, 0.1],
    ];

    /** @param array<int, array<string, mixed>> $usage
     * @return array{usd: float, unpriced: int, characters: int}
     */
    public function cost(array $usage): array
    {
        $total = 0;
        $unpriced = 0;
        $characters = 0;
        foreach ($usage as $entry) {
            if (($entry['provider'] ?? '') === 'elevenlabs') {
                $characters += $entry['characters'] ?? 0;

                continue;
            }
            if (($entry['provider'] ?? '') === 'openai' && ($entry['model'] ?? '') === 'whisper-1' && isset($entry['seconds'])) {
                $total += max(0, $entry['seconds']) * 0.006 / 60;

                continue;
            }
            $rate = self::RATES[($entry['provider'] ?? '').'/'.($entry['model'] ?? '')] ?? null;
            $tokens = $entry['usage'] ?? [];
            if (! $rate || ! isset($tokens['input_tokens'], $tokens['output_tokens'])) {
                $unpriced++;

                continue;
            }
            $cached = $tokens['input_tokens_details']['cached_tokens'] ?? 0;
            $total += (max(0, $tokens['input_tokens'] - $cached) * $rate[0] + $cached * $rate[2] + $tokens['output_tokens'] * $rate[1]) / 1000000;
            if (($entry['provider'] ?? '') === 'anthropic') {
                $total += (($tokens['cache_read_input_tokens'] ?? 0) * $rate[2] + ($tokens['cache_creation_input_tokens'] ?? 0) * $rate[0] * 1.25) / 1000000;
            }
        }

        return ['usd' => $total, 'unpriced' => $unpriced, 'characters' => $characters];
    }

    /** @param array<string, mixed> $input
     * @param  array<int, array<string, mixed>>  $baseline
     */
    public function forecast(array $input, array $baseline): ?float
    {
        if (($input['audio_source'] ?? '') === 'uploaded') {
            return null;
        }
        $roles = ! empty($input['copy_revision']) ? ['validator', 'assembler'] : ['intake', 'creative', 'validator', 'assembler'];
        if (($input['animation_reference']['source'] ?? '') === 'uploaded' && empty($input['copy_revision'])) {
            $roles[] = 'reference_analysis';
        }
        $estimated = 0;
        foreach ($roles as $role) {
            $selection = $input['models'][$role === 'reference_analysis' ? 'creative' : $role] ?? [];
            $match = null;
            foreach ($baseline as $entry) {
                if (($entry['role'] ?? '') === $role && ($entry['model'] ?? '') === ($selection['model'] ?? '') && ($entry['provider'] ?? '') === ($selection['provider'] ?? '')) {
                    $match = $entry;
                }
            }
            if (! $match || $this->cost([$match])['unpriced']) {
                return null;
            }
            $estimated += $this->cost([$match])['usd'];
        }

        return $estimated;
    }
}
