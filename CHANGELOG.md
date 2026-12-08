# Changelog

All notable changes to this project are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/) and the project uses
[Semantic Versioning](https://semver.org/).

## [Unreleased]

### Documentation
- Admin API on Keycloak 26.8.2+: service-account clients need the `kc-admin-api` client scope

### Added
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
