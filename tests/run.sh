#!/bin/sh
# Runs the tests against a real Craft site in a container. Needs only Docker.
#   tests/run.sh 8.5 5.12.8          PHP and Craft
#   tests/run.sh 8.5 5.12.8 5.7.11   with Craft Commerce too
#   tests/run.sh 8.5 style           code style and static analysis
set -eu
cd "$(dirname "$0")/.."
php=${1:-8.5}
image="craft-nevue-tests:$php"
docker build -q --build-arg "PHP=$php" -t "$image" tests > /dev/null
exec docker run --rm -v "$PWD":/plugin:ro "$image" sh /plugin/tests/inside.sh "${2:-^5.0}" "${3:-}"
