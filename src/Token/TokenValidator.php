<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Token;

use Firebase\JWT\JWT;
use NicoDeBoer\Keycloak\Exceptions\InvalidTokenException;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\Support\Realm;
use Throwable;

/**
 * Validates Keycloak-issued JWTs offline against the cached realm keys.
 *
 * Checks: signature (asymmetric algorithms only), exp/nbf/iat with leeway,
 * issuer, audience/authorized party, Keycloak "typ" claim and optionally
 * the nonce (ID tokens).
 */
class TokenValidator
{
    public const TYPE_ACCESS = 'Bearer';

    public const TYPE_ID = 'ID';

    public const TYPE_LOGOUT = 'Logout';

    /**
     * @param  array{audience?: list<string>, leeway?: int, algorithms?: list<string>}  $config
     */
    public function __construct(
        private readonly Realm $realm,
        private readonly JwksProvider $jwks,
        private readonly string $clientId,
        private readonly array $config = [],
    ) {
    }

    /** Validate an access token (Authorization: Bearer ...). */
    public function validateAccessToken(string $jwt): KeycloakToken
    {
        $token = $this->decode($jwt);

        $this->assertType($token, self::TYPE_ACCESS);
        $this->assertAccessAudience($token);

        return $token;
    }

    /** Validate an ID token from the authorization code flow. */
    public function validateIdToken(string $jwt, ?string $nonce = null): KeycloakToken
    {
        $token = $this->decode($jwt);

        $this->assertType($token, self::TYPE_ID);

        if (! in_array($this->clientId, $token->audience(), true)) {
            throw new InvalidTokenException('ID token audience does not contain this client.');
        }

        if ($nonce !== null && ! hash_equals($nonce, (string) $token->get('nonce', ''))) {
            throw new InvalidTokenException('ID token nonce mismatch.');
        }

        return $token;
    }

    /**
     * Validate an OIDC back-channel logout token.
     *
     * @see https://openid.net/specs/openid-connect-backchannel-1_0.html#Validation
     */
    public function validateLogoutToken(string $jwt): KeycloakToken
    {
        $token = $this->decode($jwt);

        if ($token->type() !== null && $token->type() !== self::TYPE_LOGOUT) {
            throw new InvalidTokenException('Not a logout token.');
        }

        if (! in_array($this->clientId, $token->audience(), true)) {
            throw new InvalidTokenException('Logout token audience does not contain this client.');
        }

        if (! array_key_exists('http://schemas.openid.net/event/backchannel-logout', (array) $token->get('events', []))) {
            throw new InvalidTokenException('Logout token lacks the back-channel logout event.');
        }

        if ($token->has('nonce')) {
            throw new InvalidTokenException('Logout token must not contain a nonce.');
        }

        if ($token->sessionId() === null && $token->subject() === '') {
            throw new InvalidTokenException('Logout token must contain sid or sub.');
        }

        return $token;
    }

    /**
     * Signature + time + issuer validation shared by all token types.
     */
    public function decode(string $jwt): KeycloakToken
    {
        $header = $this->header($jwt);
        $alg = $header['alg'] ?? null;

        if (! is_string($alg) || ! in_array($alg, $this->algorithms(), true)) {
            throw new InvalidTokenException('Unsupported or missing token algorithm.');
        }

        try {
            $keys = $this->jwks->keysFor($header['kid'] ?? null);
        } catch (KeycloakException $e) {
            throw new InvalidTokenException('Signing keys unavailable: '.$e->getMessage(), previous: $e);
        }

        if ($keys === []) {
            throw new InvalidTokenException('No signing keys available for this realm.');
        }

        $previousLeeway = JWT::$leeway;
        JWT::$leeway = (int) ($this->config['leeway'] ?? 30);

        try {
            $claims = json_decode(json_encode(JWT::decode($jwt, $keys), JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable $e) {
            throw new InvalidTokenException('Token rejected: '.$e->getMessage(), previous: $e);
        } finally {
            JWT::$leeway = $previousLeeway;
        }

        $token = new KeycloakToken($jwt, $claims);

        if ($token->issuer() !== $this->realm->issuer()) {
            throw new InvalidTokenException('Token issuer mismatch.');
        }

        return $token;
    }

    private function assertType(KeycloakToken $token, string $expected): void
    {
        // Keycloak always sets "typ"; tokens from other issuers may not.
        if ($token->type() !== null && strcasecmp($token->type(), $expected) !== 0) {
            throw new InvalidTokenException(sprintf('Expected a %s token, got %s.', $expected, $token->type()));
        }
    }

    private function assertAccessAudience(KeycloakToken $token): void
    {
        $accepted = array_values(array_filter($this->config['audience'] ?? []));

        if ($accepted !== []) {
            if (array_intersect($accepted, $token->audience()) === []) {
                throw new InvalidTokenException('Token audience not accepted.');
            }

            return;
        }

        if (! in_array($this->clientId, $token->audience(), true) && $token->authorizedParty() !== $this->clientId) {
            throw new InvalidTokenException('Token was not issued for this client (aud/azp).');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function header(string $jwt): array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            throw new InvalidTokenException('Malformed token.');
        }

        try {
            $header = json_decode(JWT::urlsafeB64Decode($parts[0]), true, 16, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            throw new InvalidTokenException('Malformed token header.');
        }

        return is_array($header) ? $header : throw new InvalidTokenException('Malformed token header.');
    }

    /**
     * @return list<string>
     */
    private function algorithms(): array
    {
        $algorithms = $this->config['algorithms'] ?? ['RS256'];

        // Symmetric and "none" algorithms are never acceptable for Keycloak tokens.
        return array_values(array_filter($algorithms, static fn ($a) => ! str_starts_with(strtoupper($a), 'HS') && strtolower($a) !== 'none'));
    }
}
