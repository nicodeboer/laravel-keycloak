#!/usr/bin/env bash
# Phase 3 publisher: turns the deep-scan agent's structured output into fixes,
# but only for branches that pass the deterministic gate.
#
# Usage: open-fix-prs.sh <findings.json> <verify-poc.sh copy>
#
# Environment:
#   GH_TOKEN        token for gh (pull requests, issues)
#   ADVISORY_TOKEN  fine-grained token with "Repository security advisories:
#                   write"; required for public repositories
#   BASE_REF        commit the agent started from (required)
#   PR_BASE         branch that pull requests target, defaults to main
#
# Publishing depends on the repository's visibility:
#   private/internal: verified fixes become pull requests, the report becomes
#                     an issue (label security-scan).
#   public:           nothing about a finding is published. Each verified fix
#                     becomes a private draft security advisory with the patch;
#                     other findings go into one draft advisory as notes. The
#                     job summary only shows counts.
#
# The verify script is a copy taken before the agent ran, so a branch cannot
# change its own gate.

set -euo pipefail

findings="${1:?findings json}"
verify="${2:?path to trusted verify-poc.sh}"
base="${BASE_REF:?BASE_REF is required}"
pr_base="${PR_BASE:-main}"
repo="${GITHUB_REPOSITORY:?}"
visibility="$(gh repo view "$repo" --json visibility --jq '.visibility' | tr '[:upper:]' '[:lower:]')"
public=false
[[ "$visibility" == public ]] && public=true

report="$(mktemp)"
{
    echo "| Status | Severity | Finding | Result |"
    echo "|---|---|---|---|"
} > "$report"
row() { echo "| $1 | $2 | $3 | $4 |" >> "$report"; }
declare -A tally=()
bump() { tally[$1]=$(( ${tally[$1]:-0} + 1 )); }

advisory_api() {
    GH_TOKEN="${ADVISORY_TOKEN:?ADVISORY_TOKEN is required for public repositories}" gh api "$@"
}

draft_advisory() { # <summary> <severity> <cwe> <description-file>
    local cwe_json='[]'
    [[ "$3" =~ ^CWE-[0-9]+$ ]] && cwe_json="[\"$3\"]"
    if advisory_api "repos/$repo/security-advisories?state=draft&per_page=100" --jq '.[].summary' | grep -qxF "$1"; then
        echo "existing draft advisory"
        return
    fi
    jq -n --arg summary "$1" --arg severity "$2" --argjson cwes "$cwe_json" \
        --rawfile description "$4" --arg pkg "$(jq -r .name composer.json)" '{
            summary: $summary, description: $description, severity: $severity,
            cwe_ids: $cwes,
            vulnerabilities: [{package: {ecosystem: "composer", name: $pkg}}]
        }' | advisory_api --method POST "repos/$repo/security-advisories" --input - --jq '.html_url'
}

