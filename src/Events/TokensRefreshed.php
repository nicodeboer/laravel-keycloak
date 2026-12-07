<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Events;

use Illuminate\Foundation\Events\Dispatchable;
use NicoDeBoer\Keycloak\OAuth\TokenSet;

final class TokensRefreshed
{
    use Dispatchable;

    public function __construct(public TokenSet $tokens)
    {
    }
}
