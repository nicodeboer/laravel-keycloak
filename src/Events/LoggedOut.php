<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Events;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use NicoDeBoer\Keycloak\Token\KeycloakToken;

final class LoggedOut
{
    use Dispatchable;

    public function __construct(public ?Authenticatable $user)
    {
    }
}
