#!/bin/bash
# Opens or updates the issue "Source check failed: <source>" for every source with a failed
# reference, and closes it again when the source is green. Exits 1 when any source failed.
#   tools/source-check-report.sh results.json check.log
# Needs gh (GH_TOKEN with issues: write), jq, and GITHUB_REPOSITORY, GITHUB_SERVER_URL, GITHUB_RUN_ID.
set -euo pipefail
results=$1
log=$2
repo=${GITHUB_REPOSITORY:?GITHUB_REPOSITORY is not set}
run_url="${GITHUB_SERVER_URL:-https://github.com}/$repo/actions/runs/${GITHUB_RUN_ID:-0}"

if [ ! -s "$results" ]; then
  echo "The check wrote no results (see the log of the run): $run_url"
  exit 1
fi

failed=0
while read -r source; do
  title="Source check failed: $source"
  number=$(gh issue list --repo "$repo" --state open --search "\"$title\" in:title" --json number,title \
    --jq "map(select(.title == \"$title\"))[0].number // empty")
  bad=$(jq --arg s "$source" '[.results[] | select(.source == $s and (.ok | not))] | length' "$results")
  if [ "$bad" -gt 0 ]; then
    failed=1
    problems=$(jq -r --arg s "$source" '.results[] | select(.source == $s and (.ok | not)) | "- `\(.set)` \(.label): \(.problems | join("; "))"' "$results" | head -c 3000)
    excerpt=$(head -c 2000 "$log")
    body=$(printf 'The weekly source check failed for %s (%s).\n\n%s\n\nLog excerpt:\n\n```\n%s\n```\n\nSee docs/SOURCES.md for what each source fetches. This issue closes itself when the check is green again.\n' \
      "$source" "$run_url" "$problems" "$excerpt")
    if [ -n "$number" ]; then
      gh issue comment "$number" --repo "$repo" --body "$body"
    else
      gh issue create --repo "$repo" --title "$title" --label "area: sources" --body "$body"
    fi
  elif [ -n "$number" ]; then
    gh issue comment "$number" --repo "$repo" --body "Green again in $run_url, closing."
    gh issue close "$number" --repo "$repo"
  fi
done < <(jq -r '.results[].source' "$results" | sort -u)
exit "$failed"
