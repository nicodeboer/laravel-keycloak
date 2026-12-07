<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Controllers;

use Illuminate\Contracts\Auth\Factory as Auth;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Events\LoggedOut;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\Support\TokenStore;

/**
 * Ends the local session and redirects to Keycloak for RP-initiated logout,
 * which ends the SSO session (and notifies other clients via back-channel).
 */
final class LogoutController
{
    public function __invoke(Request $request, OidcClient $client, Auth $auth, Dispatcher $events): RedirectResponse
    {
        $guard = $auth->guard(config('keycloak.web.guard'));
        $user = $guard->user();
        $idToken = (new TokenStore($request->session()))->get()?->idToken;

        $guard->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $events->dispatch(new LoggedOut($user));

        $after = url(config('keycloak.web.redirect_after_logout'));

        if ($idToken === null) {
            return redirect($after);
        }

        return redirect()->away($client->logoutUrl($idToken, $after));
    }
}
