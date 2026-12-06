#!/bin/sh
# Smoke test of the built image: start it next to the source simulator and check health, migration
# of an old folder, a download, the list, the protections, a delete, that nothing serves as root and
# that a folder of another owner works. Two runs:
#   1. UID=4242 GID=4343 from the environment, the volume at /downloads (the mount of earlier
#      versions), an old-format folder owned by that user
#   2. docker run --user 5151:5151 (no root at all), the volume at /data
#   tools/container-smoke.sh IMAGE
set -eu
image=$1
root=$(realpath "$(dirname "$0")/..")
net=studstash-smoke
base=http://127.0.0.1:8090
data=""
# the folder is owned by another uid than the runner's: remove it from inside a container
wipe() {
  [ -z "$data" ] || docker run --rm -v "$(dirname "$data"):/p" alpine rm -rf "/p/$(basename "$data")" >/dev/null 2>&1 || true
  data=""
}
cleanup() {
  docker rm -f studstash-smoke-app studstash-smoke-sim >/dev/null 2>&1 || true
  docker network rm "$net" >/dev/null 2>&1 || true
  wipe
}
trap cleanup EXIT
fail() { echo "FAIL: $*"; docker logs studstash-smoke-app 2>&1 | tail -40; exit 1; }

docker network create "$net" >/dev/null
docker run -d --name studstash-smoke-sim --network "$net" -v "$root/tools/source-sim:/sim:ro" \
  php:8.2-cli php -S 0.0.0.0:8080 /sim/router.php >/dev/null

# start_app MOUNT_POINT UID GID [docker options...]: a fresh data folder owned by UID:GID with a
# folder of the earliest version (only a PDF), then the container; waits for the health check
start_app() {
  mount=$1; uid=$2; gid=$3; shift 3
  docker rm -f studstash-smoke-app >/dev/null 2>&1 || true
  wipe
  data=$(mktemp -d)
  mkdir -p "$data/31099"
  printf '%%PDF-1.4\n' > "$data/31099/6308552.pdf"
  docker run --rm -v "$data:/d" alpine sh -c "chown -R $uid:$gid /d && chmod 755 /d /d/31099"
  docker run -d --name studstash-smoke-app --network "$net" -p 127.0.0.1:8090:80 \
    -e STUDSTASH_LEGO_BASE_URL=http://studstash-smoke-sim:8080 \
    -e STUDSTASH_SOURCES_ARCHIVE_ORG_BASE_URL=http://studstash-smoke-sim:8080 -e STUDSTASH_HTTP_DELAY_MS=0 \
    -v "$data:$mount" "$@" "$image" >/dev/null
  for _ in $(seq 1 60); do
    curl -fsS "$base/api.php?action=health" >/dev/null 2>&1 && break
    sleep 1
  done
  curl -fsS "$base/api.php?action=health" | grep '"ok":true' >/dev/null || fail "health"
  echo "ok   health ($mount, uid $uid)"
}

# checks that hold for both runs; $1 = the uid everything must run and write as
checks() {
  uid=$1
  test -f "$data/sets/lego/31099/set.txt" || fail "old folder not migrated"
  test -f "$data/config.json" || fail "config.json not written"
  docker logs studstash-smoke-app 2>&1 | grep '31099 -> sets/lego/31099' >/dev/null || fail "migration not in docker logs"
  echo "ok   migration of an old folder"
  # #117: a tag group with umlauts (its file name was made with iconv, which the image does not have)
  out=$(curl -sS -X POST -H 'X-Studstash: 1' -b 'studstash_mode=advanced' --data-urlencode 'name=Räume' "$base/api.php?action=tag_group_add")
  echo "$out" | grep '"ok":true' >/dev/null || fail "tag group: $out"
  echo "ok   tag group"
  # every PHP function the code calls exists in the image (BrickLink XML import: SimpleXML)
  docker exec studstash-smoke-app php -r 'exit(function_exists("simplexml_load_string") && function_exists("libxml_use_internal_errors") && function_exists("mb_strtolower") ? 0 : 1);' || fail "PHP extensions"
  echo "ok   PHP extensions"

  # list: the migrated set is on the page
  curl -fsS "$base/" | grep 'data-id="lego/31099"' >/dev/null || fail "migrated set not on the page"
  echo "ok   list"

  code=$(curl -s -o /tmp/smoke-download.json -w '%{http_code}' -X POST -H 'X-Studstash: 1' -d set_id=10002 "$base/api.php?action=download")
  [ "$code" = 200 ] || fail "download returned $code: $(cat /tmp/smoke-download.json)"
  test -f "$data/sets/lego/10002/6000011.pdf" || fail "downloaded PDF missing"
  curl -fsS "$base/downloads/sets/lego/10002/6000011.pdf" | grep '%PDF' >/dev/null || fail "PDF not served"
  docker exec studstash-smoke-app grep -q "\[lego/10002\] completed" /var/log/studstash/studstash.log || fail "download not in the log"
  curl -fsS "$base/" | grep 'data-id="lego/10002"' >/dev/null || fail "downloaded set not on the page"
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
  # simple mode (the default, #14) refuses deleting; advanced mode (no admin PIN set) allows it
  code=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-Studstash: 1' -d set_id=10002 "$base/api.php?action=delete")
  [ "$code" = 403 ] || fail "delete in simple mode returned $code"
  code=$(curl -s -o /dev/null -w '%{http_code}' -X POST -H 'X-Studstash: 1' -b studstash_mode=advanced -d set_id=10002 "$base/api.php?action=delete")
  [ "$code" = 200 ] || fail "delete returned $code"
  test ! -e "$data/sets/lego/10002" || fail "set folder still there"
  echo "ok   delete"

  # non-root: every process but the init (PID 1) runs as the user, lighttpd and php-cgi included
  procs=$(docker exec -u "$uid" studstash-smoke-app sh -c 'for d in /proc/[0-9]*; do
    echo "${d#/proc/} $(awk "/^Uid:/{print \$2}" "$d/status") $(cat "$d/comm")"; done')
  echo "$procs" | grep -q ' lighttpd$' || fail "lighttpd is not running: $procs"
  echo "$procs" | grep -q ' php-cgi83$' || fail "php-cgi is not running: $procs"
  bad=$(echo "$procs" | awk -v uid="$uid" '$1 != 1 && $2 != uid')
  [ -z "$bad" ] || fail "processes not running as uid $uid: $bad"
  echo "ok   lighttpd and php-cgi run as uid $uid, not as root"

  owner=$(stat -c %u "$data/sets/lego/31099/set.txt")
  [ "$owner" = "$uid" ] || fail "files are owned by $owner, not by UID $uid"
  # the folder had no write access for others: the new files belong to the user, nothing is world-writable
  [ "$(stat -c %u "$data/config.json")" = "$uid" ] || fail "config.json is not owned by uid $uid"
  echo "ok   files belong to uid $uid"

  docker exec -u "$uid" studstash-smoke-app touch /var/www/html/x 2>/dev/null && fail "the web process can change the code" || true
  echo "ok   code is read-only for the web user"
}

echo "== UID/GID from the environment, volume at /downloads"
start_app /downloads 4242 4343 -e UID=4242 -e GID=4343
checks 4242

echo "== docker run --user, volume at /data"
start_app /data 5151 5151 --user 5151:5151
checks 5151
