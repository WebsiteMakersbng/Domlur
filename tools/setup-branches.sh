#!/usr/bin/env bash
# One-time: create one dev/<project> branch per project from origin/main and push them.
set -euo pipefail
git fetch origin
for b in dev/renthub360 dev/pg360 dev/myhomeentry; do
  if git rev-parse --verify "origin/$b" >/dev/null 2>&1; then
    echo "exists: $b"
  else
    git push origin "origin/main:refs/heads/$b" && echo "created: $b"
  fi
done
