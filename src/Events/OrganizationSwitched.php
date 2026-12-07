<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Events;

use Illuminate\Foundation\Events\Dispatchable;
use NicoDeBoer\Keycloak\Tenancy\Organization;

final class OrganizationSwitched
{
    use Dispatchable;

    public function __construct(public Organization $organization)
    {
    }
}
