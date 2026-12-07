<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\OAuth;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use NicoDeBoer\Keycloak\Exceptions\OAuthException;
use NicoDeBoer\Keycloak\Support\HttpClient;
use NicoDeBoer\Keycloak\Support\Realm;
use Throwable;

/**
 * Talks to the Keycloak OpenID Connect endpoints for one confidential client.
 */
class OidcClient
{
    public const GRANT_TOKEN_EXCHANGE = 'urn:ietf:params:oauth:grant-type:token-exchange';

    public const TOKEN_TYPE_ACCESS = 'urn:ietf:params:oauth:token-type:access_token';

    public const TOKEN_TYPE_REFRESH = 'urn:ietf:params:oauth:token-type:refresh_token';

    public function __construct(
        private readonly Realm $realm,
        private readonly HttpClient $http,
        private readonly Cache $cache,
        private readonly string $clientId,
        private readonly ?string $clientSecret,
        private readonly int $serviceTokenMargin = 30,
    ) {
    }

    public function clientId(): string
    {
        return $this->clientId;
    }

    public function realm(): Realm
    {
        return $this->realm;
    }

    /**
     * Build the browser redirect URL for the authorization code flow.
     *
     * @param  list<string>  $scopes
     * @param  array<string, string|null>  $extra  e.g. kc_idp_hint, login_hint, prompt, ui_locales
     */
    public function authorizationUrl(
        string $redirectUri,
        string $state,
        string $nonce,
        string $codeChallenge,
        array $scopes = ['openid'],
        array $extra = [],
    ): string {
        $query = array_filter([
            'client_id' => $this->clientId,
            'response_type' => 'code',
            'redirect_uri' => $redirectUri,
            'scope' => implode(' ', array_unique($scopes)),
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
            ...$extra,
        ], static fn ($v) => $v !== null && $v !== '');

        return $this->realm->authorizationEndpoint().'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCode(string $code, string $redirectUri, string $codeVerifier): TokenSet
    {
        return $this->tokenRequest('Authorization code exchange', [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $codeVerifier,
        ]);
    }

    public function refresh(string $refreshToken): TokenSet
    {
        return $this->tokenRequest('Token refresh', [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);
    }

    /**
     * Service-to-service token (client credentials), cached until shortly before expiry.
     *
     * @param  list<string>  $scopes
     */
    public function clientCredentialsToken(array $scopes = [], bool $fresh = false): string
    {
        $cacheKey = 'keycloak:cc:'.sha1($this->realm->tokenEndpoint().'|'.$this->clientId.'|'.implode(' ', $scopes));

        if (! $fresh && is_string($cached = $this->cache->get($cacheKey))) {
            return $cached;
        }

        $tokens = $this->tokenRequest('Client credentials grant', array_filter([
            'grant_type' => 'client_credentials',
            'scope' => $scopes ? implode(' ', $scopes) : null,
        ]));

        $ttl = ($tokens->expiresAt ?? time() + 60) - time() - $this->serviceTokenMargin;

        if ($ttl > 0) {
            $this->cache->put($cacheKey, $tokens->accessToken, $ttl);
        }

        return $tokens->accessToken;
    }

    /**
     * OAuth 2.0 Token Exchange (RFC 8693) – e.g. obtain a token for a
     * downstream API on behalf of the current user (Keycloak 26.2+ standard
     * token exchange).
     *
     * @param  list<string>  $scopes
     */
    public function exchangeToken(
        string $subjectToken,
        ?string $audience = null,
        array $scopes = [],
        string $requestedTokenType = self::TOKEN_TYPE_ACCESS,
    ): TokenSet {
        return $this->tokenRequest('Token exchange', array_filter([
            'grant_type' => self::GRANT_TOKEN_EXCHANGE,
            'subject_token' => $subjectToken,
            'subject_token_type' => self::TOKEN_TYPE_ACCESS,
            'requested_token_type' => $requestedTokenType,
            'audience' => $audience,
            'scope' => $scopes ? implode(' ', $scopes) : null,
        ]));
    }

    /** Revoke a refresh or access token (RFC 7009). */
    public function revoke(string $token, string $hint = 'refresh_token'): void
    {
        $response = $this->send(fn (PendingRequest $r) => $r->post($this->realm->revocationEndpoint(), $this->withClientAuth([
            'token' => $token,
            'token_type_hint' => $hint,
        ])), 'Token revocation');

        if (! $response->successful()) {
            throw OAuthException::fromResponse('Token revocation', $response);
        }
    }

    /**
     * Server-side logout of the Keycloak session belonging to a refresh token.
     */
    public function logoutSession(string $refreshToken): void
    {
        $response = $this->send(fn (PendingRequest $r) => $r->post(
            $this->realm->backchannelEndSessionEndpoint(),
            $this->withClientAuth(['refresh_token' => $refreshToken]),
        ), 'Session logout');

        if (! $response->successful()) {
            throw OAuthException::fromResponse('Session logout', $response);
        }
    }

    /**
     * RP-initiated logout URL (browser redirect).
     */
    public function logoutUrl(?string $idTokenHint, ?string $postLogoutRedirectUri = null, ?string $state = null): string
    {
        $query = array_filter([
            'client_id' => $this->clientId,
            'id_token_hint' => $idTokenHint,
            'post_logout_redirect_uri' => $postLogoutRedirectUri,
            'state' => $state,
        ]);

        return $this->realm->endSessionEndpoint().($query ? '?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986) : '');
    }

    /**
     * @return array<string, mixed>
     */
    public function userinfo(string $accessToken): array
    {
        $response = $this->send(fn (PendingRequest $r) => $r->withToken($accessToken)->get($this->realm->userinfoEndpoint()), 'Userinfo');

        if (! $response->successful()) {
            throw OAuthException::fromResponse('Userinfo', $response);
        }

        return (array) $response->json();
    }

    /**
     * @return array<string, mixed>
     */
    public function discovery(): array
    {
        $response = $this->send(fn (PendingRequest $r) => $r->get($this->realm->discoveryEndpoint()), 'Discovery');

        if (! $response->successful()) {
            throw OAuthException::fromResponse('Discovery', $response);
        }

        return (array) $response->json();
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function tokenRequest(string $context, array $params): TokenSet
    {
        $response = $this->send(
            fn (PendingRequest $r) => $r->post($this->realm->tokenEndpoint(), $this->withClientAuth($params)),
            $context,
        );

        if (! $response->successful() || ! is_string($response->json('access_token'))) {
            throw OAuthException::fromResponse($context, $response);
        }

        return TokenSet::fromResponse((array) $response->json());
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function withClientAuth(array $params): array
    {
        return array_filter([
            ...$params,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ], static fn ($v) => $v !== null);
    }

    /**
     * @param  callable(PendingRequest): Response  $call
     */
    private function send(callable $call, string $context): Response
    {
        try {
            return $call($this->http->request()->asForm());
        } catch (Throwable $e) {
            throw new OAuthException("{$context} failed: ".$e->getMessage());
        }
    }
}