count="$(jq '.findings | length' "$findings")"
for i in $(seq 0 $((count - 1))); do
    f="$(jq ".findings[$i]" "$findings")"
    title="$(jq -r '.title | gsub("[\\n|]"; " ")' <<<"$f")"
    severity="$(jq -r '.severity' <<<"$f")"
    status="$(jq -r '.status' <<<"$f")"
    branch="$(jq -r '.branch // ""' <<<"$f")"

    if [[ "$status" != verified ]]; then
        bump "$status"
        row "$status" "$severity" "$title" "$(jq -r '.summary | gsub("[\\n|]"; " ")' <<<"$f")"
        continue
    fi

    if [[ ! "$branch" =~ ^security/[a-z0-9._-]+$ ]] || ! git rev-parse --verify --quiet "refs/heads/$branch" >/dev/null; then
        bump rejected; row rejected "$severity" "$title" "branch \`$branch\` missing or badly named"
        continue
    fi

    # Only new tests in tests/Security/ and code changes are allowed.
    bad="$(git diff --name-status "$base...$branch" | awk '
        $1 == "A" && $2 ~ /^tests\/Security\/[A-Za-z0-9]+Test\.php$/ { next }
        $2 ~ /^(src|config|routes|database)\// { next }
        { print $2 }')"
    if [[ -n "$bad" ]]; then
        bump rejected; row rejected "$severity" "$title" "touches files outside the allowed paths: $(tr '\n' ' ' <<<"$bad")"
        continue
    fi

    mapfile -t pocs < <(git diff --name-only --diff-filter=A "$base...$branch" -- 'tests/Security/')
    if [[ ${#pocs[@]} -eq 0 ]]; then
        bump rejected; row rejected "$severity" "$title" "no PoC test in tests/Security/"
        continue
    fi

    git switch --quiet "$branch"
    gate_ok=true
    gate="$(bash "$verify" "$base" "${pocs[@]}" 2>&1)" || gate_ok=false
    git switch --quiet --detach "$base"
    if [[ "$gate_ok" != true ]]; then
        bump rejected; row rejected "$severity" "$title" "gate: $(tr '\n|' '  ' <<<"$gate")"
        continue
    fi

    body="$(mktemp)"
    {
        jq -r '.summary' <<<"$f"
        echo
        echo "**Severity:** $severity  "
        echo "**CWE:** $(jq -r '.cwe // "n/a"' <<<"$f")"
        echo
        echo "### Verification"
        echo '```'
        echo "$gate"
        echo '```'
        echo "The first commit adds a PoC test that fails on \`$(git rev-parse --short "$base")\`; the next commit fixes it."
        echo "Found by the weekly security deep scan (docs/security-pipeline.md). Review before merging."
    } > "$body"

    if [[ "$public" == true ]]; then
        {
            echo
            echo "### Patch"
            echo "Apply with \`git am\` on \`$pr_base\` ($(git rev-parse --short "$base")), in the advisory's private fork."
            echo '```diff'
            git format-patch --stdout "$base..$branch"
            echo '```'
        } >> "$body"
        result="$(draft_advisory "$title" "$severity" "$(jq -r '.cwe // ""' <<<"$f")" "$body")"
    elif [[ -n "$(gh pr list --head "$branch" --state open --json number --jq '.[].number')" ]]; then
        result="PR for \`$branch\` already open"
    else
        gh label create security --color B60205 --description "Security fix from the deep scan" --force >/dev/null
        git push --force origin "$branch" >/dev/null 2>&1
        result="$(gh pr create --base "$pr_base" --head "$branch" --label security --title "fix(security): $title" --body-file "$body")"
    fi
    bump verified; row verified "$severity" "$title" "$result"
done

[[ "$count" -gt 0 ]] || echo "| | | No findings | |" >> "$report"

# Counts only: on a public repository the job summary is public too.
{
    echo "### Security deep scan ($visibility repository)"
    for key in verified rejected unverified false_positive; do
        echo "- $key: ${tally[$key]:-0}"
    done
} >> "${GITHUB_STEP_SUMMARY:-/dev/stdout}"

non_verified=$(( count - ${tally[verified]:-0} ))
if [[ "$public" == true ]]; then
    if [[ "$non_verified" -gt 0 ]]; then
        notes="$(mktemp)"
        {
            echo "Notes from the security deep scan of \`$(git rev-parse --short "$base")\` on $(date -u +%Y-%m-%d)."
            echo "Not a confirmed vulnerability: unverified, false positive or rejected candidates for review."
            echo "Close this draft when done."
            echo
            cat "$report"
        } > "$notes"
        draft_advisory "Security deep scan notes $(date -u +%Y-%m-%d)" low "" "$notes" >/dev/null
    fi
elif [[ "$count" -gt 0 ]]; then
    gh label create security-scan --color FBCA04 --description "Security deep scan report" --force >/dev/null
    existing="$(gh issue list --label security-scan --state open --json number --jq '.[0].number // empty')"
    if [[ -n "$existing" ]]; then
        gh issue comment "$existing" --body-file "$report" >/dev/null
    else
        gh issue create --label security-scan --title "Security deep scan report" --body-file "$report" >/dev/null
    fi
fi
