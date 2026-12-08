# Installation & Keycloak setup

## 1. Install the package

```bash
composer require nicodeboer/laravel-keycloak
php artisan keycloak:install   # publishes config/keycloak.php and the users migration
php artisan migrate
```

The migration adds a unique, nullable `keycloak_id` column to `users` and makes
`password` nullable (passwords live in Keycloak).

## 2. Local Keycloak (optional)

```yaml
# docker-compose.yml
services:
  keycloak:
    image: quay.io/keycloak/keycloak:26.4
    command: start-dev
    environment:
      KC_BOOTSTRAP_ADMIN_USERNAME: admin
      KC_BOOTSTRAP_ADMIN_PASSWORD: admin
    ports:
      - "8080:8080"
```

Admin console: <http://localhost:8080/admin> (admin / admin).

## 3. Configure Keycloak

### 3.1 Realm

Create a realm, e.g. `my-realm`. Do not use `master` for applications.

### 3.2 Client for the Laravel app

*Clients → Create client*

| Setting | Value |
|---|---|
| Client type | OpenID Connect |
| Client ID | `my-app` |
| Client authentication | **On** (confidential client) |
| Authentication flow | **Standard flow** on; Direct access grants **off** |
| Service accounts roles | On if you use `Keycloak::asService()` or the Admin API with this client |
| Valid redirect URIs | `https://app.example.com/auth/keycloak/callback` |
| Valid post logout redirect URIs | `https://app.example.com/*` |
| Web origins | `+` |

*Advanced → Advanced settings*: **Proof Key for Code Exchange Code Challenge Method** =
`S256` (enforces PKCE server-side).

*Logout settings*:

| Setting | Value |
|---|---|
| Front channel logout | Off |
| Backchannel logout URL | `https://app.example.com/auth/keycloak/backchannel-logout` |
| Backchannel logout session required | **On** |

Copy the secret from *Credentials* to `KEYCLOAK_CLIENT_SECRET`.

`php artisan keycloak:check` prints the exact URLs for your environment.

### 3.3 Audience (APIs called by other clients)

When a SPA or another service (client `frontend`) calls this API, its tokens have
`azp=frontend`. Either:

- add an **Audience** mapper to the `frontend` client (or a shared client scope) with
  *Included Client Audience* = `my-app`, **or**
- set `KEYCLOAK_AUDIENCE=orders-api` and add a mapper with that custom audience.

Tokens without this client in `aud` and not issued to this client (`azp`) are rejected.

### 3.4 Roles and scopes

- **Realm roles** (`admin`, `support`) end up in `realm_access.roles`.
- **Client roles** of client `billing` end up in `resource_access.billing.roles`.
- **Client scopes** (`orders.read`) end up in the `scope` claim when the client
  requests them (default or optional client scopes).

### 3.5 Organizations (multi-tenancy, Keycloak 26+)

1. *Realm settings → General → Organizations*: **On**.
2. *Organizations → Create organization*: name `Acme`, alias `acme`, domain `acme.com`.
3. Add members (or invite them, see the Admin API example).
4. The built-in `organization` client scope is assigned to clients as optional; request
   it via `keycloak.web.scopes` (see [multi-tenant example](examples/04-multi-tenant.md)).
5. To add organization ids or attributes to the token, edit the *Organization
   Membership* mapper of the `organization` scope (*Add organization id*,
   *Add organization attributes*).

### 3.6 Service account for the Admin API

Use a separate client (recommended) or the app client:

1. Client `my-app-admin`, *Client authentication* on, only *Service accounts roles*.
2. *Service account roles → Assign role → Filter by clients → realm-management*:
   `view-users`, `manage-users`, and for organizations `manage-realm` (or
   `manage-organizations` where available). Grant the minimum you need.
3. `.env`: `KEYCLOAK_ADMIN_CLIENT_ID` / `KEYCLOAK_ADMIN_CLIENT_SECRET`.
4. **Keycloak 26.8.2 and later:** the Admin REST API only accepts tokens issued for it. Add
   the built-in client scope `kc-admin-api` to this client as a *Default* client scope
   (*Client scopes* tab → *Add client scope*), otherwise every Admin API call returns 401.

### 3.7 Token exchange (optional, Keycloak 26.2+)

On the client that performs the exchange: *Capability config* → enable
**Standard Token Exchange**. The target client must be an allowed audience of the
subject token (audience mapper), see the
[service-to-service example](examples/05-service-to-service.md).

## 4. Configure Laravel

### 4.1 Environment

```dotenv
KEYCLOAK_BASE_URL=https://auth.example.com
KEYCLOAK_REALM=my-realm
KEYCLOAK_CLIENT_ID=my-app
KEYCLOAK_CLIENT_SECRET=change-me

# When Laravel reaches Keycloak via another hostname (Docker network):
# KEYCLOAK_INTERNAL_BASE_URL=http://keycloak:8080
```

`KEYCLOAK_BASE_URL` must be the **public** URL, because it is part of the token issuer.
If `keycloak:check` reports an issuer mismatch, set `KC_HOSTNAME` in Keycloak to the
public URL and use `KEYCLOAK_INTERNAL_BASE_URL` for the internal hostname.

### 4.2 Guards

```php
// config/auth.php
'guards' => [
    'web' => [
        'driver' => 'session',
        'provider' => 'users',
    ],
    'api' => [
        'driver' => 'keycloak',
        // optional: create/update users on API requests
        // 'sync_users' => true,
    ],
],
```

The `keycloak` guard needs no provider; users come from the configured
`UserProvisioner`.

### 4.3 User model

```php
use NicoDeBoer\Keycloak\Concerns\HasKeycloakIdentity;

class User extends Authenticatable
{
    use HasKeycloakIdentity;

    protected $fillable = ['name', 'email', 'keycloak_id'];
}
```

### 4.4 Session and cache

- Session driver: `database`, `redis` or `file` (not `cookie`).
- Cache store: shared between servers (`redis`, `database`) when running more than one
  web node, so JWKS, service tokens and back-channel revocations are shared. Override
  with `KEYCLOAK_CACHE_STORE`.

### 4.5 Login route and protected routes

```php
// routes/web.php
Route::get('/login', fn () => redirect()->route('keycloak.login'))->name('login');

Route::middleware(['auth', 'keycloak.web'])->group(function () {
    // ...
});
```

Laravel's `auth` middleware redirects guests to the route named `login`, which forwards
to Keycloak. `keycloak.web` keeps the session alive and ends it on central logout.

Logout button:

```blade
<form method="POST" action="{{ route('keycloak.logout') }}">
    @csrf
    <button>Log out</button>
</form>
```

### 4.6 CSRF and the back-channel endpoint

The back-channel route is registered **without** the `web` middleware group, so it has
no session and no CSRF check. If you prefix all routes with extra global middleware,
make sure `auth/keycloak/backchannel-logout` remains reachable for Keycloak.

## 5. Verify

```bash
php artisan keycloak:check          # discovery, issuer, JWKS, client credentials
php artisan keycloak:check --admin  # also Admin API permissions
```
