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
for pkg in lighttpd php83-cgi php83-curl php83-mbstring php83-ctype php83-zlib php83-simplexml php83-gd su-exec tini tzdata; do
    if grep -qw -- "$pkg" "$DF"; then
        ok "Dockerfile installs $pkg"
    else
        bad "Dockerfile does NOT install $pkg"
    fi
done

# Every folder the runtime needs must be COPY'd into the image: public/ is the
# document root, src/ and bin/ sit next to it (public/*.php require ../src).
for dir in public src bin; do
    if grep -qE "^COPY\s+$dir/\s+$dir/" "$DF"; then
        ok "Dockerfile copies $dir/"
    else
        bad "Dockerfile does NOT copy $dir/"
    fi
done
if grep -qE 'cp -r public /out/html' "$DF" && grep -qE 'COPY --from=build /out/ /var/www/' "$DF" \
   && grep -qF 'server.document-root = "/var/www/html"' "$ROOT/docker/lighttpd.conf"; then
    ok "public/ is the lighttpd document root"
else
    bad "public/ is not the document root /var/www/html/"
fi
if grep -qE '^COPY\s+start\.sh' "$DF"; then
    ok "Dockerfile copies start.sh"
else
    bad "Dockerfile does NOT copy start.sh"
fi
if grep -qF 'config\.json|locks/' "$ROOT/docker/lighttpd.conf"; then
    ok "config.json and locks/ in the data folder are not served"
else
    bad "config.json or locks/ would be served under /downloads/"
fi

if grep -qE 'alias.url = \( "/downloads/"' "$ROOT/docker/lighttpd.conf"; then
    ok "the data folder is served under /downloads/"
else
    bad "lighttpd.conf does NOT serve the data folder under /downloads/"
fi
if grep -vE '^\s*#' "$ROOT/docker/lighttpd.conf" | grep -q 'bin-copy-environment'; then
    bad "php-cgi gets a list of environment variables: the STUDSTASH_* settings would not reach the app"
else
    ok "php-cgi gets the whole environment"
fi
if grep -q 'upload_max_filesize = 100M' "$ROOT/docker/studstash.ini" && grep -qE 'studstash\.ini' "$DF"; then
    ok "uploads of 100 MB are allowed"
else
    bad "the PHP upload limit is not set"
fi
if grep -qE '^FROM (alpine|--platform=\$BUILDPLATFORM alpine)' "$DF" && ! grep -qE '^FROM (python|php|debian|ubuntu)' "$DF"; then
    ok "slim base image"
else
    bad "the image is not based on Alpine"
fi
if [ "$(grep -c '^FROM ' "$DF")" -ge 2 ]; then ok "multi-stage build"; else bad "single-stage build"; fi
if grep -qE '^ENTRYPOINT .*start\.sh' "$DF" && grep -q 'su-exec' "$ROOT/start.sh"; then
    ok "the web server runs as a non-root user (su-exec in start.sh)"
else
    bad "no privilege drop"
fi

# start.sh must be executable AND must be the container entrypoint.
if grep -qE 'chmod[^#]+start\.sh' "$DF" && [ -x "$ROOT/start.sh" ]; then
    ok "start.sh is made executable"
else
    bad "start.sh is not chmod'd in Dockerfile"
fi
if grep -qE '(CMD|ENTRYPOINT)[^#]*start\.sh' "$DF"; then
    ok "start.sh is the container entrypoint"
else
    bad "start.sh is not the container entrypoint"
fi


# Healthcheck guards against silent boot failures in compose.
if grep -q HEALTHCHECK "$DF"; then
    ok "HEALTHCHECK is defined"
else
    bad "HEALTHCHECK is missing"
fi

echo
echo "$PASS passed, $FAIL failed"
exit $(( FAIL == 0 ? 0 : 1 ))
