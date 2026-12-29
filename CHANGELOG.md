# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Removed
- Security pipeline: the AI review of pull requests (`security-ai-review.yml`); the deep scan and the deterministic scans remain

### Changed
- Security deep scan: a scheduled run skips the agent when nothing it reviews changed since the last completed scan, with a full scan in the first week of each month; a run started by hand always scans

## [0.1.1] - 2026-12-15

### Security
- Admin API client: empty, `.` and `..` path segments are rejected with an `InvalidArgumentException`, so an id taken from request input can no longer redirect a call to another Admin API endpoint (path traversal, CWE-22, high severity). `user()` and `organization()` now throw for such ids instead of returning `null`; `groupByPath('/')` throws as well
- Gate abilities (`role:`, `client-role:`, `scope:`, `org:`) for a user model without `HasKeycloakIdentity` use the current token only when its subject matches the user's Keycloak identifier, so `Gate::forUser($other)` is no longer decided by the caller's token (CWE-863, medium severity). Apps with a custom user class that is not an Eloquent model must use `HasKeycloakIdentity` or stateless mode for these abilities
- Admin API client: client UUIDs from Keycloak responses are now encoded as a single path segment (Psalm TaintedSSRF, CWE-918, low severity)

### Documentation
- Admin API on Keycloak 26.8.2+: service-account clients need the `kc-admin-api` client scope

### Added
- Security pipeline: Psalm taint analysis, dependency, secret and Semgrep scans, AI review of pull requests and a weekly deep scan whose fixes must pass a PoC gate (docs/security-pipeline.md)
- Demo app (Workbench) with Docker Keycloak 26 realm, test users and organizations; verified end-to-end against Keycloak 26.4

## [0.1.0] - 2026-12-07

### Added
- OIDC web login (Authorization Code + PKCE S256) with state, nonce and open-redirect protection
- RP-initiated logout and OIDC back-channel logout
- Automatic access-token refresh and session expiry handling (`keycloak.web`)
- Stateless `keycloak` API guard with offline JWT validation and cached JWKS
- Role, client-role, scope and organization checks via middleware and Gate abilities
- Client credentials (cached), token exchange (RFC 8693), revocation, userinfo
- JIT user provisioning and stateless mode
- Multi-tenancy with Keycloak Organizations and organization switcher
- Admin API client (users, roles, groups, organizations, invitations)
- `keycloak:install` and `keycloak:check` commands
- Testing helpers (`InteractsWithKeycloak`, `TokenFactory`)
