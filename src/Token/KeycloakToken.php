<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Token;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A validated Keycloak JWT with convenient accessors for the claims
 * Keycloak puts in its tokens (roles, scopes, organizations, session).
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class KeycloakToken implements Arrayable, JsonSerializable
{
    /**
     * @param  array<string, mixed>  $claims
     */
    public function __construct(
        public string $raw,
        public array $claims,
    ) {
    }

    public function get(string $claim, mixed $default = null): mixed
    {
        return data_get($this->claims, $claim, $default);
    }

    public function has(string $claim): bool
    {
        return data_get($this->claims, $claim) !== null;
    }

    public function subject(): string
    {
        return (string) ($this->claims['sub'] ?? '');
    }

    public function issuer(): ?string
    {
        return $this->claims['iss'] ?? null;
    }

    /** Authorized party: the client the token was issued to. */
    public function authorizedParty(): ?string
    {
        return $this->claims['azp'] ?? null;
    }

    /** Keycloak session id; links access, ID and logout tokens. */
    public function sessionId(): ?string
    {
        return $this->claims['sid'] ?? $this->claims['session_state'] ?? null;
    }

    public function type(): ?string
    {
        return $this->claims['typ'] ?? null;
    }

    /**
     * @return list<string>
     */
    public function audience(): array
    {
        $aud = $this->claims['aud'] ?? [];

        return array_values(array_map('strval', is_array($aud) ? $aud : [$aud]));
    }

    public function expiresAt(): ?CarbonImmutable
    {
        return isset($this->claims['exp']) ? CarbonImmutable::createFromTimestamp((int) $this->claims['exp']) : null;
    }

    public function isExpired(int $leeway = 0): bool
    {
        return isset($this->claims['exp']) && (int) $this->claims['exp'] + $leeway < time();
    }

    public function email(): ?string
    {
        return $this->claims['email'] ?? null;
    }

    public function name(): ?string
    {
        return $this->claims['name'] ?? null;
    }

    public function username(): ?string
    {
        return $this->claims['preferred_username'] ?? null;
    }

    /**
     * @return list<string>
     */
    public function realmRoles(): array
    {
        return array_values($this->claims['realm_access']['roles'] ?? []);
    }

    /**
     * @return list<string>
     */
    public function clientRoles(string $client): array
    {
        return array_values($this->claims['resource_access'][$client]['roles'] ?? []);
    }

    /**
     * @return array<string, list<string>> client => roles
     */
    public function allClientRoles(): array
    {
        $roles = [];

        foreach ($this->claims['resource_access'] ?? [] as $client => $access) {
            $roles[(string) $client] = array_values($access['roles'] ?? []);
        }

        return $roles;
    }

    /** Realm role check. */
    public function hasRole(string $role): bool
    {
        return in_array($role, $this->realmRoles(), true);
    }

    public function hasClientRole(string $client, string $role): bool
    {
        return in_array($role, $this->clientRoles($client), true);
    }

    /**
     * @param  iterable<string>  $roles
     */
    public function hasAnyRole(iterable $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        $scope = $this->claims['scope'] ?? '';

        return array_values(array_filter(explode(' ', is_string($scope) ? $scope : '')));
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes(), true);
    }

    /**
     * Organizations the user is a member of, normalised to alias => attributes.
     *
     * Keycloak emits either a list of aliases (["acme"]) or, when the mapper
     * adds ids/attributes, a map ({"acme": {"id": "...", ...}}). Both forms
     * are supported.
     *
     * @return array<string, array<string, mixed>>
     */
    public function organizations(string $claim = 'organization'): array
    {
        $value = $this->claims[$claim] ?? [];

        if (is_string($value)) {
            $value = [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $organizations = [];

        foreach ($value as $key => $attributes) {
            if (is_int($key)) {
                $organizations[(string) $attributes] = [];
            } else {
                $organizations[(string) $key] = is_array($attributes) ? $attributes : [];
            }
        }

        return $organizations;
    }

    public function belongsToOrganization(string $alias, string $claim = 'organization'): bool
    {
        return array_key_exists($alias, $this->organizations($claim));
    }

    public function toArray(): array
    {
        return $this->claims;
    }

    public function jsonSerialize(): array
    {
        return $this->claims;
    }

    public function __toString(): string
    {
        return $this->raw;
    }
}
