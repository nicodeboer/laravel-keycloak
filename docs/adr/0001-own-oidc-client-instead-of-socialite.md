# ADR-0001: Own OIDC client instead of Laravel Socialite

- Status: Accepted
- Date: 2026-12-07

## Context

Most Laravel Keycloak integrations build on Socialite (`socialiteproviders/keycloak`).
Socialite is designed for "log in with X" social login: it returns a user profile and
an access token, and then its job is done. This package needs the full OIDC lifecycle:
PKCE, nonce validation of the ID token, refresh, RP-initiated and back-channel logout,
token exchange, client credentials and the organization scope parameter.

## Decision

Implement a small `OidcClient` on top of Laravel's HTTP client, plus our own
`LoginController`/`CallbackController`. No Socialite dependency.

## Consequences

- + Full control over PKCE (always S256), state/nonce handling and claim validation.
- + One consistent client for browser, API and service flows; easy to fake in tests.
- + Fewer dependencies; no Socialite version coupling across Laravel releases.
- − We own more protocol code. Mitigated by keeping it small, standards-based and
  covered by tests (including RFC 7636 test vectors).
