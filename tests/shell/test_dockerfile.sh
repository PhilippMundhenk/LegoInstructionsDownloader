#!/bin/bash
# Cheap static checks on the Dockerfile. The class of bug guarded here is
# "I added a feature that uses extension X but forgot to install it" — the
# container builds fine, runs, then 500s on the first request.
#
# Most recent case: index.php uses mb_strtolower for the search-data lowercasing
# but php-mbstring wasn't in the apt list, so the index threw a fatal at runtime.
set -uo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
DF="$ROOT/Dockerfile"

PASS=0; FAIL=0
ok()  { PASS=$((PASS+1)); printf '  \033[32mok\033[0m   %s\n' "$*"; }
bad() { FAIL=$((FAIL+1)); printf '  \033[31mFAIL\033[0m %s\n' "$*"; }

echo "static checks on $DF"

# Required apt packages. Dockerfile uses backslash continuations so each pkg
# sits on its own line — match the word, not a one-line install command.
for pkg in lighttpd php-cgi php-cli php-curl php-mbstring curl tzdata; do
    if grep -qw -- "$pkg" "$DF"; then
        ok "Dockerfile installs $pkg"
    else
        bad "Dockerfile does NOT install $pkg"
    fi
done

# Every folder the runtime needs must be COPY'd into the image: public/ is the
# document root, src/ and bin/ sit next to it (public/*.php require ../src).
for dir in public src bin; do
    if grep -qE "^COPY\s+$dir/\s+/var/www/" "$DF"; then
        ok "Dockerfile copies $dir/"
    else
        bad "Dockerfile does NOT copy $dir/"
    fi
done
if grep -qE '^COPY\s+public/\s+/var/www/html/' "$DF"; then
    ok "public/ is the lighttpd document root"
else
    bad "public/ is not copied to /var/www/html/"
fi
if grep -qE '^COPY\s+start\.sh' "$DF"; then
    ok "Dockerfile copies start.sh"
else
    bad "Dockerfile does NOT copy start.sh"
fi
if grep -qF 'config\.json|locks/' "$DF"; then
    ok "config.json and locks/ in the data folder are not served"
else
    bad "config.json or locks/ would be served under /downloads/"
fi

if grep -qE 'ln -s /downloads' "$DF"; then
    ok "Dockerfile creates /downloads symlink under docroot"
else
    bad "Dockerfile does NOT create /downloads symlink"
fi

# start.sh must be executable AND must be the container entrypoint.
if grep -qE 'chmod[^#]+start\.sh' "$DF"; then
    ok "start.sh is made executable"
else
    bad "start.sh is not chmod'd in Dockerfile"
fi
if grep -qE '(CMD|ENTRYPOINT)[^#]*start\.sh' "$DF"; then
    ok "start.sh is the container entrypoint"
else
    bad "start.sh is not the container entrypoint"
fi

# Fallback env vars read by src/Config.php and start.sh. The ENV block spans multiple
# lines via backslash continuation — match on the assignment, not the ENV
# keyword on the same line.
for var in LEGO_LOG_FILE DOWNLOADS_DIR; do
    if grep -qE "^\s*$var=" "$DF"; then
        ok "ENV $var is set"
    else
        bad "ENV $var is not set"
    fi
done

# Healthcheck guards against silent boot failures in compose.
if grep -q HEALTHCHECK "$DF"; then
    ok "HEALTHCHECK is defined"
else
    bad "HEALTHCHECK is missing"
fi

echo
echo "$PASS passed, $FAIL failed"
exit $(( FAIL == 0 ? 0 : 1 ))
