# ADR 0006: Security findings must be proven by a failing test

## Status

Accepted

## Context

This package handles authentication, token validation and tenancy for the
applications that use it, so a security bug here is a bug in all of them. Static
analysis (Psalm taint analysis) and AI review both produce candidates, and both
produce false positives. A list of unproven warnings gets ignored; a fix without
proof can be wrong or can hide the real problem.

AI agents can now find and fix vulnerabilities on their own, but an agent that
judges its own fix is not a control.

## Decision

1. A security finding counts only when a test in `tests/Security/` demonstrates
   it: the test describes the safe behaviour and fails on an assertion on the
   unfixed code.
2. A fix counts only when that same test passes and the full suite stays green.
3. A finding judged to be a false positive gets a test that pins the safe
   behaviour before it is suppressed or annotated for Psalm.
4. The check in 1 and 2 is done by a deterministic script
   (`.github/security/verify-poc.sh`), never by the agent that wrote the PoC.
5. On a public repository, findings are published only as private draft
   security advisories until a fixed release exists.

## Consequences

- `tests/Security/` grows into a regression suite of real attacks and verified
  false positives; it runs with every test run.
- Candidates that cannot be proven are reported as unverified, not fixed. Some
  real issues will need a human to write the PoC.
- The pipeline is described in [docs/security-pipeline.md](../security-pipeline.md).
