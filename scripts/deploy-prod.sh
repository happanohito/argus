#!/usr/bin/env bash
set -euo pipefail

project_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$project_dir"

exec 9>>/run/lock/argus-production-deploy.lock
if ! flock -n 9; then
  printf '%s\n' 'Could not acquire the argus production lock. Check for an active deployment before retrying.' >&2
  exit 1
fi

metadata_url='http://metadata.google.internal/computeMetadata/v1'
project_id="${ARGUS_GCP_PROJECT_ID:-}"
if [[ -z "$project_id" ]]; then
  project_id="$(curl -fsS -H 'Metadata-Flavor: Google' "$metadata_url/project/project-id")"
fi

token_url="$metadata_url/instance/service-accounts/default/token"
vm_token="$(curl -fsS -H 'Metadata-Flavor: Google' \
  "$token_url?enforce_scopes=true&scopes=https://www.googleapis.com/auth/cloud-platform" |
  python3 -c 'import json, sys; print(json.load(sys.stdin)["access_token"])')"

read_secret() {
  CLOUDSDK_AUTH_ACCESS_TOKEN="$vm_token" gcloud secrets versions access "$2" \
    --project="$project_id" --secret="$1"
}

APP_KEY="$(read_secret argus-prod-app-key "${ARGUS_APP_KEY_VERSION:-1}")"
DB_PASSWORD="$(read_secret argus-prod-db-password "${ARGUS_DB_PASSWORD_VERSION:-1}")"
unset vm_token

if [[ -z "$APP_KEY" || -z "$DB_PASSWORD" ]]; then
  printf '%s\n' 'APP_KEY and DB_PASSWORD must both have values in Secret Manager.' >&2
  exit 1
fi
export APP_KEY DB_PASSWORD

compose=(docker compose -f compose.prod.yaml)
if (( $# > 0 )); then
  exec "${compose[@]}" "$@"
fi

"${compose[@]}" build app web
"${compose[@]}" up -d --wait db
"${compose[@]}" run --rm -T app php artisan migrate --force
"${compose[@]}" up -d --no-build --wait app web scheduler monitoring-worker
"${compose[@]}" exec -T web nginx -s reload
"${compose[@]}" exec -T app php artisan optimize

web_host='happanohito.tokyo'
if ! status="$(curl --fail --silent --show-error --location --max-redirs 1 \
  --proto-redir '=https' --noproxy '*' \
  --resolve "$web_host:80:127.0.0.1" --resolve "$web_host:443:127.0.0.1" \
  --retry 5 --retry-delay 2 --retry-connrefused --max-time 5 \
  --output /dev/null --write-out '%{http_code}' "http://$web_host/up")" || [[ "$status" != 200 ]]; then
  printf 'argus HTTP health check failed (status: %s).\n' "${status:-unavailable}" >&2
  exit 1
fi

if ! docker builder prune -af --filter "until=168h"; then
  printf '%s\n' 'Warning: Failed to prune Docker build cache.' >&2
fi
