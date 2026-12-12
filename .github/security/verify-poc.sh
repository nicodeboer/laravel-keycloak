#!/usr/bin/env bash
# Deterministic gate for phase 3 (verified fixes).
#
# Usage: verify-poc.sh <base-ref> <poc-test-file> [<poc-test-file> ...]
#
# For every PoC test file it checks that:
#   1. the test FAILS on the code of <base-ref> (an assertion failure, not an
#      error), so the vulnerability is real on the unfixed code;
#   2. the test PASSES on HEAD, so the fix works;
# and finally that the full test suite passes on HEAD.
#
# The agent that wrote the PoC and the fix does not grade itself: only this
# script decides whether a fix PR may be opened.

set -euo pipefail

base_ref="${1:?usage: verify-poc.sh <base-ref> <poc-test-file>...}"
shift
[[ $# -gt 0 ]] || { echo "No PoC test files given." >&2; exit 2; }

repo_root="$(git rev-parse --show-toplevel)"
cd "$repo_root"
phpunit="vendor/bin/phpunit"
# Everything that is not a test: this is swapped back to <base-ref> for step 1.
code_paths=(src config routes database)
reports="$(mktemp -d)"

if [[ -n "$(git status --porcelain -- "${code_paths[@]}")" ]]; then
    echo "Uncommitted changes in ${code_paths[*]}; commit them first." >&2
    exit 2
fi

restore_head() { git restore --source=HEAD --staged --worktree -- "${code_paths[@]}"; }
trap 'restore_head; rm -rf "$reports"' EXIT

# Count failures and errors in a JUnit report.
count() { grep -o "$2=\"[0-9]*\"" "$1" | head -1 | grep -o '[0-9]*' || echo 0; }

status=0
for test_file in "$@"; do
    case "$test_file" in
        tests/Security/*Test.php) ;;
        *) echo "REJECT $test_file: PoC tests must live in tests/Security/ and end in Test.php"; status=1; continue ;;
    esac
    [[ -f "$test_file" ]] || { echo "REJECT $test_file: not found on HEAD"; status=1; continue; }

    # 1. Code of <base-ref>, tests of HEAD (so the PoC is present).
    git restore --source="$base_ref" --staged --worktree -- "${code_paths[@]}"
    report="$reports/$(basename "$test_file" .php).xml"
    "$phpunit" --no-progress --log-junit "$report" "$test_file" >/dev/null 2>&1 || true
    restore_head
    failures="$(count "$report" failures)"
    errors="$(count "$report" errors)"
    if [[ "$errors" != "0" ]]; then
        echo "REJECT $test_file: $errors error(s) on $base_ref; a PoC must fail on an assertion, not crash"
        status=1; continue
    fi
    if [[ "$failures" == "0" ]]; then
        echo "REJECT $test_file: passes on $base_ref, so it does not demonstrate a vulnerability"
        status=1; continue
    fi

    # 2. HEAD with the fix.
    if ! "$phpunit" --no-progress "$test_file" >/dev/null 2>&1; then
        echo "REJECT $test_file: still fails on HEAD, so the fix does not work"
        status=1; continue
    fi

    echo "OK     $test_file: fails on $base_ref ($failures failure(s)), passes on HEAD"
done

# 3. Nothing else may break.
if ! "$phpunit" --no-progress >/dev/null 2>&1; then
    echo "REJECT full test suite fails on HEAD"
    status=1
fi

exit "$status"
