<?php

declare(strict_types=1);

namespace Workbench\App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use NicoDeBoer\Keycloak\Concerns\HasKeycloakIdentity;

class User extends Authenticatable
{
    use HasKeycloakIdentity;

    protected $fillable = ['name', 'email', 'keycloak_id'];
}
