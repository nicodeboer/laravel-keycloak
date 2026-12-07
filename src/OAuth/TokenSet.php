<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\OAuth;

/**
 * Tokens returned by the Keycloak token endpoint.
 */
final readonly class TokenSet
{
    public function __construct(
        public string $accessToken,
        public ?string $refreshToken = null,
        public ?string $idToken = null,
        public ?int $expiresAt = null,
        public ?int $refreshExpiresAt = null,
        public ?string $scope = null,
        public string $tokenType = 'Bearer',
    ) {
    }

    /**
     * @param  array<string, mixed>  $response
     */
    public static function fromResponse(array $response, ?int $now = null): self
    {
        $now ??= time();
        $refreshExpiresIn = $response['refresh_expires_in'] ?? null;

        return new self(
            accessToken: (string) $response['access_token'],
            refreshToken: $response['refresh_token'] ?? null,
            idToken: $response['id_token'] ?? null,
            expiresAt: isset($response['expires_in']) ? $now + (int) $response['expires_in'] : null,
            // Keycloak uses refresh_expires_in = 0 for offline tokens (no fixed expiry).
            refreshExpiresAt: $refreshExpiresIn ? $now + (int) $refreshExpiresIn : null,
            scope: $response['scope'] ?? null,
            tokenType: (string) ($response['token_type'] ?? 'Bearer'),
        );
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            accessToken: (string) $data['access_token'],
            refreshToken: $data['refresh_token'] ?? null,
            idToken: $data['id_token'] ?? null,
            expiresAt: $data['expires_at'] ?? null,
            refreshExpiresAt: $data['refresh_expires_at'] ?? null,
            scope: $data['scope'] ?? null,
            tokenType: (string) ($data['token_type'] ?? 'Bearer'),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'access_token' => $this->accessToken,
            'refresh_token' => $this->refreshToken,
            'id_token' => $this->idToken,
            'expires_at' => $this->expiresAt,
            'refresh_expires_at' => $this->refreshExpiresAt,
            'scope' => $this->scope,
            'token_type' => $this->tokenType,
        ];
    }

    public function accessTokenExpiresWithin(int $seconds): bool
    {
        return $this->expiresAt !== null && $this->expiresAt - $seconds <= time();
    }

    public function canRefresh(): bool
    {
        return $this->refreshToken !== null
            && ($this->refreshExpiresAt === null || $this->refreshExpiresAt > time());
    }

    /**
     * Keycloak may omit the ID token on refresh; keep the previous one.
     */
    public function withFallback(self $previous): self
    {
        return new self(
            $this->accessToken,
            $this->refreshToken ?? $previous->refreshToken,
            $this->idToken ?? $previous->idToken,
            $this->expiresAt,
            $this->refreshExpiresAt ?? $previous->refreshExpiresAt,
            $this->scope ?? $previous->scope,
            $this->tokenType,
        );
    }
}
