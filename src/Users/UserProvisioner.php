<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Users;

use Illuminate\Contracts\Auth\Authenticatable;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

/**
 * Maps a validated Keycloak token to a Laravel user.
 */
interface UserProvisioner
{
    /**
     * @param  bool  $sync  create missing users and update attributes from the token
     */
    public function resolve(KeycloakToken $token, bool $sync = true): ?Authenticatable;
}
