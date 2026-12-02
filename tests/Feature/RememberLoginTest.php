<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RememberLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_checked_remember_option_restores_login_without_a_session(): void
    {
        $user = User::factory()->create(['must_change_password' => false]);
        $cookieName = Auth::guard()->getRecallerName();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password', 'remember' => '1']);

        $response->assertRedirect('/dashboard')->assertCookie($cookieName);
        $this->assertAuthenticatedAs($user);
        $cookie = $response->getCookie($cookieName);
        $this->app['session']->flush();
        Auth::forgetGuards();
        $this->withCookie($cookieName, $cookie->getValue())->get('/dashboard')->assertOk();
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(Auth::viaRemember());
    }

    public function test_login_without_remember_does_not_create_a_persistent_login_cookie(): void
    {
        $user = User::factory()->create();
        $cookieName = Auth::guard()->getRecallerName();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertRedirect('/dashboard')->assertCookieMissing($cookieName);
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_with_remember_does_not_authenticate_or_create_cookie(): void
    {
        $user = User::factory()->create();
        $cookieName = Auth::guard()->getRecallerName();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'incorrect', 'remember' => '1']);

        $response->assertSessionHasErrors(['email' => 'The email or password is incorrect.'])->assertCookieMissing($cookieName);
        $this->assertGuest();
    }
}
