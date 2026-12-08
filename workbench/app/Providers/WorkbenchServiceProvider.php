<?php

declare(strict_types=1);

namespace Workbench\App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Workbench\App\Console\SetupKeycloakCommand;
use Workbench\App\Models\User;

/**
 * Wires the demo application: user model, guards, scopes, routes and views.
 */
class WorkbenchServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $config = $this->app['config'];

        $config->set('auth.providers.users.model', User::class);
        $config->set('auth.guards.api', ['driver' => 'keycloak', 'sync_users' => true]);
        $config->set('keycloak.users.model', User::class);

        // All organization memberships in the token, so the switcher works without re-login.
        $config->set('keycloak.web.scopes', ['openid', 'profile', 'email', 'organization:*']);
        $config->set('keycloak.web.redirect_after_login', '/dashboard');
        $config->set('keycloak.tenancy.sources', ['session', 'header', 'single']);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'demo');

        Route::middleware('web')->group(__DIR__.'/../../routes/web.php');
        Route::middleware('api')->prefix('api')->group(__DIR__.'/../../routes/api.php');

        if ($this->app->runningInConsole()) {
            $this->commands([SetupKeycloakCommand::class]);
        }
    }
}
