# Architecture

This document describes how the package is built, how the main flows work and which
security properties it guarantees. Design choices are recorded in the
[ADRs](adr/).

## 1. Goals and non-goals

**Goals**

- Keycloak is the single source of truth for identity, credentials, roles and
  organization membership. Laravel never stores passwords.
- API requests are verified **offline**: no network call to Keycloak per request.
- Secure defaults: PKCE, nonce, strict issuer/audience checks, asymmetric algorithms
  only, no open redirects, tokens stored server-side.
- Works with every Laravel session driver, cache store and queue setup, including
  Octane (request-scoped state is rebuilt per request).
- Everything testable without a running Keycloak.

**Non-goals**

- Rendering login screens. Keycloak renders those; customise them with Keycloak themes
  (e.g. Keycloakify).
- Fine-grained authorization services (UMA/policy evaluation). Roles, scopes and
  organizations cover most applications; policies can be added on top via the Admin
  API or Laravel policies.
- Supporting identity providers other than Keycloak. The code follows the OIDC
  standards, but the claim conventions (`realm_access`, `resource_access`,
  `organization`, `typ`) are Keycloak's.

## 2. Component overview

```mermaid
flowchart LR
    subgraph Laravel application
        direction TB
        R[Routes<br/>login · callback · logout<br/>backchannel-logout · organization]
        MW[Middleware<br/>keycloak.web · keycloak.role<br/>keycloak.scope · keycloak.organization]
        G[KeycloakGuard<br/>driver: keycloak]
        GATE[Gate::before<br/>role: · scope: · org:]
        M[KeycloakManager<br/>Facade: Keycloak]
        V[TokenValidator]
        J[JwksProvider]
        O[OidcClient]
        A[AdminClient]
        U[UserProvisioner<br/>Eloquent · Stateless]
        T[TenantManager]
        S[(Session<br/>TokenStore)]
        C[(Cache<br/>JWKS · service tokens<br/>revocations)]
    end

    KC[(Keycloak realm)]

    R --> O
    R --> V
    R --> U
    G --> V
    G --> U
    MW --> M
    MW --> O
    MW --> T
    GATE --> M
    M --> O
    M --> A
    V --> J
    J --> C
    J -- JWKS --> KC
    O -- token / logout / userinfo --> KC
    A -- Admin REST API --> KC
    O --> C
    R --> S
    MW --> S
```

| Component | Responsibility | Lifetime |
|---|---|---|
| `Realm` | Derives every endpoint from `base_url` + `realm`. Public URLs (issuer, browser redirects) vs. internal URLs (token, JWKS, admin) | singleton |
| `HttpClient` | Pre-configured Laravel HTTP requests (timeout, TLS verification). Resolves the HTTP factory per call so `Http::fake()` always works | singleton |
| `JwksProvider` | Fetches and caches realm signing keys; refetches on unknown `kid` behind a cooldown | singleton |
| `TokenValidator` | Verifies access, ID and logout tokens | singleton |
| `OidcClient` | Authorization URL, code exchange, refresh, client credentials, token exchange, revocation, logout, userinfo, discovery | singleton |
| `AdminClient` | Keycloak Admin REST API with a service account | singleton |
| `KeycloakGuard` | Laravel guard for bearer tokens | per guard instance; request refreshed |
| `UserProvisioner` | Maps a token to an `Authenticatable` (JIT provisioning or stateless) | per resolve |
| `KeycloakManager` | Holds the current request's token; facade entry point | **scoped** (per request) |
| `TenantManager` | Resolves the active organization | **scoped** (per request) |
| `TokenStore` | Token set in the Laravel session | per request |
| `SessionRevocations` | Records back-channel logouts in the cache | singleton |

## 3. Flows

### 3.1 Browser login (Authorization Code + PKCE)

```mermaid
sequenceDiagram
    autonumber
    actor B as Browser
    participant L as Laravel
    participant K as Keycloak

    B->>L: GET /auth/keycloak/login?redirect=/dashboard
    L->>L: generate state, nonce, PKCE verifier<br/>store in session (keycloak.auth)
    L-->>B: 302 → /protocol/openid-connect/auth<br/>?code_challenge=S256(verifier)&state&nonce
    B->>K: authenticate (password, MFA, IdP, passkey…)
    K-->>B: 302 → /auth/keycloak/callback?code&state
    B->>L: GET /callback?code&state
    L->>L: pull pending auth from session,<br/>hash_equals(state)
    L->>K: POST /token (code, code_verifier, client secret)
    K-->>L: access_token, id_token, refresh_token
    L->>L: validate ID token (signature, iss, aud, nonce)<br/>validate access token (iss, aud/azp, typ)
    L->>L: UserProvisioner: find/create user by sub, sync attributes
    L->>L: session regenerate, store tokens,<br/>Auth::guard('web')->login($user)
    L-->>B: 302 → /dashboard
```

