<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Exceptions\OrganizationAccessDenied;
use NicoDeBoer\Keycloak\Tenancy\TenantManager;
use Symfony\Component\HttpFoundation\Response;

/**
 * Requires an active organization the user is a member of.
 *
 *   ->middleware('keycloak.organization')           any membership, resolved from configured sources
 *   ->middleware('keycloak.organization:acme')      a specific organization
 */
final class RequireOrganization
{
    public function __construct(private readonly TenantManager $tenants)
    {
    }

    public function handle(Request $request, Closure $next, ?string $alias = null): Response
    {
        $request->user();
        $this->tenants->setRequest($request);

        if ($alias !== null) {
            if ($this->tenants->switchTo($alias, remember: false) === null) {
                throw new OrganizationAccessDenied($alias);
            }

            return $next($request);
        }

        if ($this->tenants->current() === null) {
            throw new OrganizationAccessDenied($this->tenants->requested());
        }

        return $next($request);
    }
}
