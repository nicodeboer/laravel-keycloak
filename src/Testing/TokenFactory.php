<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Testing;

use Firebase\JWT\JWT;
use Illuminate\Support\Str;
use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * Generates RSA-signed tokens that look exactly like Keycloak's, plus the
 * matching JWKS – for tests without a running Keycloak.
 */
final class TokenFactory
{
    private static ?OpenSSLAsymmetricKey $sharedKey = null;

    private OpenSSLAsymmetricKey $privateKey;

    public function __construct(
        private readonly string $issuer,
        private readonly string $clientId,
        private readonly string $kid = 'test-key',
        ?OpenSSLAsymmetricKey $privateKey = null,
    ) {
        $this->privateKey = $privateKey ?? (self::$sharedKey ??= self::generateKey());
    }

    /**
     * Access token ("Bearer") with sensible Keycloak defaults.
     *
     * @param  array<string, mixed>  $claims
     */
    public function accessToken(array $claims = []): string
    {
        return $this->sign([
            'typ' => 'Bearer',
            'azp' => $this->clientId,
            'aud' => 'account',
            'scope' => 'openid profile email',
            'realm_access' => ['roles' => []],
            ...$claims,
        ]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function idToken(array $claims = []): string
    {
        return $this->sign(['typ' => 'ID', 'aud' => $this->clientId, 'azp' => $this->clientId, ...$claims]);
    }

    /**
     * @param  array<string, mixed>  $claims
     */
    public function logoutToken(array $claims = []): string
    {
        return $this->sign([
            'typ' => 'Logout',
            'aud' => $this->clientId,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => new \stdClass],
            'exp' => null,
            ...$claims,
        ]);
    }

    /**
     * Sign arbitrary claims; standard claims are filled in unless provided.
     * Pass a claim with value null to omit it.
     *
     * @param  array<string, mixed>  $claims
     */
    public function sign(array $claims, ?string $kid = null, string $alg = 'RS256'): string
    {
        $now = time();

        $payload = array_filter([
            'exp' => $now + 300,
            'iat' => $now,
            'auth_time' => $now,
            'jti' => (string) Str::uuid(),
            'iss' => $this->issuer,
            'sub' => 'f3b7c1d2-0000-4000-8000-000000000001',
            'sid' => 'session-'.Str::random(8),
            'email' => 'jane@example.com',
            'email_verified' => true,
            'name' => 'Jane Doe',
            'preferred_username' => 'jane',
            ...$claims,
        ], static fn ($v) => $v !== null);

        return JWT::encode($payload, $this->privateKey, $alg, $kid ?? $this->kid);
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public function jwks(): array
    {
        $details = openssl_pkey_get_details($this->privateKey) ?: throw new RuntimeException('Invalid key.');

        return ['keys' => [[
            'kid' => $this->kid,
            'kty' => 'RSA',
            'alg' => 'RS256',
            'use' => 'sig',
            'n' => rtrim(strtr(base64_encode($details['rsa']['n']), '+/', '-_'), '='),
            'e' => rtrim(strtr(base64_encode($details['rsa']['e']), '+/', '-_'), '='),
        ]]];
    }

    private static function generateKey(): OpenSSLAsymmetricKey
    {
        return openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA])
            ?: throw new RuntimeException('Unable to generate RSA key: '.openssl_error_string());
    }
}
