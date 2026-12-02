<?php

namespace Tests\Unit;

use App\Services\StudioProgress;
use PHPUnit\Framework\TestCase;

class StudioProgressTest extends TestCase
{
    public function test_token_estimates_account_for_cache_and_keep_voice_usage_separate(): void
    {
        $result = (new StudioProgress)->cost([
            ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5', 'usage' => ['input_tokens' => 1000000, 'output_tokens' => 100000, 'cache_read_input_tokens' => 1000000, 'cache_creation_input_tokens' => 1000000]],
            ['provider' => 'openai', 'model' => 'gpt-4.1-mini', 'usage' => ['input_tokens' => 1000000, 'output_tokens' => 1000000, 'input_tokens_details' => ['cached_tokens' => 500000]]],
            ['provider' => 'elevenlabs', 'characters' => 500],
        ]);

        $this->assertEqualsWithDelta(7.45, $result['usd'], 0.000001);
        $this->assertSame(0, $result['unpriced']);
        $this->assertSame(500, $result['characters']);
    }

    public function test_transcription_duration_is_included_without_counting_as_elevenlabs(): void
    {
        $meter = new StudioProgress;
        $cost = $meter->cost([['provider' => 'openai', 'model' => 'whisper-1', 'seconds' => 45]]);
        $this->assertEqualsWithDelta(0.0045, $cost['usd'], 0.000001);
        $this->assertSame(0, $cost['unpriced']);
        $this->assertSame(0, $cost['characters']);
        $this->assertNull($meter->forecast(['audio_source' => 'uploaded'], []));
    }

    public function test_unknown_models_and_missing_token_usage_are_reported_as_unpriced(): void
    {
        $result = (new StudioProgress)->cost([['provider' => 'grok', 'model' => 'unknown'], ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5']]);

        $this->assertSame(2, $result['unpriced']);
        $this->assertEquals(0, $result['usd']);
    }

    public function test_forecast_requires_comparable_models_and_handles_copy_only_runs(): void
    {
        $selection = ['provider' => 'anthropic', 'model' => 'claude-sonnet-5-5'];
        $input = ['copy_revision' => true, 'models' => ['validator' => $selection, 'assembler' => $selection]];
        $baseline = [];
        foreach (['validator', 'assembler'] as $role) {
            $baseline[] = $selection + ['role' => $role, 'usage' => ['input_tokens' => 1000, 'output_tokens' => 1000]];
        }
        $meter = new StudioProgress;

        $this->assertEqualsWithDelta(0.024, $meter->forecast($input, $baseline), 0.000001);
        $input['models']['assembler']['model'] = 'different-model';
        $this->assertNull($meter->forecast($input, $baseline));
        $this->assertNull($meter->forecast($input, []));
    }
}
