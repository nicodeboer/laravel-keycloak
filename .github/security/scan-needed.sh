#!/usr/bin/env bash
# Decides whether the weekly deep scan has anything new to look at.
#
# Scans when any of these holds:
#   - the run was started by hand (workflow_dispatch), e.g. before a release;
#   - it is the first week of the month: one full scan a month, changed or not,
#     because a rerun or a newer model can find what an earlier run missed;
#   - no earlier scan completed, or its commit is no longer in the history;
#   - code the agent reviews changed since the last completed scan.
# Otherwise the scan is skipped. When in doubt (the API fails), it scans.
#
# A completed scan is a successful run of this workflow whose agent job
# succeeded; a run that skipped the agent does not count.
#
# Environment: EVENT, REPO, GH_TOKEN; DAY_OF_MONTH (default: today, UTC).
# Writes scan=true|false and reason=... to $GITHUB_OUTPUT when set.

set -euo pipefail

workflow="security-deep-scan.yml"
agent_job="Find, prove and fix"
paths=(src config routes database composer.json .github/security/deep-scan-prompt.md)

decide() { # <scan> <reason>
    echo "scan=$1"
    echo "reason=$2"
    if [[ -n "${GITHUB_OUTPUT:-}" ]]; then
        { echo "scan=$1"; echo "reason=$2"; } >> "$GITHUB_OUTPUT"
    fi
    exit 0
}

[[ "${EVENT:-}" == workflow_dispatch ]] && decide true "started by hand"

day="${DAY_OF_MONTH:-$(date -u +%d)}"
(( 10#$day <= 7 )) && decide true "monthly full scan (first week of the month)"

last=""
runs="$(gh api "repos/${REPO:?}/actions/workflows/$workflow/runs?branch=main&status=success&per_page=30" \
    --jq '.workflow_runs[] | "\(.id) \(.head_sha)"' 2>/dev/null)" || decide true "could not list earlier runs"
while read -r id sha; do
    [[ -n "$id" ]] || continue
    conclusion="$(gh api "repos/$REPO/actions/runs/$id/jobs" \
        --jq ".jobs[] | select(.name == \"$agent_job\") | .conclusion" 2>/dev/null)" || decide true "could not read run $id"
    if [[ "$conclusion" == success ]]; then
        last="$sha"
        break
    fi
done <<< "$runs"

[[ -n "$last" ]] || decide true "no earlier completed scan"
git cat-file -e "$last^{commit}" 2>/dev/null || decide true "last scanned commit ${last:0:7} is not in the history"

changed="$(git diff --name-only "$last" HEAD -- "${paths[@]}" | wc -l | tr -d ' ')"
[[ "$changed" -gt 0 ]] && decide true "$changed file(s) changed since the last scan (${last:0:7})"

decide false "nothing the agent reviews changed since the last scan (${last:0:7})"
