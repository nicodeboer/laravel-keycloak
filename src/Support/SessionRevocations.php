<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Support;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Records Keycloak sessions ended via back-channel logout.
 *
 * Keycloak calls the back-channel endpoint server-to-server, without the
 * user's cookie, so the Laravel session cannot be destroyed directly. The
 * revocation is stored in the cache and the keycloak.web middleware ends the
 * Laravel session on the user's next request. Works with every session
 * driver.
 */
class SessionRevocations
{
    public function __construct(private readonly Cache $cache, private readonly int $ttl = 86400 * 30)
    {
    }

    public function revokeSession(string $sessionId): void
    {
        $this->cache->put($this->sidKey($sessionId), time(), $this->ttl);
    }

    /** Revoke every session of a subject that started before now. */
    public function revokeSubject(string $subject): void
    {
        $this->cache->put($this->subKey($subject), time(), $this->ttl);
    }

    public function isRevoked(?string $sessionId, ?string $subject, ?int $authenticatedAt = null): bool
    {
        if ($sessionId !== null && $this->cache->has($this->sidKey($sessionId))) {
            return true;
        }

        if ($subject !== null && ($revokedAt = $this->cache->get($this->subKey($subject))) !== null) {
            return $authenticatedAt === null || $authenticatedAt <= (int) $revokedAt;
        }

        return false;
    }

    private function sidKey(string $sid): string
    {
        return 'keycloak:revoked:sid:'.sha1($sid);
    }

    private function subKey(string $sub): string
    {
        return 'keycloak:revoked:sub:'.sha1($sub);
    }
}
