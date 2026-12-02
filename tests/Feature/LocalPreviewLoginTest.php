<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalPreviewLoginTest extends TestCase
{
    use RefreshDatabase;

    private function enableLocalPreview(): User
    {
        $this->app->instance('env', 'local');
        config(['ads.local_auto_login_enabled' => true]);

        return User::factory()->create(['email' => 'preview@example.test', 'must_change_password' => false]);
    }

    public function test_opens_studio_without_a_session_on_localhost(): void
    {
        $previewUser = $this->enableLocalPreview();

        $this->get('http://127.0.0.1:8097/studio')->assertOk();

        $this->assertAuthenticatedAs($previewUser);
    }

    public function test_returns_to_authenticated_preview_after_signing_out(): void
    {
        $previewUser = $this->enableLocalPreview();
        $this->actingAs($previewUser)->withSession(['_token' => 'local-preview-test-token'])
            ->post('http://127.0.0.1:8097/logout', ['_token' => 'local-preview-test-token'])->assertRedirect('/login');

        $this->get('http://127.0.0.1:8097/studio')->assertOk();

        $this->assertAuthenticatedAs($previewUser);
    }

    /** @return array<string, array{string, bool, string, string}> */
    public static function restrictedRequests(): array
    {
        return [
            'production even with flag enabled' => ['production', true, '127.0.0.1', '127.0.0.1'],
            'explicitly disabled' => ['local', false, '127.0.0.1', '127.0.0.1'],
            'public hostname from local proxy' => ['local', true, 'ads.victorgalindo.com', '127.0.0.1'],
            'remote client with local host header' => ['local', true, 'localhost', '192.0.2.10'],
        ];
    }

    #[DataProvider('restrictedRequests')]
    public function test_requires_login_outside_enabled_local_preview(string $environment, bool $enabled, string $host, string $address): void
    {
        $this->enableLocalPreview();
        $this->app->instance('env', $environment);
        config(['ads.local_auto_login_enabled' => $enabled]);

        $this->withServerVariables(['REMOTE_ADDR' => $address])->get('http://'.$host.'/studio')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_does_not_create_or_select_another_account_if_preview_user_is_missing(): void
    {
        $this->app->instance('env', 'local');
        config(['ads.local_auto_login_enabled' => true]);
        User::factory()->create(['email' => 'owner@example.test']);

        $this->get('http://127.0.0.1:8097/studio')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }

    public function test_preserves_an_existing_signed_in_account(): void
    {
        $this->enableLocalPreview();
        $existingUser = User::factory()->create(['must_change_password' => false]);

        $this->actingAs($existingUser)->get('http://127.0.0.1:8097/studio')->assertOk();

        $this->assertAuthenticatedAs($existingUser);
    }
}
