<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Support;

/**
 * Derives every Keycloak endpoint for a realm from the base URL.
 *
 * Public URLs (issuer, authorization, logout) always use the public base URL,
 * because the browser follows them and the issuer claim contains them.
 * Back-channel URLs (token, JWKS, admin) use the internal base URL if set.
 */
final readonly class Realm
{
    private string $publicBase;

    private string $internalBase;

    public function __construct(
        string $baseUrl,
        public string $name,
        ?string $internalBaseUrl = null,
    ) {
        $this->publicBase = rtrim($baseUrl, '/');
        $this->internalBase = rtrim($internalBaseUrl ?: $baseUrl, '/');
    }

    public static function fromConfig(array $config): self
    {
        return new self(
            (string) ($config['base_url'] ?? ''),
            (string) ($config['realm'] ?? ''),
            $config['internal_base_url'] ?? null,
        );
    }

    public function issuer(): string
    {
        return $this->publicBase.'/realms/'.rawurlencode($this->name);
    }

    public function authorizationEndpoint(): string
    {
        return $this->issuer().'/protocol/openid-connect/auth';
    }

    public function endSessionEndpoint(): string
    {
        return $this->issuer().'/protocol/openid-connect/logout';
    }

    public function tokenEndpoint(): string
    {
        return $this->internal().'/protocol/openid-connect/token';
    }

    /** Logout endpoint for server-to-server calls (with a refresh token). */
    public function backchannelEndSessionEndpoint(): string
    {
        return $this->internal().'/protocol/openid-connect/logout';
    }

    public function revocationEndpoint(): string
    {
        return $this->internal().'/protocol/openid-connect/revoke';
    }

    public function userinfoEndpoint(): string
    {
        return $this->internal().'/protocol/openid-connect/userinfo';
    }

    public function jwksUri(): string
    {
        return $this->internal().'/protocol/openid-connect/certs';
    }

    public function discoveryEndpoint(): string
    {
        return $this->internal().'/.well-known/openid-configuration';
    }

    public function adminBase(): string
    {
        return $this->internalBase.'/admin/realms/'.rawurlencode($this->name);
    }

    private function internal(): string
    {
        return $this->internalBase.'/realms/'.rawurlencode($this->name);
    }
}
