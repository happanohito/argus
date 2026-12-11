#!/usr/bin/env bash
set -Eeuo pipefail

web_container="$(docker ps -q \
  --filter "label=com.docker.compose.project=${COMPOSE_PROJECT_NAME:-argus}" \
  --filter 'label=com.docker.compose.service=web' \
  --filter 'label=com.docker.compose.oneoff=False')"

if [[ -z "$web_container" || "$web_container" == *$'\n'* ]]; then
  printf '%s\n' 'Expected exactly one running argus web container.' >&2
  exit 1
fi

docker exec "$web_container" nginx -t
docker exec "$web_container" nginx -s reload
