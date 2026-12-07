<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\OAuth;

/**
 * PKCE (RFC 7636) verifier/challenge pair using the S256 method.
 */
final readonly class Pkce
{
    public function __construct(public string $verifier, public string $challenge)
    {
    }

    public static function generate(): self
    {
        $verifier = self::base64url(random_bytes(64));

        return new self($verifier, self::challengeFor($verifier));
    }

    public static function challengeFor(string $verifier): string
    {
        return self::base64url(hash('sha256', $verifier, true));
    }

    private static function base64url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
