<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class OrganizationAccessDenied extends HttpException
{
    public function __construct(?string $organization = null)
    {
        parent::__construct(403, $organization === null
            ? 'No active organization.'
            : "You are not a member of organization [{$organization}].");
    }
}
