<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Users;

use Illuminate\Contracts\Auth\Authenticatable;
use NicoDeBoer\Keycloak\Concerns\HasKeycloakIdentity;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

/**
 * Database-less user built from a token (stateless mode).
 */
final class KeycloakUser implements Authenticatable
{
    use HasKeycloakIdentity;

    public function __construct(KeycloakToken $token)
    {
        $this->setKeycloakToken($token);
    }

    public function __get(string $name): mixed
    {
        return match ($name) {
            'id', 'sub' => $this->getAuthIdentifier(),
            'email' => $this->keycloakToken()?->email(),
            'name' => $this->keycloakToken()?->name(),
            'username' => $this->keycloakToken()?->username(),
            default => $this->keycloakToken()?->get($name),
        };
    }

    public function __isset(string $name): bool
    {
        return $this->__get($name) !== null;
    }

    public function getAuthIdentifierName(): string
    {
        return 'sub';
    }

    public function getAuthIdentifier(): string
    {
        return (string) $this->keycloakToken()?->subject();
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getAuthPassword(): string
    {
        return '';
    }

    public function getRememberToken(): ?string
    {
        return null;
    }

    public function setRememberToken($value): void
    {
    }

    public function getRememberTokenName(): string
    {
        return '';
    }
}
