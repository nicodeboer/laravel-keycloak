# Example 5 – Service-to-service calls and token exchange

## As the application (client credentials)

For jobs, webhooks and integrations without a user:

```php
use NicoDeBoer\Keycloak\Facades\Keycloak;

$response = Keycloak::asService(['invoices.write'])
    ->post('https://invoices.internal/api/invoices', ['order_id' => $order->id]);
```

The token is cached until shortly before it expires, so queues that send thousands of
requests reuse it. Enable *Service accounts roles* on the client in Keycloak and give the
service account the roles the target API requires.

Raw token, e.g. for a gRPC or SDK client:

```php
$token = Keycloak::serviceToken();
```

## On behalf of the user (token exchange, Keycloak 26.2+)

The Orders API receives a user token and must call the Invoices API **as that user**
(so the Invoices API can apply the user's permissions and log who did it).

```php
Route::middleware('auth:api')->get('/orders/{order}/invoice', function (Order $order) {
    return Keycloak::onBehalfOf('invoices-api', ['invoices.read'])
        ->get("https://invoices.internal/api/invoices/{$order->invoice_id}")
        ->throw()
        ->json();
});
```

### Keycloak setup

1. Client `orders-api` (confidential): enable **Standard Token Exchange**.
2. The incoming user token must have `orders-api` in its audience (audience mapper on
   the frontend client).
3. Client `invoices-api` must be an allowed target: add an audience mapper so tokens
   requested by `orders-api` may contain `invoices-api` (e.g. a client scope
   `invoices-audience` with an Audience mapper, assigned to `orders-api` as optional,
   and request it via the scopes parameter).

### Lower level

```php
$tokens = Keycloak::client()->exchangeToken(
    subjectToken: Keycloak::token()->raw,
    audience: 'invoices-api',
    scopes: ['invoices.read'],
);

$tokens->accessToken;
$tokens->expiresAt;
```

Cache exchanged tokens yourself if the same user calls the downstream API many times
per minute (key on the user's `sid` + audience, TTL ≤ `expiresAt`).
