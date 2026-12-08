<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use NicoDeBoer\Keycloak\KeycloakServiceProvider;
use NicoDeBoer\Keycloak\Testing\InteractsWithKeycloak;
use NicoDeBoer\Keycloak\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    use InteractsWithKeycloak;
    use RefreshDatabase;

    public const ISSUER = 'https://kc.test/realms/demo';

    protected function getPackageProviders($app): array
    {
        return [KeycloakServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        // Independent of the demo app settings in testbench.yaml.
        $app['config']->set('app.url', 'http://localhost');
        $app['config']->set('keycloak.base_url', 'https://kc.test');
        $app['config']->set('keycloak.internal_base_url', null);
        $app['config']->set('keycloak.web.scopes', ['openid', 'profile', 'email']);
        $app['config']->set('keycloak.realm', 'demo');
        $app['config']->set('keycloak.client_id', 'app');
        $app['config']->set('keycloak.client_secret', 'secret');
        $app['config']->set('keycloak.users.model', User::class);
        $app['config']->set('keycloak.tenancy.enabled', true);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.guards.api', ['driver' => 'keycloak']);
        $app['config']->set('session.driver', 'array');
        $app['config']->set('cache.default', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        $this->loadMigrationsFrom([__DIR__.'/Fixtures/migrations', __DIR__.'/../database/migrations']);
    }
}
