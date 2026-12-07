<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Events\LoggedIn;
use NicoDeBoer\Keycloak\Events\UserProvisioned;
use NicoDeBoer\Keycloak\Http\Controllers\LoginController;
use NicoDeBoer\Keycloak\OAuth\Pkce;
use NicoDeBoer\Keycloak\Support\TokenStore;
use NicoDeBoer\Keycloak\Tests\Fixtures\User;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class WebLoginTest extends TestCase
{
    private const TOKEN_URL = 'https://kc.test/realms/demo/protocol/openid-connect/token';

    protected function defineRoutes($router): void
    {
        Route::middleware(['web', 'auth', 'keycloak.web'])->get('/dashboard', fn () => 'dashboard of '.auth()->user()->email)->name('dashboard');
        Route::get('/login', fn () => redirect()->route('keycloak.login'))->name('login');
    }

    public function test_login_redirects_to_keycloak_with_pkce_state_and_nonce(): void
    {
        $response = $this->get('/auth/keycloak/login?redirect=/dashboard&idp=entra');

        $location = $response->assertRedirect()->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);
        $pending = session(LoginController::SESSION_KEY);

        $this->assertStringStartsWith('https://kc.test/realms/demo/protocol/openid-connect/auth', $location);
        $this->assertSame($pending['state'], $q['state']);
        $this->assertSame($pending['nonce'], $q['nonce']);
        $this->assertSame(Pkce::challengeFor($pending['verifier']), $q['code_challenge']);
        $this->assertSame('entra', $q['kc_idp_hint']);
        $this->assertSame('http://localhost/auth/keycloak/callback', $q['redirect_uri']);
        $this->assertSame('/dashboard', $pending['intended']);
    }

    public function test_external_redirect_targets_are_ignored(): void
    {
        foreach (['https://evil.test', '//evil.test', '/\\evil.test'] as $target) {
            $this->get('/auth/keycloak/login?redirect='.urlencode($target));
            $this->assertSame('/', session(LoginController::SESSION_KEY)['intended'], $target);
        }
    }

    public function test_organization_login_requests_organization_scope(): void
    {
        config(['keycloak.web.scopes' => ['openid', 'organization']]);

        $location = $this->get('/auth/keycloak/login?organization=acme')->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $q);

        $this->assertSame('openid organization:acme', $q['scope']);
    }

    public function test_callback_logs_in_and_provisions_user(): void
    {
        Event::fake([LoggedIn::class, UserProvisioned::class]);
        $tokens = $this->fakeKeycloak();
        $this->withSession([LoginController::SESSION_KEY => ['state' => 'st', 'nonce' => 'no', 'verifier' => 'ver', 'intended' => '/dashboard']]);

        Http::fake([self::TOKEN_URL => Http::response([
            'access_token' => $tokens->accessToken(['sub' => 'kc-42', 'email' => 'jane@example.com', 'sid' => 'sess-1']),
            'id_token' => $tokens->idToken(['sub' => 'kc-42', 'nonce' => 'no', 'sid' => 'sess-1']),
            'refresh_token' => 'rt',
            'expires_in' => 300,
            'refresh_expires_in' => 1800,
        ])]);

        $this->get('/auth/keycloak/callback?state=st&code=abc')->assertRedirect('/dashboard');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['keycloak_id' => 'kc-42', 'email' => 'jane@example.com', 'name' => 'Jane Doe']);
        $this->assertSame('rt', session(TokenStore::KEY)['refresh_token']);
        Http::assertSent(fn (Request $r) => $r->url() === self::TOKEN_URL && $r['code'] === 'abc' && $r['code_verifier'] === 'ver');
        Event::assertDispatched(LoggedIn::class);
        Event::assertDispatched(UserProvisioned::class);

        $this->get('/dashboard')->assertOk()->assertSee('dashboard of jane@example.com');
    }

    public function test_second_login_updates_attributes_instead_of_creating(): void
    {
        User::create(['name' => 'Old Name', 'email' => 'jane@example.com', 'keycloak_id' => 'kc-42']);
        $tokens = $this->fakeKeycloak();
        $this->withSession([LoginController::SESSION_KEY => ['state' => 'st', 'nonce' => 'no', 'verifier' => 'ver', 'intended' => '/']]);
        Http::fake([self::TOKEN_URL => Http::response([
            'access_token' => $tokens->accessToken(['sub' => 'kc-42', 'name' => 'New Name']),
            'id_token' => $tokens->idToken(['sub' => 'kc-42', 'nonce' => 'no']),
            'expires_in' => 300,
        ])]);

        $this->get('/auth/keycloak/callback?state=st&code=abc')->assertRedirect('/');

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['keycloak_id' => 'kc-42', 'name' => 'New Name']);
    }

    public function test_state_mismatch_is_rejected(): void
    {
        $this->withSession([LoginController::SESSION_KEY => ['state' => 'st', 'nonce' => 'no', 'verifier' => 'ver', 'intended' => '/']]);

        $this->get('/auth/keycloak/callback?state=other&code=abc')->assertStatus(400);
        $this->assertGuest();
    }

    public function test_nonce_mismatch_is_rejected(): void
    {
        $tokens = $this->fakeKeycloak();
        $this->withSession([LoginController::SESSION_KEY => ['state' => 'st', 'nonce' => 'no', 'verifier' => 'ver', 'intended' => '/']]);
        Http::fake([self::TOKEN_URL => Http::response([
            'access_token' => $tokens->accessToken(),
            'id_token' => $tokens->idToken(['nonce' => 'replayed']),
            'expires_in' => 300,
        ])]);

        $this->get('/auth/keycloak/callback?state=st&code=abc')->assertStatus(401);
        $this->assertGuest();
    }

    public function test_keycloak_error_redirects_back_with_flash(): void
    {
        $this->withSession([LoginController::SESSION_KEY => ['state' => 'st', 'nonce' => 'no', 'verifier' => 'ver', 'intended' => '/dashboard']]);

        $this->get('/auth/keycloak/callback?state=st&error=login_required')
            ->assertRedirect('/dashboard')
            ->assertSessionHas('keycloak_error', 'login_required');
    }
}
