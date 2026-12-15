<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Security;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Tests\TestCase;

/**
 * PoC: Gate abilities (role:, scope:, org:) evaluated for a user model
 * without HasKeycloakIdentity used the token of the CURRENT request,
 * whoever the user was. Gate::forUser($member)->allows('role:admin') was
 * true whenever the caller was an admin, so role checks about another user
 * (e.g. "may this member approve invoices?") were decided by the caller's
 * roles (CWE-863).
 */
final class GateUsesOtherUsersTokenTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('keycloak.users.model', PlainUser::class);
        $app['config']->set('auth.providers.users.model', PlainUser::class);
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('auth:api')->get('/api/check/{user}', fn (string $user) => [
            'self' => Gate::allows('role:admin'),
            'other' => Gate::forUser(PlainUser::findOrFail($user))->allows('role:admin'),
            'other-org' => Gate::forUser(PlainUser::findOrFail($user))->allows('org:acme'),
        ]);
    }

    public function test_gate_for_another_user_does_not_use_the_callers_token(): void
    {
        PlainUser::create(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'x', 'keycloak_id' => 'sub-admin']);
        $member = PlainUser::create(['name' => 'Member', 'email' => 'member@example.com', 'password' => 'x', 'keycloak_id' => 'sub-member']);

        $this->actingAsKeycloak([
            'sub' => 'sub-admin',
            'realm_access' => ['roles' => ['admin']],
            'organization' => ['acme'],
        ])
            ->getJson('/api/check/'.$member->id)
            ->assertOk()
            ->assertExactJson(['self' => true, 'other' => false, 'other-org' => false]);
    }
}

final class PlainUser extends Authenticatable
{
    protected $table = 'users';

    protected $guarded = [];
}
