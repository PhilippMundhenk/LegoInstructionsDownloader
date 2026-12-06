#!/bin/bash
# Static invariants for start.sh (the container entry point). The behaviour itself is tested by
# tools/container-smoke.sh against the built image; these guard the mistakes that are visible in
# the script alone.
set -uo pipefail
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
START="$ROOT/start.sh"

PASS=0; FAIL=0
ok()   { PASS=$((PASS+1)); printf '  \033[32mok\033[0m   %s\n' "$*"; }
bad()  { FAIL=$((FAIL+1)); printf '  \033[31mFAIL\033[0m %s\n' "$*"; }
check() { if grep -qE -- "$2" "$START"; then ok "$1"; else bad "$1"; fi; }

echo "static checks on $START"

# 1. UID and GID come from the container environment and the process drops root before it serves.
check "UID env is read with printenv" '^\s*USER_UID="\$\(printenv UID'
check "GID env is read with printenv" '^\s*USER_GID="\$\(printenv GID'
check "root is dropped with su-exec before lighttpd starts" 'exec su-exec "\$USER_UID:\$USER_GID"'
check "UID 0 is refused" 'USER_UID" = 0'

# 2. The data folder: new name, old name, the old /downloads mount, then /data.
check "STUDSTASH_DATA_DIR wins" 'STUDSTASH_DATA_DIR:-'
check "DOWNLOADS_DIR is still accepted" 'DOWNLOADS_DIR:-'
check "a volume at /downloads is still used" '/downloads'
check "the resolved folder is exported for lighttpd and PHP" 'export STUDSTASH_DATA_DIR='
check "LEGO_LOG_FILE is still accepted" 'LEGO_LOG_FILE'

# 3. migrate.php output must reach docker stdout: either tee near the call, or tail starts first.
migrate_line=$(grep -nE 'migrate\.php' "$START" | grep -v '^[0-9]*:#' | head -1 | cut -d: -f1)
if [[ -n "$migrate_line" ]] && awk -v s=$((migrate_line - 2)) -v e=$((migrate_line + 3)) 'NR>=s && NR<=e' "$START" | grep -q '\btee\b'; then
    ok "migrate.php output tees to stdout (visible in docker logs)"
else
    bad "migrate.php output does not reach docker logs"
fi
check "the logs are forwarded to docker logs" 'tail -n 0 -F'
check "lighttpd runs in the foreground as the last command" '^exec lighttpd -D'

echo
echo "$PASS passed, $FAIL failed"
exit $(( FAIL == 0 ? 0 : 1 ))
