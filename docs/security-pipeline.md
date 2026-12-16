# Security pipeline

This repository checks itself for vulnerabilities in three phases. Each phase is
more expensive than the one before and runs less often. The guiding rule
([ADR 0006](adr/0006-verified-security-findings.md)): **a finding counts only
when a test proves it, and a fix counts only when that test then passes.**

| Phase | Workflow | When | What | Blocks |
|---|---|---|---|---|
| 1. Deterministic scans | `security.yml` | every push and PR, daily | Psalm taint analysis, `composer audit`, gitleaks, Semgrep | yes (except Semgrep) |
| 2a. AI review | `security-ai-review.yml` | once per PR | Claude reviews the PR diff with this package's threat model | no, comments on the PR |
| 2b + 3. Deep scan with verified fixes | `security-deep-scan.yml` | weekly when the code changed, monthly in full, or by hand | Claude triages the SAST output, reviews the code, proves each candidate with a failing test and fixes it; a deterministic gate decides what gets published | n/a |

```
push / PR ──► Phase 1: Psalm taint · composer audit · gitleaks · Semgrep ──► code scanning
   PR ──────► Phase 2a: Claude security review ──► PR comments

weekly ─► [agent job, read-only token]                 [publish job, fresh runner]
          Psalm + audit ─► Claude: triage, review ─►   import branches ─► gate ─► publish
                           per candidate a branch:      (encrypted)       │
                           1. PoC test (fails)                            ├─ public repo:  private draft advisory
                           2. fix (PoC passes)                            └─ private repo: pull request + report issue
```

## Phase 1: deterministic scans

