<?php

use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Http\Controllers\BackchannelLogoutController;
use NicoDeBoer\Keycloak\Http\Controllers\CallbackController;
use NicoDeBoer\Keycloak\Http\Controllers\LoginController;
use NicoDeBoer\Keycloak\Http\Controllers\LogoutController;
use NicoDeBoer\Keycloak\Http\Controllers\SwitchOrganizationController;

$config = config('keycloak.routes');

Route::prefix($config['prefix'])
    ->name($config['name_prefix'])
    ->group(function () use ($config) {
        Route::middleware($config['middleware'])->group(function () {
            Route::get('login', LoginController::class)->name('login');
            Route::get('callback', CallbackController::class)->name('callback');
            Route::post('logout', LogoutController::class)->name('logout');
            Route::post('organization', SwitchOrganizationController::class)->name('organization.switch');
        });

        // Server-to-server from Keycloak: no session, no CSRF.
        Route::post('backchannel-logout', BackchannelLogoutController::class)->name('backchannel-logout');
    });
