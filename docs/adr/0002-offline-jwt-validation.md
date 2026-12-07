# ADR-0002: Offline JWT validation with cached JWKS

- Status: Accepted
- Date: 2026-12-07

## Context

API requests can be validated by calling Keycloak's introspection endpoint (always
current, but one network round-trip per request and a hard dependency on Keycloak
availability) or by verifying the JWT signature locally with the realm's public keys.

## Decision

Validate access tokens offline with `firebase/php-jwt` against the JWKS, cached in
the Laravel cache (default TTL 1 h). On an unknown `kid` the keys are refetched once,
guarded by a cooldown (default 30 s). Only asymmetric algorithms are accepted; HS* and
`none` are removed from the allow-list even if configured. Issuer, audience/`azp`,
`typ`, `exp`/`nbf`/`iat` (with leeway) are always checked.

## Consequences

- + Zero network calls per API request in steady state; APIs keep working briefly when
  Keycloak is unavailable.
- + Key rotation works without restarts.
- − A revoked access token stays valid until it expires. Keep access-token lifespans
  short (Keycloak default 5 min). Web sessions are additionally protected by refresh
  and back-channel logout (ADR-0003).
- − Cache must be shared across servers for consistent behaviour (documented).