Points worth noting:

- The pending-auth data is **pulled** (read and deleted) from the session, so a callback
  URL cannot be replayed.
- The session ID is regenerated after login (session fixation).
- The `redirect` parameter only accepts same-site relative paths; `//evil.test`,
  `https://…` and backslash tricks are discarded.
- `?organization=acme` replaces the configured organization scope with
  `organization:acme`, so Keycloak itself verifies membership at login.

### 3.2 Authenticated web requests (`keycloak.web` middleware)

```mermaid
flowchart TD
    A[Request with session] --> B{Tokens in session?}
    B -- no --> Z[next]
    B -- yes --> C{sid / sub revoked<br/>by back-channel logout?}
    C -- yes --> X[log out · invalidate session<br/>redirect to login / 401 JSON]
    C -- no --> D{access token expires<br/>within 30 s?}
    D -- no --> Z
    D -- yes --> E{refresh token valid?}
    E -- no --> X
    E -- yes --> F[POST /token grant=refresh_token]
    F -- ok --> G[validate new access token<br/>store · TokensRefreshed event] --> Z
    F -- error --> H{logout_on_refresh_failure}
    H -- true --> X
    H -- false --> R[report · continue] --> Z
```

The refresh keeps the Laravel session aligned with Keycloak's SSO session: when an
administrator disables a user, ends their sessions, or the SSO idle timeout passes, the
next refresh fails and the Laravel session ends too.

### 3.3 API request (`keycloak` guard)

```mermaid
sequenceDiagram
    autonumber
    participant Cl as Client (SPA / service)
    participant L as Laravel API
    participant C as Cache
    participant K as Keycloak

    Cl->>L: GET /api/orders<br/>Authorization: Bearer eyJ…
    L->>L: parse header: alg ∈ allow-list (no HS*, no none)
    L->>C: JWKS for realm
    alt cache miss, or unknown kid and no cooldown
        L->>K: GET /protocol/openid-connect/certs
        K-->>L: keys
        L->>C: store (TTL 1 h) / set 30 s cooldown
    end
    L->>L: verify signature, exp/nbf/iat (leeway),<br/>iss, aud or azp, typ = Bearer
    L->>L: UserProvisioner (lookup by sub, or stateless)
    L->>L: KeycloakManager::setToken(token)
    L-->>Cl: 200
```

In steady state an API request needs **zero** network calls. Key rotation is handled by
refetching on an unknown `kid`; the cooldown prevents an attacker from forcing a JWKS
fetch per request with random `kid` values.

### 3.4 Logout

**RP-initiated** (`POST /auth/keycloak/logout`): the local session is invalidated and
the browser goes to Keycloak's end-session endpoint with `id_token_hint`. Keycloak ends
the SSO session and sends back-channel logouts to the other clients.

**Back-channel** (`POST /auth/keycloak/backchannel-logout`):

```mermaid
sequenceDiagram
    autonumber
    participant K as Keycloak
    participant L as Laravel
    participant C as Cache
    actor B as Browser (later)

    K->>L: POST logout_token=eyJ… (server-to-server, no cookie)
    L->>L: verify signature, iss, aud, events claim,<br/>no nonce, sid or sub present
    L->>C: revoked:sid:<sid> (or revoked:sub:<sub> + timestamp)
    L-->>K: 200 (Cache-Control: no-store)
    B->>L: next request
    L->>C: keycloak.web: sid revoked?
    L-->>B: session ended → login
```

Keycloak calls without the user's cookie, so the Laravel session cannot be destroyed in
that request. Recording the revocation in the cache and enforcing it on the next
request works with **every** session driver (see [ADR-0003](adr/0003-backchannel-logout-via-cache.md)).

### 3.5 Service-to-service and token exchange

```mermaid
sequenceDiagram
    autonumber
    participant A as Orders API (this app)
    participant K as Keycloak
    participant I as Invoices API

    Note over A: as the application (no user)
    A->>K: grant_type=client_credentials
    K-->>A: access token (cached until exp − 30 s)
    A->>I: Bearer <service token>

    Note over A: on behalf of the current user
    A->>K: grant_type=token-exchange<br/>subject_token=<user token>&audience=invoices-api
    K-->>A: token for invoices-api, same user
    A->>I: Bearer <exchanged token>
```

