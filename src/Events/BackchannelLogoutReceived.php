<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Events;

use Illuminate\Foundation\Events\Dispatchable;

final class BackchannelLogoutReceived
{
    use Dispatchable;

    public function __construct(public ?string $sessionId, public ?string $subject)
    {
    }
}
