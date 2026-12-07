<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\KeycloakManager;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Requires at least ONE of the given roles.
 *
 *   ->middleware('keycloak.role:admin,editor')        realm roles
 *   ->middleware('keycloak.role:billing:invoice-admin') client role (client:role)
 */
final class RequireRole
{
    public function __construct(private readonly KeycloakManager $keycloak)
    {
    }

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $request->user(); // triggers guard authentication, which sets the token
        $token = $this->keycloak->token() ?? throw new HttpException(401, 'Unauthenticated.');

        foreach ($roles as $role) {
            $granted = str_contains($role, ':')
                ? $token->hasClientRole(...explode(':', $role, 2))
                : $token->hasRole($role);

            if ($granted) {
                return $next($request);
            }
        }

        throw new HttpException(403, 'Missing required role.');
    }
}
