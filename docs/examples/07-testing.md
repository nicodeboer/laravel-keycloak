# Example 7 – Testing your application

The `InteractsWithKeycloak` trait creates real RS256-signed tokens and fakes the realm's
JWKS endpoint, so the full validation path runs in tests without Keycloak.

```php
use NicoDeBoer\Keycloak\Testing\InteractsWithKeycloak;

abstract class TestCase extends BaseTestCase
{
    use InteractsWithKeycloak;
}
```

## API tests

```php
public function test_admin_can_delete_orders(): void
{
    $order = Order::factory()->create();

    $this->actingAsKeycloak([
        'sub' => 'kc-user-1',
        'realm_access' => ['roles' => ['admin']],
        'scope' => 'openid orders.write',
    ])->deleteJson("/api/orders/{$order->id}")->assertNoContent();
}

public function test_expired_token_is_rejected(): void
{
    $this->actingAsKeycloak(['exp' => time() - 3600])
        ->getJson('/api/orders')
        ->assertUnauthorized();
}

public function test_tenant_isolation(): void
{
    $this->actingAsKeycloak(['organization' => ['acme']])
        ->withHeader('X-Organization', 'globex')
        ->getJson('/api/projects')
        ->assertForbidden();
}
```

With `users.mode = eloquent`, create the local user first (API requests only look up
by default):

```php
$user = User::factory()->create(['keycloak_id' => 'kc-user-1']);
$this->actingAsKeycloak(['sub' => 'kc-user-1'])->getJson('/api/me')->assertOk();
```

## Web tests

```php
public function test_dashboard(): void
{
    $user = User::factory()->create(['keycloak_id' => 'kc-user-1']);

    $this->actingAsKeycloakUser($user, ['realm_access' => ['roles' => ['admin']]])
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('User management');
}
```

`actingAsKeycloakUser()` logs the user into the web guard and puts a token set in the
session, so `keycloak.web`, `@can('role:…')` and `Keycloak::token()` behave as in
production.

## Building tokens yourself

```php
$tokens = $this->fakeKeycloak();

$tokens->accessToken(['scope' => 'openid orders.read']);
$tokens->idToken(['nonce' => 'n']);
$tokens->logoutToken(['sid' => 'session-1']);
$tokens->sign(['typ' => 'Bearer', 'azp' => 'other-client']);  // anything
```

Default claims match a Keycloak access token for `client_id`; pass `null` for a claim to
leave it out.

## Faking outgoing Keycloak calls

```php
Http::fake([
    '*/protocol/openid-connect/token' => Http::response(['access_token' => 'svc', 'expires_in' => 300]),
    '*/admin/realms/*/users' => Http::response('', 201, ['Location' => '.../users/new-id']),
]);
```

Call `fakeKeycloak()` before your own `Http::fake()` so the JWKS fake stays registered.
