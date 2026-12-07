# ADR-0004: The token is the authority for tenancy

- Status: Accepted
- Date: 2026-12-07

## Context

The active tenant can arrive through many channels: subdomain, URL segment, header,
session switcher. Any of these can be manipulated by the client. A common bug in
multi-tenant apps is trusting such input, which lets users read other tenants' data.

## Decision

Request input only **selects** a candidate organization. `TenantManager` accepts it
only when the organization is present in the signed token's `organization` claim.
Membership changes take effect via Keycloak (new token), not via app state.
Organizations are identified by alias for routing, and by id (when the mapper includes
it) for persistent references.

## Consequences

- + Tenant isolation does not depend on correct input validation in every controller.
- + Membership management stays in Keycloak (invitations, IdP-per-organization).
- − Users with many organizations get large tokens with `organization:*`; the single
  `organization` scope plus re-login via `organization:<alias>` avoids that.
- − A removed membership remains in the current token until it expires/refreshes
  (minutes with default lifespans).
