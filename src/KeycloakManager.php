<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak;

use Illuminate\Contracts\Container\Container;
use Illuminate\Http\Client\PendingRequest;
use NicoDeBoer\Keycloak\Admin\AdminClient;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\OAuth\TokenSet;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\TokenStore;
use NicoDeBoer\Keycloak\Support\UnverifiedJwt;
use NicoDeBoer\Keycloak\Tenancy\Organization;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\Keycloak\Token\TokenValidator;

/**
 * Entry point behind the Keycloak facade.
 *
 * Holds the access token of the current request: set by the API guard for
 * bearer requests, or read from the session token store for web logins.
 */
class KeycloakManager
{
    private ?KeycloakToken $token = null;

    public function __construct(private readonly Container $container)
    {
    }

    public function client(): OidcClient
    {
        return $this->container->make(OidcClient::class);
    }

    public function validator(): TokenValidator
    {
        return $this->container->make(TokenValidator::class);
    }

    public function admin(): AdminClient
    {
        return $this->container->make(AdminClient::class);
    }

    public function setToken(?KeycloakToken $token): void
    {
        $this->token = $token;
    }

    /**
     * The current user's access token, if any.
     */
    public function token(): ?KeycloakToken
    {
        if ($this->token !== null) {
            return $this->token;
        }

        $tokens = $this->sessionTokens();

        if ($tokens === null) {
            return null;
        }

        // Session tokens were verified at login/refresh and are stored server-side.
        $claims = UnverifiedJwt::claims($tokens->accessToken);

        return $claims === null ? null : new KeycloakToken($tokens->accessToken, $claims);
    }

    /** Token set of the web session (access, refresh and ID token). */
    public function sessionTokens(): ?TokenSet
    {
        $request = $this->container->bound('request') ? $this->container->make('request') : null;

        if ($request === null || ! $request->hasSession()) {
            return null;
        }

        return (new TokenStore($request->session()))->get();
    }

    public function organization(): ?Organization
    {
        return $this->container->make(TenantManager::class)->current();
    }

    /**
     * Client-credentials token for calling other services as this application.
     *
     * @param  list<string>  $scopes
     */
    public function serviceToken(array $scopes = []): string
    {
        return $this->client()->clientCredentialsToken($scopes);
    }

    /**
     * Exchange the current user's token for one aimed at another service.
     *
     * @param  list<string>  $scopes
     */
    public function exchangeFor(string $audience, array $scopes = []): TokenSet
    {
        $token = $this->token() ?? throw new KeycloakException('No current Keycloak token to exchange.');

        return $this->client()->exchangeToken($token->raw, $audience, $scopes);
    }

    /**
     * HTTP request pre-authenticated as this application (client credentials).
     *
     * @param  list<string>  $scopes
     */
    public function asService(array $scopes = []): PendingRequest
    {
        return $this->http()->withToken($this->serviceToken($scopes));
    }

    /**
     * HTTP request on behalf of the current user, via token exchange.
     *
     * @param  list<string>  $scopes
     */
    public function onBehalfOf(string $audience, array $scopes = []): PendingRequest
    {
        return $this->http()->withToken($this->exchangeFor($audience, $scopes)->accessToken);
    }

    private function http(): PendingRequest
    {
        return $this->container->make(HttpClient::class)->request();
    }
}
