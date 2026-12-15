<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Auth\KeycloakGuard;
use NicoDeBoer\Keycloak\Console\CheckCommand;
use NicoDeBoer\Keycloak\Console\InstallCommand;
use NicoDeBoer\Keycloak\Http\Middleware\EnsureKeycloakSession;
use NicoDeBoer\Keycloak\Http\Middleware\RequireOrganization;
use NicoDeBoer\Keycloak\Http\Middleware\RequireRole;
use NicoDeBoer\Keycloak\Http\Middleware\RequireScope;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use NicoDeBoer\Keycloak\Support\SessionRevocations;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use NicoDeBoer\Keycloak\Token\JwksProvider;
use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use NicoDeBoer\Keycloak\Users\EloquentUserProvisioner;
use NicoDeBoer\Keycloak\Users\StatelessUserProvisioner;
use NicoDeBoer\Keycloak\Users\UserProvisioner;

final class KeycloakServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/keycloak.php', 'keycloak');

        $this->app->singleton(Realm::class, fn (Application $app) => Realm::fromConfig($app['config']['keycloak']));

        $this->app->singleton(HttpClient::class, fn (Application $app) => new HttpClient($app, $app['config']['keycloak.http'] ?? []));

        $this->app->singleton(JwksProvider::class, fn (Application $app) => new JwksProvider(
            $app->make(Realm::class),
            $app->make(HttpClient::class),
            $app['cache']->store($app['config']['keycloak.jwks.cache_store']),
            $app['config']['keycloak.jwks'] ?? [],
        ));

        $this->app->singleton(TokenValidator::class, fn (Application $app) => new TokenValidator(
            $app->make(Realm::class),
            $app->make(JwksProvider::class),
            (string) $app['config']['keycloak.client_id'],
            $app['config']['keycloak.token'] ?? [],
        ));

        $this->app->singleton(OidcClient::class, fn (Application $app) => new OidcClient(
            $app->make(Realm::class),
            $app->make(HttpClient::class),
            $app['cache']->store($app['config']['keycloak.jwks.cache_store']),
            (string) $app['config']['keycloak.client_id'],
            $app['config']['keycloak.client_secret'],
            (int) ($app['config']['keycloak.service_tokens.cache_margin'] ?? 30),
        ));

        $this->app->singleton(AdminClient::class, function (Application $app) {
            $config = $app['config']['keycloak'];
            $serviceAccount = empty($config['admin']['client_id'])
                ? $app->make(OidcClient::class)
                : new OidcClient(
                    $app->make(Realm::class),
                    $app->make(HttpClient::class),
                    $app['cache']->store($config['jwks']['cache_store'] ?? null),
                    (string) $config['admin']['client_id'],
                    $config['admin']['client_secret'] ?? null,
                );

            return new AdminClient($app->make(Realm::class), $app->make(HttpClient::class), $serviceAccount);
        });

        $this->app->singleton(SessionRevocations::class, fn (Application $app) => new SessionRevocations(
            $app['cache']->store($app['config']['keycloak.jwks.cache_store']),
        ));

        $this->app->bind(UserProvisioner::class, fn (Application $app) => match ($app['config']['keycloak.users.mode']) {
            'stateless' => new StatelessUserProvisioner,
            default => new EloquentUserProvisioner($app['config']['keycloak.users'], $app['events']),
        });

        // Request-scoped state (current token / organization).
        $this->app->scoped(KeycloakManager::class, fn (Application $app) => new KeycloakManager($app));

        $this->app->scoped(TenantManager::class, fn (Application $app) => new TenantManager(
            $app->make(KeycloakManager::class),
            $app['config']['keycloak.tenancy'] ?? [],
            $app->bound('request') ? $app['request'] : null,
        ));
    }

    public function boot(Router $router): void
    {
        $this->registerGuard();
        $this->registerMiddleware($router);
        $this->registerGate();

        if ($this->app['config']['keycloak.routes.enabled']) {
            $this->loadRoutesFrom(__DIR__.'/../routes/keycloak.php');
        }

        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../config/keycloak.php' => config_path('keycloak.php')], 'keycloak-config');
            $this->publishesMigrations([__DIR__.'/../database/migrations' => database_path('migrations')], 'keycloak-migrations');
            $this->commands([InstallCommand::class, CheckCommand::class]);
        }
    }

    private function registerGuard(): void
    {
        Auth::extend('keycloak', function (Application $app, string $name, array $config) {
            $guard = new KeycloakGuard(
                $app['request'],
                $app->make(TokenValidator::class),
                $app->make(UserProvisioner::class),
                $app->make(KeycloakManager::class),
                (bool) ($config['sync_users'] ?? $app['config']['keycloak.users.sync_on_api_request']),
                $app->bound('log') ? $app['log'] : null,
            );

            $app->refresh('request', $guard, 'setRequest');

            return $guard;
        });
    }

    private function registerMiddleware(Router $router): void
    {
        $router->aliasMiddleware('keycloak.web', EnsureKeycloakSession::class);
        $router->aliasMiddleware('keycloak.role', RequireRole::class);
        $router->aliasMiddleware('keycloak.scope', RequireScope::class);
        $router->aliasMiddleware('keycloak.organization', RequireOrganization::class);
    }

    /**
     * Ability prefixes:
     *   role:admin                 realm role
     *   role:billing:manage        client role "manage" of client "billing"
     *   client-role:manage         role of the default client
     *   scope:orders.read          OAuth scope
     *   org:acme                   membership of organization "acme"
     */
    private function registerGate(): void
    {
        if (! $this->app['config']['keycloak.authorization.register_gate']) {
            return;
        }

        Gate::before(function (?Authenticatable $user, string $ability) {
            if (! str_contains($ability, ':')) {
                return null;
            }

            [$type, $value] = explode(':', $ability, 2);

            if (! in_array($type, ['role', 'client-role', 'scope', 'org'], true)) {
                return null;
            }

            $token = $this->tokenFor($user);

            if ($token === null) {
                return false;
            }

            $config = $this->app['config'];

            return match ($type) {
                'role' => str_contains($value, ':')
                    ? $token->hasClientRole(...explode(':', $value, 2))
                    : $token->hasRole($value),
                'client-role' => $token->hasClientRole((string) ($config['keycloak.authorization.default_client'] ?: $config['keycloak.client_id']), $value),
                'scope' => $token->hasScope($value),
                'org' => $token->belongsToOrganization($value, $config['keycloak.tenancy.claim'] ?? 'organization'),
            };
        });
    }

    private function tokenFor(?Authenticatable $user): ?KeycloakToken
    {
        if ($user !== null && method_exists($user, 'keycloakToken')) {
            return $user->keycloakToken();
        }

        if ($user === null) {
            return null;
        }

        // The current token only describes the user it was issued to: never
        // decide abilities of another user (Gate::forUser()) with it.
        $token = $this->app->make(KeycloakManager::class)->token();
        $subject = $user instanceof Model
            ? $user->getAttribute($this->app['config']['keycloak.users.identifier_column'] ?? 'keycloak_id')
            : $user->getAuthIdentifier();

        return $token !== null && $subject !== null && (string) $subject === $token->subject() ? $token : null;
    }
}
