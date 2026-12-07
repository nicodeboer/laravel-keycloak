<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests\Feature;

use Illuminate\Support\Facades\Route;
use NicoDeBoer\Keycloak\Facades\Keycloak;
use NicoDeBoer\Keycloak\Tests\Fixtures\User;
use NicoDeBoer\Keycloak\Tests\TestCase;

final class TenancyTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('keycloak.users.mode', 'stateless');
    }

    protected function defineRoutes($router): void
    {
        Route::middleware(['auth:api', 'keycloak.organization'])->get('/api/projects', fn () => [
            'organization' => Keycloak::organization()?->alias,
            'id' => Keycloak::organization()?->id(),
            'tier' => Keycloak::organization()?->attribute('tier'),
        ]);

        Route::middleware(['auth:api', 'keycloak.organization'])->get('/api/orgs/{organization}/projects', fn () => ['organization' => Keycloak::organization()?->alias]);

        Route::middleware(['auth:api', 'keycloak.organization:acme'])->get('/api/acme-only', fn () => 'ok');

        Route::middleware(['web', 'auth', 'keycloak.organization'])->get('/app', fn () => auth()->user()->currentOrganization()?->alias);
        Route::get('/login', fn () => 'login')->name('login');
    }

    public function test_header_selects_organization_the_user_belongs_to(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme' => ['id' => 'org-1', 'tier' => ['gold']], 'globex' => []]])
            ->withHeader('X-Organization', 'acme')
            ->getJson('/api/projects')
            ->assertOk()
            ->assertExactJson(['organization' => 'acme', 'id' => 'org-1', 'tier' => 'gold']);
    }

    public function test_header_for_foreign_organization_is_forbidden(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme']])
            ->withHeader('X-Organization', 'initech')
            ->getJson('/api/projects')
            ->assertForbidden();
    }

    public function test_single_membership_is_selected_automatically(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme']])
            ->getJson('/api/projects')
            ->assertOk()
            ->assertJson(['organization' => 'acme']);
    }

    public function test_ambiguous_membership_without_selection_is_forbidden(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme', 'globex']])->getJson('/api/projects')->assertForbidden();
    }

    public function test_no_membership_is_forbidden(): void
    {
        $this->actingAsKeycloak()->getJson('/api/projects')->assertForbidden();
    }

    public function test_route_parameter_selects_organization(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme', 'globex']])
            ->getJson('/api/orgs/globex/projects')->assertOk()->assertJson(['organization' => 'globex']);

        $this->actingAsKeycloak(['organization' => ['acme']])
            ->getJson('/api/orgs/globex/projects')->assertForbidden();
    }

    public function test_fixed_organization_middleware(): void
    {
        $this->actingAsKeycloak(['organization' => ['acme']])->getJson('/api/acme-only')->assertOk();
        $this->actingAsKeycloak(['organization' => ['globex']])->getJson('/api/acme-only')->assertForbidden();
    }

    public function test_web_switcher_stores_choice_in_session(): void
    {
        config(['keycloak.users.mode' => 'eloquent']);
        $user = User::create(['name' => 'Jane', 'email' => 'jane@example.com', 'keycloak_id' => 'kc-1']);
        $this->actingAsKeycloakUser($user, ['organization' => ['acme', 'globex']]);

        $this->get('/app')->assertForbidden();

        $this->post('/auth/keycloak/organization', ['organization' => 'globex', 'redirect' => '/app'])->assertRedirect('/app');
        $this->get('/app')->assertOk()->assertSee('globex');
    }

    public function test_web_switch_to_unknown_organization_goes_through_keycloak(): void
    {
        config(['keycloak.users.mode' => 'eloquent']);
        $user = User::create(['name' => 'Jane', 'email' => 'jane@example.com', 'keycloak_id' => 'kc-1']);
        $this->actingAsKeycloakUser($user, ['organization' => ['acme']]);

        $this->post('/auth/keycloak/organization', ['organization' => 'newco'])
            ->assertRedirect(route('keycloak.login', ['organization' => 'newco']));
    }
}
