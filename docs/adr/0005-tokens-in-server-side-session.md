# ADR-0005: Tokens in the server-side session

- Status: Accepted
- Date: 2026-12-07

## Context

After the web login the app holds an access, refresh and ID token. Options: give them to
the browser (cookie / JS), store them in a dedicated table, or store them in the Laravel
session.

## Decision

Store the token set in the Laravel session (`TokenStore`). Tokens are validated when
received (code exchange, refresh) and read back without re-verifying the signature.
Documentation requires a server-side session driver.

## Consequences

- + Tokens are never exposed to JavaScript (XSS cannot steal them) and never sent in a
  separate cookie.
- + No schema of our own; session lifetime and invalidation follow Laravel.
- − With the `cookie` session driver the tokens would end up (encrypted) in the browser
  and may exceed cookie size limits. Documented as unsupported.
- − Reading without signature verification relies on the session store being trusted,
  which is already the basis of Laravel's session authentication.
