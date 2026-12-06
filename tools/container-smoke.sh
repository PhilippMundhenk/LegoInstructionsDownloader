#!/bin/sh
# Smoke test of the built image: start it with an old download folder, next to the source
# simulator, and check health, migration, a download, the page and a delete.
#   tools/container-smoke.sh IMAGE
set -eu
image=$1
root=$(realpath "$(dirname "$0")/..")
net=studstash-smoke
data=$(mktemp -d)
cleanup() {
  docker rm -f studstash-smoke-app studstash-smoke-sim >/dev/null 2>&1 || true
  docker network rm "$net" >/dev/null 2>&1 || true
  docker run --rm -v "$data:/d" alpine rm -rf /d/sets /d/locks /d/31099 >/dev/null 2>&1 || true
  rm -rf "$data"
}
trap cleanup EXIT
fail() { echo "FAIL: $*"; docker logs studstash-smoke-app 2>&1 | tail -40; exit 1; }

# a folder of the earliest version (only a PDF), owned by the user the container runs as
mkdir -p "$data/31099"
printf '%%PDF-1.4\n' > "$data/31099/6308552.pdf"

docker network create "$net" >/dev/null
docker run -d --name studstash-smoke-sim --network "$net" -v "$root/tools/source-sim:/sim:ro" \
  php:8.2-cli php -S 0.0.0.0:8080 /sim/router.php >/dev/null
docker run -d --name studstash-smoke-app --network "$net" -p 127.0.0.1:8090:80 \
  -e UID="$(id -u)" -e GID="$(id -g)" -e STUDSTASH_LEGO_BASE_URL=http://studstash-smoke-sim:8080 \
  -e STUDSTASH_SOURCES_ARCHIVE_ORG_BASE_URL=http://studstash-smoke-sim:8080 -e STUDSTASH_HTTP_DELAY_MS=0 \
  -v "$data:/downloads" "$image" >/dev/null

base=http://127.0.0.1:8090
for _ in $(seq 1 60); do
  curl -fsS "$base/api.php?action=health" >/dev/null 2>&1 && break
  sleep 1
done
curl -fsS "$base/api.php?action=health" | grep '"ok":true' >/dev/null || fail "health"
echo "ok   health"

test -f "$data/sets/lego/31099/set.txt" || fail "old folder not migrated"
test -f "$data/config.json" || fail "config.json not written"
docker logs studstash-smoke-app 2>&1 | grep '31099 -> sets/lego/31099' >/dev/null || fail "migration not in docker logs"
echo "ok   migration"

page=$(curl -fsS "$base/")
echo "$page" | grep 'data-id="lego/31099"' >/dev/null || fail "migrated set not on the page"
echo "ok   page"

code=$(curl -s -o /tmp/smoke-download.json -w '%{http_code}' -X POST -H 'X-Studstash: 1' -d set_id=10002 "$base/api.php?action=download")
[ "$code" = 200 ] || fail "download returned $code: $(cat /tmp/smoke-download.json)"
test -f "$data/sets/lego/10002/6000011.pdf" || fail "downloaded PDF missing"
curl -fsS "$base/downloads/sets/lego/10002/6000011.pdf" | grep '%PDF' >/dev/null || fail "PDF not served"
docker exec studstash-smoke-app grep -q "\[lego/10002\] completed" /var/log/lego.log || fail "download not in the log"
echo "ok   download from the simulator"

# lego.com has no page for 6081: the download falls back to archive.org and records it
code=$(curl -s -o /tmp/smoke-fallback.json -w '%{http_code}' -X POST -H 'X-Studstash: 1' -d set_id=6081 "$base/api.php?action=download")
[ "$code" = 200 ] || fail "fallback download returned $code: $(cat /tmp/smoke-fallback.json)"
grep -q '^source: archive.org$' "$data/sets/lego/6081/set.txt" || fail "source not recorded as archive.org"
echo "ok   fallback to archive.org"

code=$(curl -s -o /dev/null -w '%{http_code}' "$base/downloads/config.json")
[ "$code" = 403 ] || fail "config.json is served ($code)"
code=$(curl -s -o /dev/null -w '%{http_code}' -X POST -d set_id=10002 "$base/api.php?action=delete")
[ "$code" = 403 ] || fail "delete without header returned $code"
code=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-Studstash: 1' -d set_id=10002 "$base/api.php?action=delete")
[ "$code" = 200 ] || fail "delete returned $code"
test ! -e "$data/sets/lego/10002" || fail "set folder still there"
echo "ok   delete"

owner=$(stat -c %u "$data/sets/lego/31099/set.txt")
[ "$owner" = "$(id -u)" ] || fail "files are owned by $owner, not by UID $(id -u)"
echo "ok   files belong to UID"
