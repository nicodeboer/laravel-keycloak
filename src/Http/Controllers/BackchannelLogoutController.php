<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Http\Controllers;

use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use NicoDeBoer\Keycloak\Events\BackchannelLogoutReceived;
use NicoDeBoer\Keycloak\Exceptions\InvalidTokenException;
use NicoDeBoer\Keycloak\Support\SessionRevocations;
use NicoDeBoer\Keycloak\Token\TokenValidator;

/**
 * OIDC Back-Channel Logout endpoint, called server-to-server by Keycloak
 * when a session ends elsewhere (other app, admin console, expiry).
 *
 * Configure in Keycloak: Client → Settings → Logout settings →
 * "Backchannel logout URL" = https://app.test/auth/keycloak/backchannel-logout
 * and enable "Backchannel logout session required".
 */
final class BackchannelLogoutController
{
    public function __invoke(Request $request, TokenValidator $validator, SessionRevocations $revocations, Dispatcher $events): Response
    {
        $jwt = $request->input('logout_token');

        if (! is_string($jwt)) {
            return $this->response(400);
        }

        try {
            $token = $validator->validateLogoutToken($jwt);
        } catch (InvalidTokenException) {
            return $this->response(400);
        }

        if ($token->sessionId() !== null) {
            $revocations->revokeSession($token->sessionId());
        } else {
            $revocations->revokeSubject($token->subject());
        }

        $events->dispatch(new BackchannelLogoutReceived($token->sessionId(), $token->subject() ?: null));

        return $this->response(200);
    }

    private function response(int $status): Response
    {
        return new Response('', $status, ['Cache-Control' => 'no-store']);
    }
}
