<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Support;

use Firebase\JWT\JWT;
use Throwable;

/**
 * Reads JWT claims WITHOUT verifying the signature.
 *
 * Only for tokens that came from a trusted channel and were verified when
 * they were received (e.g. tokens stored server-side in the session right
 * after the code exchange). Never use on input from a request.
 *
 * @internal
 */
final class UnverifiedJwt
{
    /**
     * @return array<string, mixed>|null
     */
    public static function claims(string $jwt): ?array
    {
        $parts = explode('.', $jwt);

        if (count($parts) !== 3) {
            return null;
        }

        try {
            $claims = json_decode(JWT::urlsafeB64Decode($parts[1]), true, 512, JSON_THROW_ON_ERROR);
        } catch (Throwable) {
            return null;
        }

        return is_array($claims) ? $claims : null;
    }
}
