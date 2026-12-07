<?php

declare(strict_types=1);

namespace NicoDeBoer\Keycloak\Facades;

use Illuminate\Support\Facades\Facade;
use NicoDeBoer\Keycloak\KeycloakManager;

/**
 * @method static \NicoDeBoer\Keycloak\OAuth\OidcClient client()
 * @method static \NicoDeBoer\Keycloak\Token\TokenValidator validator()
 * @method static \NicoDeBoer\Keycloak\Admin\AdminClient admin()
 * @method static \NicoDeBoer\Keycloak\Token\KeycloakToken|null token()
 * @method static \NicoDeBoer\Keycloak\OAuth\TokenSet|null sessionTokens()
 * @method static \NicoDeBoer\Keycloak\Tenancy\Organization|null organization()
 * @method static string serviceToken(list<string> $scopes = [])
 * @method static \NicoDeBoer\Keycloak\OAuth\TokenSet exchangeFor(string $audience, list<string> $scopes = [])
 * @method static \Illuminate\Http\Client\PendingRequest asService(list<string> $scopes = [])
 * @method static \Illuminate\Http\Client\PendingRequest onBehalfOf(string $audience, list<string> $scopes = [])
 *
 * @see KeycloakManager
 */
final class Keycloak extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return KeycloakManager::class;
    }
}
