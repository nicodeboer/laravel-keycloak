<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Feature;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\OAuth\TokenSet;
use NicoDeBoer\Keycloak\Support\TokenStore;
use NicoDeBoer\Keycloak\Tests\Fixtures\User;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class SessionLifecycleTest extends TestCase
{
    private const TOKEN_URL = 'https://kc.test/realms/demo/protocol/openid-connect/token';

    protected function defineRoutes($router): void
    {
        Route::middleware(['web', 'auth', 'keycloak.web'])->get('/dashboard', fn () => 'ok');
        Route::get('/login', fn () => 'login')->name('login');
    }

    private function user(): User
    {
        return User::create(['name' => 'Jane', 'email' => 'jane@example.com', 'keycloak_id' => 'kc-1']);
    }

    public function test_logout_redirects_to_keycloak_end_session(): void
    {
        $user = $this->user();
        $this->actingAsKeycloakUser($user);

        $location = $this->post('/auth/keycloak/logout')->assertRedirect()->headers->get('Location');

        $this->assertStringStartsWith('https://kc.test/realms/demo/protocol/openid-connect/logout?', $location);
        $this->assertStringContainsString('id_token_hint=', $location);
        $this->assertStringContainsString('post_logout_redirect_uri='.urlencode('http://localhost'), $location);
        $this->assertGuest();
    }

    public function test_backchannel_logout_ends_the_session_on_next_request(): void
    {
        $user = $this->user();
        $factory = $this->fakeKeycloak();
        $this->actingAsKeycloakUser($user, ['sid' => 'sess-9']);

        $this->get('/dashboard')->assertOk();

        $this->post('/auth/keycloak/backchannel-logout', ['logout_token' => $factory->logoutToken(['sid' => 'sess-9'])])
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');

        $this->get('/dashboard')->assertRedirect();
        $this->assertGuest();
    }

    public function test_backchannel_logout_by_subject(): void
    {
        $user = $this->user();
        $factory = $this->fakeKeycloak();
        $this->actingAsKeycloakUser($user, ['auth_time' => time() - 60, 'iat' => time() - 60]);

        $this->post('/auth/keycloak/backchannel-logout', ['logout_token' => $factory->logoutToken(['sub' => 'kc-1', 'sid' => null])])->assertOk();

        $this->get('/dashboard')->assertRedirect();
        $this->assertGuest();
    }

    public function test_backchannel_logout_rejects_invalid_token(): void
    {
        $this->fakeKeycloak();

        $this->post('/auth/keycloak/backchannel-logout', ['logout_token' => 'garbage'])->assertStatus(400);
        $this->post('/auth/keycloak/backchannel-logout')->assertStatus(400);
    }

    public function test_expiring_access_token_is_refreshed(): void
    {
        $user = $this->user();
        $factory = $this->fakeKeycloak();
        $this->actingAs($user)->withSession([TokenStore::KEY => (new TokenSet(
            accessToken: $factory->accessToken(['sub' => 'kc-1']),
            refreshToken: 'old-refresh',
            idToken: $factory->idToken(['sub' => 'kc-1']),
            expiresAt: time() + 5,
            refreshExpiresAt: time() + 1800,
        ))->toArray()]);

        Http::fake([self::TOKEN_URL => Http::response([
            'access_token' => $newAccess = $factory->accessToken(['sub' => 'kc-1']),
            'refresh_token' => 'new-refresh',
            'expires_in' => 300,
            'refresh_expires_in' => 1800,
        ])]);

        $this->get('/dashboard')->assertOk();

        $stored = session(TokenStore::KEY);
        $this->assertSame($newAccess, $stored['access_token']);
        $this->assertSame('new-refresh', $stored['refresh_token']);
        $this->assertNotNull($stored['id_token'], 'ID token kept when not returned on refresh');
    }

    public function test_failed_refresh_ends_the_session(): void
    {
        $user = $this->user();
        $factory = $this->fakeKeycloak();
        $this->actingAs($user)->withSession([TokenStore::KEY => (new TokenSet(
            accessToken: $factory->accessToken(['sub' => 'kc-1']),
            refreshToken: 'dead-refresh',
            expiresAt: time() - 1,
        ))->toArray()]);

        Http::fake([self::TOKEN_URL => Http::response(['error' => 'invalid_grant', 'error_description' => 'Session not active'], 400)]);

        $this->get('/dashboard')->assertRedirect();
        $this->assertGuest();

        $this->getJson('/dashboard')->assertUnauthorized();
    }
}
