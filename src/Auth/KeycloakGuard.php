<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Auth;

use Illuminate\Auth\GuardHelpers;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Http\Request;
use NicoDeBoer\Keycloak\Exceptions\InvalidTokenException;
use NicoDeBoer\Keycloak\KeycloakManager;
use NicoDeBoer\Keycloak\Token\KeycloakToken;
use NicoDeBoer\Keycloak\Token\TokenValidator;
use NicoDeBoer\Keycloak\Users\UserProvisioner;
use Psr\Log\LoggerInterface;

/**
 * Stateless guard for APIs: authenticates the request from the
 * "Authorization: Bearer <jwt>" header. Verification is offline against the
 * cached realm keys, so a request costs no call to Keycloak.
 */
class KeycloakGuard implements Guard
{
    use GuardHelpers;

    private ?KeycloakToken $token = null;

    private bool $attempted = false;

    public function __construct(
        private Request $request,
        private readonly TokenValidator $validator,
        private readonly UserProvisioner $users,
        private readonly KeycloakManager $keycloak,
        private readonly bool $syncUsers = false,
        private readonly ?LoggerInterface $logger = null,
    ) {
    }

    public function user(): ?Authenticatable
    {
        if ($this->user !== null || $this->attempted) {
            return $this->user;
        }

        $this->attempted = true;

        $jwt = $this->request->bearerToken();

        if ($jwt === null || $jwt === '') {
            return null;
        }

        $token = $this->authenticate($jwt);

        if ($token === null) {
            return null;
        }

        $this->token = $token;
        $this->keycloak->setToken($token);

        return $this->user = $this->users->resolve($token, $this->syncUsers);
    }

    /**
     * @param  array{token?: string}  $credentials
     */
    public function validate(array $credentials = []): bool
    {
        return isset($credentials['token']) && $this->authenticate($credentials['token']) !== null;
    }

    public function token(): ?KeycloakToken
    {
        $this->user();

        return $this->token;
    }

    public function setRequest(Request $request): static
    {
        $this->request = $request;
        $this->user = null;
        $this->token = null;
        $this->attempted = false;

        return $this;
    }

    private function authenticate(string $jwt): ?KeycloakToken
    {
        try {
            return $this->validator->validateAccessToken($jwt);
        } catch (InvalidTokenException $e) {
            $this->logger?->debug('Keycloak bearer token rejected', ['reason' => $e->getMessage()]);

            return null;
        }
    }
}
