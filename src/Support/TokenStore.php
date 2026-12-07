<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Support;

use Illuminate\Contracts\Session\Session;
use NicoDeBoer\Keycloak\OAuth\TokenSet;

/**
 * Keeps the user's token set in the (server-side) Laravel session.
 *
 * Tokens never go to the browser in a cookie of their own; with the cookie
 * session driver they would, so use a server-side driver (database, redis,
 * file) for Keycloak web logins.
 */
class TokenStore
{
    public const KEY = 'keycloak.tokens';

    public function __construct(private readonly Session $session)
    {
    }

    public function put(TokenSet $tokens): void
    {
        $this->session->put(self::KEY, $tokens->toArray());
    }

    public function get(): ?TokenSet
    {
        $data = $this->session->get(self::KEY);

        return is_array($data) && isset($data['access_token']) ? TokenSet::fromArray($data) : null;
    }

    public function has(): bool
    {
        return $this->get() !== null;
    }

    public function forget(): void
    {
        $this->session->forget(self::KEY);
    }
}
