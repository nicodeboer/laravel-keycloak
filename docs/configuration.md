# Configuration reference

All options live in `config/keycloak.php`. Environment variables are shown where
available.

## Server and client

| Key | Env | Default | Description |
|---|---|---|---|
| `base_url` | `KEYCLOAK_BASE_URL` | `http://localhost:8080` | Public Keycloak URL without `/realms/…`. Used for browser redirects and the expected issuer. |
| `internal_base_url` | `KEYCLOAK_INTERNAL_BASE_URL` | `null` | Back-channel URL (token, JWKS, admin) when Laravel reaches Keycloak through another hostname. |
| `realm` | `KEYCLOAK_REALM` | `master` | Realm name. |
| `client_id` | `KEYCLOAK_CLIENT_ID` | — | Confidential client of this application. |
| `client_secret` | `KEYCLOAK_CLIENT_SECRET` | — | Its secret. |

## `token` – validation

| Key | Env | Default | Description |
|---|---|---|---|
| `audience` | `KEYCLOAK_AUDIENCE` (comma separated) | `[]` | Accepted `aud` values for access tokens. Empty: `aud` must contain `client_id` **or** `azp` must equal `client_id`. |
| `leeway` | `KEYCLOAK_LEEWAY` | `30` | Clock skew tolerance in seconds. |
| `algorithms` | — | RS/PS/ES 256–512 | Accepted algorithms. `HS*` and `none` are always removed. |

## `jwks` – signing key cache

| Key | Env | Default | Description |
|---|---|---|---|
| `cache_store` | `KEYCLOAK_CACHE_STORE` | default store | Store for JWKS, service tokens and logout revocations. Must be shared across servers. |
| `cache_ttl` | `KEYCLOAK_JWKS_TTL` | `3600` | Seconds keys stay cached. |
| `refresh_cooldown` | — | `30` | Minimum seconds between refetches triggered by an unknown `kid`. |

## `http`

| Key | Env | Default | Description |
|---|---|---|---|
| `timeout` | — | `10` | Request timeout in seconds. |
| `verify` | `KEYCLOAK_HTTP_VERIFY` | `true` | TLS verification; may be a CA bundle path. Keep `true` in production. |

## `web` – browser login

| Key | Env | Default | Description |
|---|---|---|---|
| `guard` | — | `web` | Session guard the user is logged into. |
| `scopes` | — | `openid profile email` | Requested scopes. Add `organization` or `organization:*` for tenancy, `offline_access` for offline tokens. |
| `redirect_after_login` | — | `/` | Fallback target when no `redirect` / intended URL exists. |
| `redirect_after_logout` | — | `/` | Post-logout redirect (must be allowed in the client). |
| `idp_hint` | `KEYCLOAK_IDP_HINT` | `null` | Default `kc_idp_hint`; skips the Keycloak login page and goes to that IdP. |
| `refresh_before_expiry` | — | `30` | Refresh the access token when it expires within this many seconds. |
| `logout_on_refresh_failure` | — | `true` | End the Laravel session when refreshing fails. |

## `routes`

| Key | Default | Description |
|---|---|---|
| `enabled` | `true` | Register the package routes. |
| `prefix` | `auth/keycloak` | URL prefix. |
| `middleware` | `['web']` | Middleware for login/callback/logout/switch. The back-channel route never gets it. |
| `name_prefix` | `keycloak.` | Route name prefix. |

Registered routes:

| Method | URI | Name |
|---|---|---|
| GET | `/auth/keycloak/login` | `keycloak.login` |
| GET | `/auth/keycloak/callback` | `keycloak.callback` |
| POST | `/auth/keycloak/logout` | `keycloak.logout` |
| POST | `/auth/keycloak/organization` | `keycloak.organization.switch` |
| POST | `/auth/keycloak/backchannel-logout` | `keycloak.backchannel-logout` |

Login query parameters: `redirect`, `idp`, `organization`, `prompt` (`login`, `none`,
`consent`), `login_hint`.

## `users` – provisioning

| Key | Env | Default | Description |
|---|---|---|---|
| `mode` | `KEYCLOAK_USER_MODE` | `eloquent` | `eloquent` (local users, JIT) or `stateless` (`KeycloakUser` from the token, no database). |
| `model` | `KEYCLOAK_USER_MODEL` | `App\Models\User` | Eloquent model. |
| `identifier_column` | — | `keycloak_id` | Column holding the Keycloak `sub`. |
| `create_missing` | — | `true` | Create a user on first web login. |
| `sync_on_api_request` | — | `false` | Also create/update users on API requests (can be overridden per guard with `sync_users`). |
| `match_existing_by_email` | — | `false` | Link an unlinked local user with the same, **verified** e-mail. For migrations from local auth. |
| `attributes` | — | `name ← name`, `email ← email` | Map `column => claim` (dot notation allowed, e.g. `'locale' => 'locale'`). |

## `authorization`

| Key | Env | Default | Description |
|---|---|---|---|
| `register_gate` | — | `true` | Registers the `role:`, `client-role:`, `scope:` and `org:` Gate abilities. |
| `default_client` | `KEYCLOAK_ROLE_CLIENT` | `client_id` | Client used by `client-role:` and `hasClientRole()` without a client. |

## `tenancy`

| Key | Env | Default | Description |
|---|---|---|---|
| `enabled` | `KEYCLOAK_TENANCY` | `false` | Informational flag for your app; the middleware works regardless. |
| `claim` | — | `organization` | Token claim with memberships. |
| `sources` | — | `route, header, session, subdomain, single` | Order in which the active organization is looked up. Remove sources you do not use. |
| `header` | — | `X-Organization` | Header for APIs. |
| `route_parameter` | — | `organization` | Route parameter name. |
| `session_key` | — | `keycloak.organization` | Session key used by the switcher. |

## `admin`

| Key | Env | Default | Description |
|---|---|---|---|
| `client_id` | `KEYCLOAK_ADMIN_CLIENT_ID` | `null` → main client | Service-account client for the Admin API. |
| `client_secret` | `KEYCLOAK_ADMIN_CLIENT_SECRET` | `null` | Its secret. |

## `service_tokens`

| Key | Default | Description |
|---|---|---|
| `cache_margin` | `30` | Client-credentials tokens are cached until `exp − margin`. |

## Middleware aliases

| Alias | Usage | Semantics |
|---|---|---|
| `keycloak.web` | `->middleware(['auth', 'keycloak.web'])` | Refresh, revocation and expiry handling for web sessions |
| `keycloak.role` | `keycloak.role:admin,billing:invoice-admin` | at least **one** role; `client:role` for client roles |
| `keycloak.scope` | `keycloak.scope:orders.read,orders.write` | **all** scopes |
| `keycloak.organization` | `keycloak.organization` or `keycloak.organization:acme` | an active organization the user belongs to (or that specific one) |

## Gate abilities

| Ability | Checks |
|---|---|
| `role:admin` | realm role |
| `role:billing:invoice-admin` | role `invoice-admin` of client `billing` |
| `client-role:editor` | role of the default client |
| `scope:orders.read` | scope |
| `org:acme` | membership of organization `acme` |

Usable everywhere Laravel authorization is: `@can`, `Gate::allows`, `$user->can()`,
`->can('role:admin')` route middleware and `authorize()` in controllers.
