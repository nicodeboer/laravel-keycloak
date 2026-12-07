# ADR-0003: Back-channel logout via cache revocations

- Status: Accepted
- Date: 2026-12-07

## Context

With OIDC back-channel logout, Keycloak POSTs a signed logout token to the app when a
session ends. The request comes from Keycloak, not from the user's browser, so it has
no session cookie: the Laravel session cannot simply be destroyed. Destroying it
directly requires a mapping from Keycloak `sid` to Laravel session id and a driver
that supports deleting arbitrary sessions (database/redis only).

## Decision

Record the revocation in the cache (`sid`, or `sub` + timestamp when no `sid` is
present). The `keycloak.web` middleware checks the revocation on every request and ends
the session if it matches.

## Consequences

- + Works with every session driver, including file sessions.
- + No extra table; revocations expire automatically (30 days).
- − The Laravel session data remains until its own garbage collection, but it is
  unusable: the next request logs out and invalidates it.
- − Requires a shared cache store in multi-server setups.