- **Psalm with [psalm-laravel](https://psalm.github.io/psalm-plugin-laravel/)**
  (`psalm.xml`). Type checks and taint analysis follow input from requests,
  headers and Keycloak responses to sinks such as redirects, HTTP requests, SQL
  and output. Existing type issues are in `psalm-baseline.xml`, so the job fails
  only on new issues. The baseline holds **no** `Tainted*` issues: security
  findings are fixed, or verified as false positives with a test (see below).
  Psalm is installed by the workflow, not in `composer.json`, so it cannot clash
  with the PHP/Laravel test matrix. Results go to the repository's code scanning
  tab.
- **`composer audit`** on a fresh `composer update`: a library has no lock file,
  so this audits what a new install would get. Runs daily too, so new advisories
  for old versions show up.
- **gitleaks** over the full git history, with `.github/security/gitleaks.toml`
  allowing the demo app's public dummy credentials.
- **Semgrep** (`p/php`, `p/secrets`) as a second opinion in code scanning; it does
  not block, Psalm is the gate for PHP.

Run Psalm locally (needs PHP 8.3.16 or newer):

```bash
composer require --dev "psalm/plugin-laravel:^4.0"   # do not commit this change
vendor/bin/psalm
```

## Phase 2a: AI review of pull requests

[`anthropics/claude-code-security-review`](https://github.com/anthropics/claude-code-security-review)
reviews the diff of each pull request and comments on findings. The workflow
runs our fork, [`nicodeboer/claude-code-security-review`](https://github.com/nicodeboer/claude-code-security-review),
at its `main`: upstream (last changed February 2026) checks API access
with `claude-3-5-haiku-20241022`, retired on 19 February 2026. That check fails,
and the action then turns off Claude false-positive filtering without an error.
The fork checks with the configured `claude-model` instead. Changes to the
fork go through a pull request on its `main`, because every review here runs
whatever that branch holds. Move back to upstream, pinned to a commit, once it
no longer names a retired model. Two
files tune it to this package:

- `.github/security/scan-instructions.txt`: the threat model (OIDC flow, JWT
  validation, tenancy, backchannel logout, Admin API).
- `.github/security/false-positive-filtering.txt`: what does not count (demo app,
  tests, host-app concerns) and precedents that were already verified.

It runs only for branches in this repository, never for forks: the action is
not hardened against prompt injection. By default it reviews a pull request
once; set `run-every-commit: true` to review every push.

## Phase 2b + 3: deep scan with verified fixes

**When it runs.** The schedule is weekly (Monday 02:43 UTC), but a scheduled
run skips the agent when nothing it reviews (`src/`, `config/`, `routes/`,
`database/`, `composer.json` and the prompt) changed since the last completed
scan. In the first week of each month it scans in full anyway, because a rerun
or a newer model can find what an earlier run missed. A run started by hand
always scans: do that before a release. New advisories in dependencies do not
need the deep scan; the daily `composer audit` of phase 1 catches them. The
decision is made by `.github/security/scan-needed.sh`; when it cannot read the
earlier runs, it scans.

The agent follows `.github/security/deep-scan-prompt.md`. Per candidate it
creates a branch `security/<slug>` with:

1. a test in `tests/Security/` that describes the safe behaviour and **fails on
   an assertion** on the current code (the proof of concept);
2. the smallest fix that makes it pass.

The publish job then runs `.github/security/open-fix-prs.sh`, which accepts a
branch only if:

- it adds tests only in `tests/Security/` and otherwise changes only `src/`,
  `config/`, `routes/` or `database/` (no edits to existing tests, configs or
  workflows);
- `.github/security/verify-poc.sh` confirms that the PoC fails on the base
  commit, passes with the fix, and that the full suite passes.

### Trust boundaries

| Concern | How it is handled |
|---|---|
| The agent grades its own work | The gate is a shell script, run on a separate runner from the base commit. |
| The agent tampers with the gate, `vendor/` or git hooks | The publish job uses a fresh checkout and fresh dependencies; only the branches cross over, as a git bundle. |
| The agent pushes or posts something | Its job has a read-only token; `git push`, `gh`, `curl` and web tools are denied. |
| Prompt injection via repository content | The prompt says repository text is data; PR review skips forks; the gate does not depend on the agent's claims. |
| Disclosure before a fix | On a **public** repository nothing is published: verified fixes become private draft security advisories with the patch; the artifact is encrypted; the job summary shows counts only. |

### Where results go

- **Public repository** (this one): each verified fix becomes a draft
  [repository security advisory](https://docs.github.com/en/code-security/security-advisories/working-with-repository-security-advisories/about-repository-security-advisories)
  with the PoC and fix as a patch. Apply it in the advisory's temporary private
  fork, release, then publish the advisory. Unverified and rejected candidates
  go into one "deep scan notes" draft advisory; close it after review.
- **Private repository**: a pull request per verified fix (label `security`)
  and one open issue with the report (label `security-scan`).

## Setup

Repository secrets:

| Secret | For |
|---|---|
| `ANTHROPIC_API_KEY` | phases 2a and 2b; must allow both the Claude API and Claude Code |
| `SECURITY_BUNDLE_KEY` | encrypting the agent's branches between jobs; any long random string (`openssl rand -base64 48`) |
| `SECURITY_ADVISORY_TOKEN` | public repositories only: a fine-grained token for this repository with *Repository security advisories: read and write* |

The deep scan checks the first two before it starts. If one is missing, a
scheduled run is skipped with a warning (the run stays green), and a manual run
fails, naming the missing secrets.

Settings: enable code scanning uploads (free for public repositories) and
private vulnerability reporting.

Start the first deep scan by hand: **Actions → security-deep-scan → Run workflow**.

## Pilot results

The first run of phase 1 (Psalm taint analysis) gave three findings. All three
went through the phase 3 protocol by hand:

| Finding | Verdict | Outcome |
|---|---|---|
| `TaintedSSRF` in `AdminClient` (CWE-918): the client UUID from a Keycloak response went into Admin API paths unencoded | **Real, low severity**: needs a Keycloak response with `../` in a client id | PoC `tests/Security/AdminClientPathInjectionTest.php` failed on `main`; fixed by encoding the segment; gate: OK |
| `TaintedRedirect` in `SwitchOrganizationController` (CWE-601) | **False positive**: `safeRedirect()` only passes relative paths and Laravel makes them absolute on the app's own host, including for tab, newline and encoded-slash tricks | `tests/Security/OpenRedirectTest.php` keeps it that way; `safeRedirect()` marked as a redirect escape |
| `TaintedUrlComponent` on the same redirect (follows from the one above) | **By design**: any path on the own host is an allowed target | suppressed for that file in `psalm.xml`, with the reason |

The gate was also tested against three bad branches (one editing an existing
test, one without a PoC, one whose "PoC" already passes on `main`); all three
were rejected.

## Known limits

- Runners are not network-isolated. The agent's tools are limited instead, and
  tests fake Keycloak with `Http::fake()` and `preventStrayRequests()`.
- Psalm needs PHP 8.3.16 or newer; the workflows use PHP 8.4.
- A dynamic scan of a running deployment (red teaming against staging) is not
  part of this pipeline.

## Reusing this in other repositories

Everything repository-specific lives in `.github/security/` (threat model,
false-positive rules, agent prompt) and `psalm.xml`. The workflows and the two
scripts are generic for a PHP project with PHPUnit and can move to a shared
repository as reusable workflows (`on: workflow_call`). For other stacks, swap
the tools and the test runner the gate calls:

| Stack | Phase 1 | PoC tests |
|---|---|---|
| Laravel app | psalm-laravel, `composer audit` | Feature tests with a database service container |
| Symfony | Psalm with the Symfony plugin, `composer audit` | `WebTestCase` |
| Django | Bandit, pip-audit | Django `TestCase` |
| Vue / TypeScript | Semgrep, `npm audit` | Vitest |
