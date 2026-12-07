<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Controllers;

use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Events\LoggedIn;
use NicoDeBoer\Keycloak\Exceptions\KeycloakException;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\TokenStore;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use NicoDeBoer\Keycloak\Users\UserProvisioner;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Completes the login: verifies state, exchanges the code (with the PKCE
 * verifier), validates the ID token (nonce) and access token, provisions the
 * user and logs them into the session guard.
 */
final class CallbackController
{
    public function __invoke(
        Request $request,
        OidcClient $client,
        TokenValidator $validator,
        UserProvisioner $users,
        Auth $auth,
        KeycloakManager $keycloak,
        Dispatcher $events,
    ): RedirectResponse {
        $pending = $request->session()->pull(LoginController::SESSION_KEY);

        if (! is_array($pending) || ! is_string($request->query('state'))
            || ! hash_equals($pending['state'], $request->query('state'))) {
            throw new HttpException(400, 'Invalid or expired login state. Please try again.');
        }

        if ($request->filled('error')) {
            // e.g. login_required after prompt=none, or access_denied.
            return redirect($pending['intended'])->with('keycloak_error', (string) $request->query('error'));
        }

        if (! is_string($request->query('code'))) {
            throw new HttpException(400, 'Missing authorization code.');
        }

        try {
            $tokens = $client->exchangeCode(
                $request->query('code'),
                route(config('keycloak.routes.name_prefix').'callback'),
                $pending['verifier'],
            );

            if ($tokens->idToken === null) {
                throw new KeycloakException('Keycloak returned no ID token; is the "openid" scope requested?');
            }

            $validator->validateIdToken($tokens->idToken, $pending['nonce']);
            $accessToken = $validator->validateAccessToken($tokens->accessToken);
        } catch (KeycloakException $e) {
            report($e);

            throw new HttpException(401, 'Login with Keycloak failed.', $e);
        }

        $user = $users->resolve($accessToken, sync: true)
            ?? throw new HttpException(403, 'No account is available for this user.');

        $request->session()->regenerate();
        (new TokenStore($request->session()))->put($tokens);
        $keycloak->setToken($accessToken);

        $auth->guard(config('keycloak.web.guard'))->login($user);

        $events->dispatch(new LoggedIn($user, $accessToken));

        return redirect($pending['intended']);
    }
}
