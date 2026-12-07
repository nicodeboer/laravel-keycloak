<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Feature;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Facades\Keycloak;
use NicoDeBoer\Keycloak\Tests\Fixtures\User;
use NicoDeBoer\Keycloak\Tests\TestCase;
use NicoDeBoer\Keycloak\Users\KeycloakUser;

final class ApiGuardTest extends TestCase
{
    private const SUB = 'f3b7c1d2-0000-4000-8000-000000000001';

    protected function defineRoutes($router): void
    {
        Route::middleware('auth:api')->group(function () {
            Route::get('/api/me', fn () => [
                'id' => auth()->id(),
                'class' => get_class(auth()->user()),
                'sub' => Keycloak::token()?->subject(),
            ]);
            Route::get('/api/admin', fn () => 'ok')->middleware('keycloak.role:admin,billing:invoice-admin');
            Route::get('/api/orders', fn () => 'ok')->middleware('keycloak.scope:orders.read');
            Route::get('/api/gate', fn () => [
                'admin' => Gate::allows('role:admin'),
                'client' => Gate::allows('role:billing:invoice-admin'),
                'default-client' => Gate::allows('client-role:editor'),
                'scope' => Gate::allows('scope:orders.read'),
                'org' => Gate::allows('org:acme'),
                'user-helper' => auth()->user()->hasRole('admin'),
            ]);
        });
    }

    public function test_valid_token_authenticates_existing_local_user(): void
    {
        $user = User::create(['name' => 'Jane', 'email' => 'jane@example.com', 'keycloak_id' => self::SUB]);

        $this->actingAsKeycloak(['sub' => self::SUB])
            ->getJson('/api/me')
            ->assertOk()
            ->assertJson(['id' => $user->id, 'class' => User::class, 'sub' => self::SUB]);
    }

    public function test_api_requests_do_not_provision_by_default(): void
    {
        $this->actingAsKeycloak(['sub' => 'unknown-subject'])->getJson('/api/me')->assertUnauthorized();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_api_requests_provision_when_enabled(): void
    {
        config(['keycloak.users.sync_on_api_request' => true]);

        $this->actingAsKeycloak(['sub' => 'new-subject', 'email' => 'new@example.com', 'name' => 'New'])->getJson('/api/me')->assertOk();
        $this->assertDatabaseHas('users', ['keycloak_id' => 'new-subject', 'email' => 'new@example.com', 'name' => 'New']);
    }

    public function test_stateless_mode_needs_no_database(): void
    {
        config(['keycloak.users.mode' => 'stateless']);

        $this->actingAsKeycloak(['sub' => 'abc'])
            ->getJson('/api/me')
            ->assertOk()
            ->assertJson(['id' => 'abc', 'class' => KeycloakUser::class]);
    }

    public function test_missing_or_invalid_token_is_unauthorized(): void
    {
        $this->fakeKeycloak();
        $this->getJson('/api/me')->assertUnauthorized();
        $this->withToken('not.a.jwt')->getJson('/api/me')->assertUnauthorized();
    }

    public function test_role_middleware(): void
    {
        config(['keycloak.users.mode' => 'stateless']);

        $this->actingAsKeycloak()->getJson('/api/admin')->assertForbidden();
        $this->actingAsKeycloak(['realm_access' => ['roles' => ['admin']]])->getJson('/api/admin')->assertOk();
        $this->actingAsKeycloak(['resource_access' => ['billing' => ['roles' => ['invoice-admin']]]])->getJson('/api/admin')->assertOk();
    }

    public function test_scope_middleware(): void
    {
        config(['keycloak.users.mode' => 'stateless']);

        $this->actingAsKeycloak(['scope' => 'openid'])->getJson('/api/orders')->assertForbidden();
        $this->actingAsKeycloak(['scope' => 'openid orders.read'])->getJson('/api/orders')->assertOk();
    }

    public function test_gate_abilities(): void
    {
        config(['keycloak.users.mode' => 'stateless']);

        $this->actingAsKeycloak([
            'realm_access' => ['roles' => ['admin']],
            'resource_access' => ['billing' => ['roles' => ['invoice-admin']], 'app' => ['roles' => ['editor']]],
            'scope' => 'orders.read',
            'organization' => ['acme'],
        ])->getJson('/api/gate')->assertExactJson([
            'admin' => true, 'client' => true, 'default-client' => true, 'scope' => true, 'org' => true, 'user-helper' => true,
        ]);

        $this->actingAsKeycloak()->getJson('/api/gate')->assertExactJson([
            'admin' => false, 'client' => false, 'default-client' => false, 'scope' => false, 'org' => false, 'user-helper' => false,
        ]);
    }

    public function test_match_existing_user_by_verified_email(): void
    {
        config(['keycloak.users.match_existing_by_email' => true, 'keycloak.users.sync_on_api_request' => true]);
        $legacy = User::create(['name' => 'Legacy', 'email' => 'jane@example.com', 'password' => 'x']);

        $this->actingAsKeycloak(['sub' => 'kc-1', 'email' => 'jane@example.com', 'email_verified' => true])->getJson('/api/me')->assertOk()->assertJson(['id' => $legacy->id]);
        $this->assertSame('kc-1', $legacy->fresh()->keycloak_id);
        $this->assertDatabaseCount('users', 1);
    }
}
