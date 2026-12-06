#!/bin/sh
# Runs a command in the development container (PHP + pcov, lighttpd, Composer, Node, Playwright).
#   tools/dev.sh composer install && tools/dev.sh npm ci
#   tools/dev.sh composer coverage
#   tools/dev.sh npm test
set -e
root=$(realpath "$(dirname "$0")/..")
docker build -q -t studstash-dev "$root/tools/dev" >/dev/null
exec env MSYS_NO_PATHCONV=1 docker run --rm -t -v "$root:/work" -w /work \
  -e HOME=/tmp -e npm_config_cache=/tmp/npm -e COMPOSER_HOME=/tmp/composer \
  studstash-dev "$@"
