#!/usr/bin/env bash
# One-time, READ-ONLY: copy the code of a server folder into this repo so git matches what is running.
# Usage: bash tools/baseline-from-server.sh /opt/renthub360-app property-portal/rentx
# Never copies .env, uploads, backups (*.bak*), logs, node_modules or .git. Review `git status` before committing.
set -euo pipefail
REMOTE_DIR="${1:?remote dir, e.g. /opt/renthub360-app}"
LOCAL_DIR="${2:?local dir, e.g. property-portal/rentx}"
KEY="${SSH_KEY:-$HOME/.ssh/renthub360_bluehost_deploy}"
HOST="${SERVER_HOST:-root@129.121.141.7}"

mkdir -p "$LOCAL_DIR"
ssh -i "$KEY" "$HOST" "cd '$REMOTE_DIR' && tar czf - \
  --exclude='.env' --exclude='.env.*' --exclude='*.bak*' --exclude='*.log' \
  --exclude='uploads' --exclude='node_modules' --exclude='.git' --exclude='*.sql' ." \
  | tar xzf - -C "$LOCAL_DIR"

echo "Copied. Secret scan (anything listed here must be removed or moved to .env before commit):"
grep -rIlE "(authkey|secret|password|api[_-]?key|private[_-]?key)[\"' ]*[:=]" "$LOCAL_DIR" || echo "none found"
