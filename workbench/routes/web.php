<?php

use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Facades\Keycloak;

Route::view('/', 'demo::welcome')->name('home');

// Laravel's "auth" middleware sends guests to the route named "login".
Route::get('/login', fn () => redirect()->route('keycloak.login', request()->only('redirect')))->name('login');

Route::middleware(['auth', 'keycloak.web'])->group(function () {
    Route::get('/dashboard', fn () => view('demo::dashboard', [
        'user' => auth()->user(),
        'token' => Keycloak::token(),
        'tokens' => Keycloak::sessionTokens(),
        'organization' => Keycloak::organization(),
    ]))->name('dashboard');

    Route::get('/organization', fn () => view('demo::organization', [
        'organization' => Keycloak::organization(),
    ]))->middleware('keycloak.organization')->name('organization');

    Route::get('/admin/users', fn () => view('demo::admin-users', [
        'users' => Keycloak::admin()->users(['max' => 50]),
        'organizations' => Keycloak::admin()->organizations(['briefRepresentation' => 'true']),
    ]))->middleware('keycloak.role:admin')->name('admin.users');

    Route::get('/token', fn () => response()->json(Keycloak::token()?->claims, options: JSON_PRETTY_PRINT))->name('token');
});
