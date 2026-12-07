<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Fixtures;

use Illuminate\Foundation\Auth\User as Authenticatable;
use NicoDeBoer\Keycloak\Concerns\HasKeycloakIdentity;

class User extends Authenticatable
{
    use HasKeycloakIdentity;

    protected $table = 'users';

    protected $guarded = [];
}
