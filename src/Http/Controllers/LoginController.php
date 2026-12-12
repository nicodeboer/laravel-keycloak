<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use NicoDeBoer\Keycloak\OAuth\OidcClient;
use NicoDeBoer\Keycloak\OAuth\Pkce;

/**
 * Starts the Authorization Code + PKCE flow.
 *
 * Query parameters (all optional):
 *  - redirect      relative URL to return to after login
 *  - idp           identity provider alias (kc_idp_hint), e.g. "entra"
 *  - organization  organization alias to log in to (Keycloak 26+)
 *  - prompt        "login" to force re-authentication, "none" for silent SSO
 *  - login_hint    pre-fill the username
 */
final class LoginController
{
    public const SESSION_KEY = 'keycloak.auth';

    public function __invoke(Request $request, OidcClient $client): RedirectResponse
    {
        $config = config('keycloak.web');
        $pkce = Pkce::generate();
        $state = Str::random(40);
        $nonce = Str::random(40);

        $request->session()->put(self::SESSION_KEY, [
            'state' => $state,
            'nonce' => $nonce,
            'verifier' => $pkce->verifier,
            'intended' => self::safeRedirect($request->query('redirect'))
                ?? $request->session()->get('url.intended')
                ?? $config['redirect_after_login'],
        ]);

        $scopes = $config['scopes'];
        $organization = $request->query('organization');

        if (is_string($organization) && preg_match('/^[A-Za-z0-9._-]+$/', $organization)) {
            $scopes = array_values(array_filter($scopes, fn ($s) => ! str_starts_with($s, 'organization')));
            $scopes[] = 'organization:'.$organization;
        }

        return redirect()->away($client->authorizationUrl(
            redirectUri: route(config('keycloak.routes.name_prefix').'callback'),
            state: $state,
            nonce: $nonce,
            codeChallenge: $pkce->challenge,
            scopes: $scopes,
            extra: [
                'kc_idp_hint' => is_string($request->query('idp')) ? $request->query('idp') : $config['idp_hint'],
                'prompt' => in_array($request->query('prompt'), ['login', 'none', 'consent'], true) ? $request->query('prompt') : null,
                'login_hint' => is_string($request->query('login_hint')) ? $request->query('login_hint') : null,
                'ui_locales' => app()->getLocale(),
            ],
        ));
    }

    /**
     * Only same-site relative paths are accepted, preventing open redirects.
     *
     * Verified by tests/Security/OpenRedirectTest.php.
     *
     * @psalm-taint-escape redirect
     */
    public static function safeRedirect(mixed $url): ?string
    {
        if (! is_string($url) || $url === '' || ! str_starts_with($url, '/') || str_starts_with($url, '//') || str_contains($url, '\\')) {
            return null;
        }

        return $url;
    }
}
