<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\KeycloakManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Requires ALL of the given OAuth scopes.
 *
 *   ->middleware('keycloak.scope:orders.read,orders.write')
 */
final class RequireScope
{
    public function __construct(private readonly KeycloakManager $keycloak)
    {
    }

    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $request->user();
        $token = $this->keycloak->token() ?? throw new HttpException(401, 'Unauthenticated.');

        foreach ($scopes as $scope) {
            if (! $token->hasScope($scope)) {
                throw new HttpException(403, "Missing required scope [{$scope}].");
            }
        }

        return $next($request);
    }
}
