<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Token;

use Firebase\JWT\JWK;
use Firebase\JWT\Key;
use Illuminate\Contracts\Cache\Repository as Cache;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use Throwable;

/**
 * Fetches and caches the realm's public signing keys (JWKS).
 *
 * Verification is offline: keys are served from cache. Only when a token
 * carries an unknown "kid" (key rotation) are the keys refetched, guarded by
 * a cooldown so a flood of forged tokens cannot hammer Keycloak.
 */
class JwksProvider
{
    public function __construct(
        private readonly Realm $realm,
        private readonly HttpClient $http,
        private readonly Cache $cache,
        private readonly array $config = [],
    ) {
    }

    /**
     * @return array<string, Key>
     */
    public function keys(): array
    {
        $jwks = $this->cache->get($this->cacheKey());

        if (! is_array($jwks)) {
            $jwks = $this->fetchAndStore();
        }

        return $this->parse($jwks);
    }

    /**
     * Ensures the given kid is known, refetching once (respecting the cooldown).
     *
     * @return array<string, Key>
     */
    public function keysFor(?string $kid): array
    {
        $keys = $this->keys();

        if ($kid === null || isset($keys[$kid])) {
            return $keys;
        }

        $cooldownKey = $this->cacheKey().':cooldown';

        if ($this->cache->has($cooldownKey)) {
            return $keys;
        }

        $this->cache->put($cooldownKey, true, (int) ($this->config['refresh_cooldown'] ?? 30));

        return $this->parse($this->fetchAndStore());
    }

    public function forget(): void
    {
        $this->cache->forget($this->cacheKey());
    }

    /**
     * @return array{keys: list<array<string, mixed>>}
     */
    private function fetchAndStore(): array
    {
        try {
            $response = $this->http->request()->get($this->realm->jwksUri());
        } catch (Throwable $e) {
            throw new KeycloakException('Unable to reach Keycloak JWKS endpoint: '.$e->getMessage(), previous: $e);
        }

        if (! $response->successful() || ! is_array($response->json('keys'))) {
            throw new KeycloakException(sprintf('Unable to fetch JWKS from %s (HTTP %d).', $this->realm->jwksUri(), $response->status()));
        }

        // Keep signing keys only; Keycloak also publishes RSA-OAEP encryption keys.
        $keys = array_values(array_filter(
            $response->json('keys'),
            static fn ($key) => is_array($key) && ($key['use'] ?? 'sig') === 'sig' && isset($key['kid']),
        ));

        $jwks = ['keys' => $keys];

        $this->cache->put($this->cacheKey(), $jwks, (int) ($this->config['cache_ttl'] ?? 3600));

        return $jwks;
    }

    /**
     * @return array<string, Key>
     */
    private function parse(array $jwks): array
    {
        if (($jwks['keys'] ?? []) === []) {
            return [];
        }

        return JWK::parseKeySet($jwks, 'RS256');
    }

    private function cacheKey(): string
    {
        return 'keycloak:jwks:'.sha1($this->realm->jwksUri());
    }
}
