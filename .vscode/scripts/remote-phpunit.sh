#!/bin/bash
# Sync the working tree to the remote CiviCRM buildkit container and run PHPUnit there.
# Usage: remote-phpunit.sh [phpunit arguments...]
# Mirrors the workflow of the Claude skill "run-remote-test".
set -euo pipefail

SSH_HOST="${ITEMMANAGER_SSH_HOST:-nasmaster@192.168.4.35}"
LXC="/share/CACHEDEV1_DATA/.qpkg/container-station/bin/lxc"
CONTAINER="civiBot"
REMOTE_DIR="/root/.openclaw/workspace/org.stadtlandbeides.itemmanager"
PATH_EXPORT='export PATH=/root/.composer/vendor/bin:/root/civicrm-buildkit/bin:$PATH'

cd "$(dirname "$0")/../.."

# Tracked and untracked (not ignored) files that exist, without IDE folders.
FILE_LIST="$(mktemp)"
trap 'rm -f "$FILE_LIST"' EXIT
git ls-files -c -o --exclude-standard | grep -v -E '^\.(idea|vscode)/' | while IFS= read -r f; do
  [ -f "$f" ] && printf '%s\n' "$f"
done > "$FILE_LIST"

echo "Syncing $(wc -l < "$FILE_LIST" | tr -d ' ') files to $CONTAINER ..."
COPYFILE_DISABLE=1 tar cf - -T "$FILE_LIST" | \
  ssh "$SSH_HOST" "$LXC exec $CONTAINER -- bash -c 'cd $REMOTE_DIR && tar xf -'"

ARGS=""
for a in "$@"; do
  ARGS="$ARGS $(printf '%q' "$a")"
done

echo "Running phpunit -c phpunit.xml.dist$ARGS"
ssh "$SSH_HOST" "$LXC exec $CONTAINER -- bash -c '$PATH_EXPORT && cd $REMOTE_DIR && phpunit -c phpunit.xml.dist$ARGS 2>&1'"
