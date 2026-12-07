<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Users;

use Illuminate\Contracts\Auth\Authenticatable;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

final class StatelessUserProvisioner implements UserProvisioner
{
    public function resolve(KeycloakToken $token, bool $sync = true): ?Authenticatable
    {
        return $token->subject() === '' ? null : new KeycloakUser($token);
    }
}
