<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Concerns;

use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Tenancy\Organization;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

/**
 * Add to your User model to get role/scope/organization helpers that read
 * from the current Keycloak token.
 */
trait HasKeycloakIdentity
{
    protected ?KeycloakToken $keycloakToken = null;

    public function setKeycloakToken(?KeycloakToken $token): static
    {
        $this->keycloakToken = $token;

        return $this;
    }

    public function keycloakToken(): ?KeycloakToken
    {
        if ($this->keycloakToken !== null) {
            return $this->keycloakToken;
        }

        if (! function_exists('app') || ! app()->bound(KeycloakManager::class)) {
            return null;
        }

        $token = app(KeycloakManager::class)->token();

        return $token !== null && $token->subject() === $this->keycloakSubject() ? $token : null;
    }

    public function keycloakSubject(): ?string
    {
        if ($this->keycloakToken !== null) {
            return $this->keycloakToken->subject();
        }

        if (method_exists($this, 'getAttribute')) {
            $value = $this->getAttribute(config('keycloak.users.identifier_column', 'keycloak_id'));

            return $value === null ? null : (string) $value;
        }

        return null;
    }

    /** Realm role, or "client:role" for a client role. */
    public function hasRole(string $role): bool
    {
        $token = $this->keycloakToken();

        if ($token === null) {
            return false;
        }

        if (str_contains($role, ':')) {
            [$client, $clientRole] = explode(':', $role, 2);

            return $token->hasClientRole($client, $clientRole);
        }

        return $token->hasRole($role);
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

    /** Client role; defaults to keycloak.authorization.default_client or the app's client. */
    public function hasClientRole(string $role, ?string $client = null): bool
    {
        $client ??= config('keycloak.authorization.default_client') ?: config('keycloak.client_id');

        return (bool) $this->keycloakToken()?->hasClientRole((string) $client, $role);
    }

    public function hasScope(string $scope): bool
    {
        return (bool) $this->keycloakToken()?->hasScope($scope);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function keycloakOrganizations(): array
    {
        return $this->keycloakToken()?->organizations(config('keycloak.tenancy.claim', 'organization')) ?? [];
    }

    public function belongsToOrganization(string $alias): bool
    {
        return array_key_exists($alias, $this->keycloakOrganizations());
    }

    public function currentOrganization(): ?Organization
    {
        return app(TenantManager::class)->current();
    }
}
