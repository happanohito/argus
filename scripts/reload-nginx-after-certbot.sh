#!/usr/bin/env bash
set -Eeuo pipefail

script_path="$(readlink -f "${BASH_SOURCE[0]}")"
project_dir="$(cd "$(dirname "$script_path")/.." && pwd)"

docker compose -f "$project_dir/compose.prod.yaml" exec -T web nginx -t
docker compose -f "$project_dir/compose.prod.yaml" exec -T web nginx -s reload
