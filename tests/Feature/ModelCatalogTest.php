<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ModelCatalogTest extends TestCase
{
    use RefreshDatabase;

    private function signIn(): void
    {
        $this->actingAs(User::factory()->create(['must_change_password' => false]));
    }

    public function test_catalog_requires_authentication_and_rejects_unknown_providers_with_404(): void
    {
        Http::preventStrayRequests();
        $this->getJson('/studio/models/openai')->assertUnauthorized();
        $this->signIn();
        $this->getJson('/studio/models/unknown')->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_missing_key_returns_help_without_contacting_provider(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.openai.key' => null]);
        $this->signIn();
        $this->getJson('/studio/models/openai')->assertOk()->assertJsonPath('models', [])->assertJsonPath('message', 'API key is not configured on this server. You can enter a model ID manually.');
        Http::assertNothingSent();
    }

    public function test_openai_catalog_filters_non_text_models_caches_and_refreshes_when_key_changes(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.openai.key' => 'fixture-key']);
        Http::fake(['https://api.openai.com/v1/models' => Http::response(['data' => [
            ['id' => 'gpt-text-example', 'owned_by' => 'private-account'],
            ['id' => 'gpt-3.5-turbo'], ['id' => 'gpt-4-turbo'], ['id' => 'gpt-live-1'], ['id' => 'gpt-audio-example'], ['id' => 'text-embedding-example'], ['id' => 'gpt-image-example'],
            ['id' => 'gpt-text-example'], ['id' => '<script>unsafe</script>'],
        ]])]);
        $this->signIn();
        $expected = [['id' => 'gpt-text-example', 'name' => 'gpt-text-example']];
        $this->getJson('/studio/models/openai')->assertOk()->assertJsonPath('models', $expected)->assertDontSee('private-account')->assertDontSee('fixture-key');
        $this->getJson('/studio/models/openai')->assertOk()->assertJsonPath('models', $expected);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer fixture-key') && $request->method() === 'GET');
        config(['ads.providers.openai.key' => 'rotated-key']);
        $this->getJson('/studio/models/openai')->assertOk()->assertJsonPath('models', $expected);
        Http::assertSentCount(2);
    }

    public function test_anthropic_catalog_includes_paginated_display_names(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.anthropic.key' => 'fixture-key']);
        Http::fake(['https://api.anthropic.com/v1/models*' => Http::sequence()
            ->push(['data' => [['id' => 'claude-example-a', 'display_name' => 'Claude Example A']], 'has_more' => true, 'last_id' => 'claude-example-a'])
            ->push(['data' => [['id' => 'claude-example-b', 'display_name' => 'Claude Example B']], 'has_more' => false])]);
        $this->signIn();
        $this->getJson('/studio/models/anthropic')->assertOk()->assertJsonPath('models', [
            ['id' => 'claude-example-a', 'name' => 'Claude Example A'],
            ['id' => 'claude-example-b', 'name' => 'Claude Example B'],
        ]);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'fixture-key') && $request->hasHeader('anthropic-version', '2023-06-01') && ($request['after_id'] ?? null) === 'claude-example-a');
    }

    public function test_grok_uses_language_catalog_and_returns_only_model_identifiers(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.grok.key' => 'fixture-key']);
        Http::fake(['https://api.x.ai/v1/language-models' => Http::response(['models' => [['id' => 'grok-example', 'fingerprint' => 'private-fingerprint'], ['id' => 'grok-build-0.1'], ['id' => 'grok-4-multi-agent']]])]);
        $this->signIn();
        $this->getJson('/studio/models/grok')->assertOk()->assertJsonPath('models', [['id' => 'grok-example', 'name' => 'grok-example']])->assertDontSee('private-fingerprint');
        Http::assertSent(fn ($request) => $request->hasHeader('Authorization', 'Bearer fixture-key'));
    }

    public function test_provider_error_is_redacted_and_custom_model_entry_remains_available(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.grok.key' => 'fixture-key']);
        Http::fake(['https://api.x.ai/v1/language-models' => Http::response(['error' => 'secret echoed fixture-key'], 403)]);
        $this->signIn();
        $this->getJson('/studio/models/grok')->assertOk()->assertJsonPath('models', [])->assertSee('enter a model ID manually')->assertDontSee('fixture-key')->assertDontSee('secret echoed');
        Http::assertSentCount(1);
    }

    public function test_connection_failure_returns_actionable_message(): void
    {
        Http::preventStrayRequests();
        config(['ads.providers.grok.key' => 'fixture-key']);
        Http::fake(['https://api.x.ai/v1/language-models' => Http::failedConnection()]);
        $this->signIn();
        $this->getJson('/studio/models/grok')->assertOk()->assertJsonPath('models', [])->assertSee('provider did not respond');
        Http::assertSentCount(1);
    }
}
