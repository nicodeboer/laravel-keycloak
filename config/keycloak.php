<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Keycloak server & realm
    |--------------------------------------------------------------------------
    |
    | base_url is the public URL of Keycloak (without /realms/...). The realm
    | is the realm your application lives in. All OIDC endpoints are derived
    | from these two values. internal_base_url can be set when Laravel reaches
    | Keycloak through a different (e.g. Docker-internal) hostname; the token
    | issuer is always validated against the public base_url.
    |
    */

    'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8080'),

    'internal_base_url' => env('KEYCLOAK_INTERNAL_BASE_URL'),

    'realm' => env('KEYCLOAK_REALM', 'master'),

    /*
    |--------------------------------------------------------------------------
    | Client credentials
    |--------------------------------------------------------------------------
    |
    | The confidential OIDC client used for web login, refresh, token exchange
    | and client-credentials calls.
    |
    */

    'client_id' => env('KEYCLOAK_CLIENT_ID'),

    'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Token validation
    |--------------------------------------------------------------------------
    |
    | audience: accepted values for the "aud" claim of access tokens. Leave
    | empty to accept tokens whose aud OR azp equals client_id.
    | leeway: clock skew tolerance in seconds.
    | algorithms: accepted signing algorithms (never include "none" or HS*).
    |
    */

    'token' => [
        'audience' => array_filter(explode(',', (string) env('KEYCLOAK_AUDIENCE', ''))),
        'leeway' => (int) env('KEYCLOAK_LEEWAY', 30),
        'algorithms' => ['RS256', 'RS384', 'RS512', 'PS256', 'PS384', 'PS512', 'ES256', 'ES384', 'ES512'],
    ],

    /*
    |--------------------------------------------------------------------------
    | JWKS cache
    |--------------------------------------------------------------------------
    |
    | Realm signing keys are cached so API requests are verified offline.
    | When a token arrives with an unknown "kid" (key rotation) the keys are
    | refetched, at most once per refresh_cooldown seconds.
    |
    */

    'jwks' => [
        'cache_store' => env('KEYCLOAK_CACHE_STORE'),
        'cache_ttl' => (int) env('KEYCLOAK_JWKS_TTL', 3600),
        'refresh_cooldown' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | HTTP client
    |--------------------------------------------------------------------------
    */

    'http' => [
        'timeout' => 10,
        'verify' => env('KEYCLOAK_HTTP_VERIFY', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Web login (Authorization Code + PKCE)
    |--------------------------------------------------------------------------
    |
    | guard: the Laravel session guard the user is logged into after the
    | callback (normally "web").
    | scopes: requested scopes. Add "organization" for multi-tenancy.
    | idp_hint: default identity provider alias (kc_idp_hint), e.g. "entra".
    |
    */

    'web' => [
        'guard' => 'web',
        'scopes' => ['openid', 'profile', 'email'],
        'redirect_after_login' => '/',
        'redirect_after_logout' => '/',
        'idp_hint' => env('KEYCLOAK_IDP_HINT'),
        'refresh_before_expiry' => 30,
        'logout_on_refresh_failure' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    */

    'routes' => [
        'enabled' => true,
        'prefix' => 'auth/keycloak',
        'middleware' => ['web'],
        'name_prefix' => 'keycloak.',
    ],

    /*
    |--------------------------------------------------------------------------
    | User provisioning
    |--------------------------------------------------------------------------
    |
    | mode:
    |   "eloquent"  – find or create a local user (JIT provisioning) keyed on
    |                 the Keycloak subject; attributes are synced on login.
    |   "stateless" – no database; the user is a KeycloakUser built from the
    |                 token (ideal for pure APIs / microservices).
    |
    | sync_on_api_request: also create/update users on API requests (off by
    | default – API calls normally only look up).
    |
    */

    'users' => [
        'mode' => env('KEYCLOAK_USER_MODE', 'eloquent'),
        'model' => env('KEYCLOAK_USER_MODEL', 'App\\Models\\User'),
        'identifier_column' => 'keycloak_id',
        'create_missing' => true,
        'sync_on_api_request' => false,
        'match_existing_by_email' => false,
        'attributes' => [
            // local column => token claim
            'name' => 'name',
            'email' => 'email',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Authorization
    |--------------------------------------------------------------------------
    |
    | register_gate: registers a Gate::before hook so you can write
    |   @can('role:admin'), @can('role:billing:invoices.manage') (client
    |   role), @can('scope:orders.read') and @can('org:acme').
    | default_client: client whose roles are checked when no client is given
    |   in a "client-role" check (defaults to client_id).
    |
    */

    'authorization' => [
        'register_gate' => true,
        'default_client' => env('KEYCLOAK_ROLE_CLIENT'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Multi-tenancy (Keycloak Organizations, Keycloak 26+)
    |--------------------------------------------------------------------------
    |
    | claim: token claim containing the user's organizations.
    | sources: where the active organization is read from, in order.
    |   "session" – chosen via the organization switcher route
    |   "header"  – request header (header option below), for APIs
    |   "route"   – route parameter (route_parameter option below)
    |   "subdomain" – first label of the host, e.g. acme.app.test
    |   "single"  – if the user belongs to exactly one organization
    |
    */

    'tenancy' => [
        'enabled' => env('KEYCLOAK_TENANCY', false),
        'claim' => 'organization',
        'sources' => ['route', 'header', 'session', 'subdomain', 'single'],
        'header' => 'X-Organization',
        'route_parameter' => 'organization',
        'session_key' => 'keycloak.organization',
    ],

    /*
    |--------------------------------------------------------------------------
    | Admin API
    |--------------------------------------------------------------------------
    |
    | Uses a service-account client (client credentials). Give that service
    | account the realm-management roles it needs (e.g. manage-users,
    | view-users, manage-realm for organizations). Defaults to the main
    | client when not set.
    |
    */

    'admin' => [
        'client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID'),
        'client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Service-to-service tokens
    |--------------------------------------------------------------------------
    |
    | Tokens obtained via client credentials are cached until shortly before
    | they expire.
    |
    */

    'service_tokens' => [
        'cache_margin' => 30,
    ],

];
