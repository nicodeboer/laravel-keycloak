<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Testing;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Http;
use NicoDeBoer\Keycloak\OAuth\TokenSet;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\Keycloak\Support\TokenStore;

/**
 * Use in your application's feature tests:
 *
 *   use InteractsWithKeycloak;
 *
 *   $this->actingAsKeycloak(['realm_access' => ['roles' => ['admin']]])
 *        ->getJson('/api/orders')->assertOk();
 */
trait InteractsWithKeycloak
{
    protected ?TokenFactory $keycloakTokens = null;

    /**
     * Fake the realm's JWKS endpoint and return the token factory.
     */
    protected function fakeKeycloak(): TokenFactory
    {
        if ($this->keycloakTokens !== null) {
            return $this->keycloakTokens;
        }

        $realm = Realm::fromConfig(config('keycloak'));
        $this->keycloakTokens = new TokenFactory($realm->issuer(), (string) config('keycloak.client_id'));

        Http::fake([$realm->jwksUri() => Http::response($this->keycloakTokens->jwks())]);

        return $this->keycloakTokens;
    }

    /**
     * Signed access token for the given claims.
     *
     * @param  array<string, mixed>  $claims
     */
    protected function keycloakToken(array $claims = []): string
    {
        return $this->fakeKeycloak()->accessToken($claims);
    }

    /**
     * Send subsequent requests with a valid bearer token (API guard).
     *
     * @param  array<string, mixed>  $claims
     */
    protected function actingAsKeycloak(array $claims = []): static
    {
        return $this->withToken($this->keycloakToken($claims));
    }

    /**
     * Log a user into the web guard with a Keycloak session (web routes).
     *
     * @param  array<string, mixed>  $claims
     */
    protected function actingAsKeycloakUser(Authenticatable $user, array $claims = [], ?string $guard = null): static
    {
        $subject = method_exists($user, 'keycloakSubject') ? $user->keycloakSubject() : null;
        $factory = $this->fakeKeycloak();

        $claims = array_filter(['sub' => $subject], fn ($v) => $v !== null) + $claims;

        $tokens = new TokenSet(
            accessToken: $factory->accessToken($claims),
            refreshToken: 'test-refresh-token',
            idToken: $factory->idToken($claims),
            expiresAt: time() + 300,
            refreshExpiresAt: time() + 1800,
        );

        $this->withSession([TokenStore::KEY => $tokens->toArray()]);

        return $this->actingAs($user, $guard ?? config('keycloak.web.guard'));
    }
}
