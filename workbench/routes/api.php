<?php

use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Facades\Keycloak;

Route::middleware('auth:api')->group(function () {
    Route::get('/me', fn () => [
        'user' => auth()->user()?->only(['id', 'name', 'email', 'keycloak_id']),
        'realm_roles' => Keycloak::token()->realmRoles(),
        'scopes' => Keycloak::token()->scopes(),
        'organizations' => array_keys(Keycloak::token()->organizations()),
    ]);

    Route::get('/admin-only', fn () => ['ok' => true])->middleware('keycloak.role:admin');

    Route::get('/organization', fn () => ['organization' => Keycloak::organization()?->alias])
        ->middleware('keycloak.organization');
});
