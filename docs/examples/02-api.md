# Example 2 – Protecting an API

A Laravel API that accepts Keycloak access tokens from SPAs, mobile apps or other
services.

## Guard

```php
// config/auth.php
'guards' => [
    'api' => ['driver' => 'keycloak'],
],
```

For a pure API without a users table:

```dotenv
KEYCLOAK_USER_MODE=stateless
```

`auth()->user()` is then a `KeycloakUser`: `->id` is the `sub`, and `->email`,
`->name`, `->hasRole()`, `->hasScope()` read from the token.

## Routes

```php
// routes/api.php
Route::middleware('auth:api')->group(function () {
    Route::get('/me', fn (Request $r) => [
        'id' => $r->user()->id,
        'roles' => Keycloak::token()->realmRoles(),
    ]);

    Route::get('/orders', [OrderController::class, 'index'])
        ->middleware('keycloak.scope:orders.read');

    Route::post('/orders', [OrderController::class, 'store'])
        ->middleware('keycloak.scope:orders.write');

    Route::delete('/orders/{order}', [OrderController::class, 'destroy'])
        ->middleware('keycloak.role:admin,orders-api:order-admin');
});
```

## Policies with Keycloak roles

```php
class OrderPolicy
{
    public function update(User $user, Order $order): bool
    {
        return $order->user_id === $user->id || $user->hasRole('orders-api:order-admin');
    }
}
```

## Accepting tokens from other clients

Tokens issued to the SPA client (`azp=frontend`) are rejected unless this API is in
their audience. In Keycloak add an *Audience* mapper to the `frontend` client
(Included Client Audience: `orders-api`) and configure:

```dotenv
KEYCLOAK_CLIENT_ID=orders-api
KEYCLOAK_AUDIENCE=orders-api
```

## Calling it

```bash
TOKEN=$(curl -s -d grant_type=client_credentials -d client_id=cli -d client_secret=… \
  https://auth.example.com/realms/my-realm/protocol/openid-connect/token | jq -r .access_token)

curl -H "Authorization: Bearer $TOKEN" https://api.example.com/api/orders
```

## Error responses

Invalid, expired or foreign tokens give `401` (via Laravel's `AuthenticationException`);
missing roles or scopes give `403`. Make sure API clients send
`Accept: application/json` so Laravel returns JSON instead of redirecting to `login`.