`Keycloak::asService()` and `Keycloak::onBehalfOf($audience)` return pre-authenticated
`PendingRequest`s for both cases.

## 4. Multi-tenancy model

Keycloak Organizations (Keycloak 26+) model tenants. With the `organization` client
scope, the access token carries an `organization` claim: either a list of aliases or a
map of alias → attributes (when the mapper adds ids/attributes). Both shapes are
normalised by `KeycloakToken::organizations()`.

`TenantManager` determines the active organization per request:

1. A **candidate** alias is read from the configured sources in order: route parameter,
   `X-Organization` header, session (switcher), subdomain.
2. If none is found and `single` is enabled, a user with exactly one membership gets
   that organization.
3. The candidate is accepted **only if the token lists it**. Request input selects; the
   signed token authorises ([ADR-0004](adr/0004-token-is-authority-for-tenancy.md)).

Scope strategy in Keycloak:

| Requested scope | Token contains | Use for |
|---|---|---|
| `organization` | the organization chosen at login | apps where a user works in one tenant per session |
| `organization:*` | all memberships | switchers and APIs that accept `X-Organization` |
| `organization:acme` | `acme` only (membership checked by Keycloak) | deep links / switching into a tenant not in the current token |

When a user requests `organization:<alias>` for an organization they are not a member of,
Keycloak (26.4) asks them to sign in again and issues a token with **no** `organization`
claim. Access is never granted, but the user temporarily has no active organization
until they switch to one they belong to.

## 5. Security properties

| Threat | Mitigation |
|---|---|
| Authorization code interception | PKCE S256 with a 64-byte random verifier |
| CSRF on the callback / login fixation | `state` (40 random chars) compared with `hash_equals`, single use |
| ID token replay | `nonce` bound to the login attempt |
| Session fixation | `session()->regenerate()` after login |
| Open redirect | only same-site relative paths accepted for `redirect` |
| Algorithm confusion (`HS256` with public key, `none`) | allow-list of asymmetric algorithms; HS* and `none` are always stripped, even if configured |
| Token from another realm / issuer | exact `iss` match against the public realm URL |
| Token for another client | `aud` contains client (or configured audiences), else `azp` must equal client |
| ID/refresh token used as access token | Keycloak `typ` claim must be `Bearer` |
| JWKS fetch amplification via random `kid` | refetch at most once per cooldown window |
| Stale sessions after central logout | back-channel logout + refresh failure ends the session |
| Token leakage to the browser | tokens live only in the server-side session; never in cookies of their own or HTML |
| Tenant spoofing via header/route/subdomain | candidate must be present in the signed token |
| Linking a legacy account to an attacker | e-mail matching only when `email_verified === true` and the local account is not linked yet; off by default |

Session tokens are read back **without** re-verifying their signature (they were
verified when received and are stored server-side). Use a server-side session driver
(`database`, `redis`, `file`): with the `cookie` driver the tokens would be stored,
encrypted, in the browser.

## 6. Extending

- **Custom user mapping**: bind your own `NicoDeBoer\Keycloak\Users\UserProvisioner`
  in a service provider (e.g. to attach teams or map organizations to a `tenants` table).
- **Events**: `LoggedIn`, `LoggedOut`, `UserProvisioned`, `UserSynced`,
  `TokensRefreshed`, `BackchannelLogoutReceived`, `OrganizationSwitched`.
- **Own routes**: set `keycloak.routes.enabled` to `false` and register the controllers
  yourself.
- **Raw Admin API**: `Keycloak::admin()->get('/clients')`, `->post()`, `->put()`,
  `->delete()` for endpoints without a dedicated method.

## 7. Known limitations

- **Concurrent refreshes**: two parallel requests with an expiring token may both
  refresh. Harmless with Keycloak's default; if you enable *Revoke Refresh Token*
  (refresh-token rotation) one of them can fail and log the user out. Keep that
  option off, or set `keycloak.web.logout_on_refresh_failure` to `false` so a lost
  race is reported instead of ending the session.
- **Back-channel logout and cache**: revocations live in the configured cache store;
  with the `array` store or a per-node cache they do not reach other servers. Use Redis
  or the database store in multi-server deployments.
- **Organizations claim size**: `organization:*` with many memberships increases token
  size; consider `organization` (single) plus the switcher in that case.
