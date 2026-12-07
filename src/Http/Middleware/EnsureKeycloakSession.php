<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Events\LoggedOut;
use NicoDeBoer\Keycloak\Events\TokensRefreshed;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\SessionRevocations;
use NicoDeBoer\Keycloak\Support\TokenStore;
use NicoDeBoer\Keycloak\Support\UnverifiedJwt;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a Keycloak web session healthy. Add to your authenticated web routes
 * (after "auth"):
 *
 *  - ends the Laravel session if Keycloak revoked it (back-channel logout)
 *  - refreshes the access token shortly before it expires
 *  - ends the session when the refresh fails (SSO session expired / idle)
 */
final class EnsureKeycloakSession
{
    public function __construct(
        private readonly Auth $auth,
        private readonly OidcClient $client,
        private readonly TokenValidator $validator,
        private readonly SessionRevocations $revocations,
        private readonly KeycloakManager $keycloak,
        private readonly Dispatcher $events,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $store = new TokenStore($request->session());
        $tokens = $store->get();

        if ($tokens === null) {
            return $next($request);
        }

        $claims = UnverifiedJwt::claims($tokens->idToken ?? $tokens->accessToken) ?? [];

        if ($this->revocations->isRevoked($claims['sid'] ?? null, $claims['sub'] ?? null, $claims['auth_time'] ?? $claims['iat'] ?? null)) {
            return $this->endSession($request);
        }

        if ($tokens->accessTokenExpiresWithin((int) config('keycloak.web.refresh_before_expiry', 30))) {
            if (! $tokens->canRefresh()) {
                return $this->endSession($request);
            }

            try {
                $refreshed = $this->client->refresh((string) $tokens->refreshToken)->withFallback($tokens);
                $this->keycloak->setToken($this->validator->validateAccessToken($refreshed->accessToken));
                $store->put($refreshed);
                $this->events->dispatch(new TokensRefreshed($refreshed));
            } catch (KeycloakException $e) {
                if (config('keycloak.web.logout_on_refresh_failure', true)) {
                    return $this->endSession($request);
                }

                report($e);
            }
        }

        return $next($request);
    }

    private function endSession(Request $request): Response
    {
        $guard = $this->auth->guard(config('keycloak.web.guard'));
        $user = $guard->user();

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $this->keycloak->setToken(null);

        $this->events->dispatch(new LoggedOut($user));

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Session expired.'], 401);
        }

        return redirect()->route(config('keycloak.routes.name_prefix').'login', ['redirect' => $request->getRequestUri()]);
    }
}
