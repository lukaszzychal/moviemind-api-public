#!/usr/bin/env bash
# Prepares the LOCAL demo data for the public site recordings: a "public" plan for the demo key,
# real AI descriptions for TV series and shows, and no Polish description on The Dark Knight yet.
# Run after reseed-demo.sh. Generation goes through the local API and OpenAI (a fraction of a cent).
# Usage: scripts/portfolio-media/prepare-site-demo.sh
set -euo pipefail
cd "$(dirname "$0")/../.."
api=http://localhost:8000/api/v1

if [ "$(docker compose exec -T php printenv APP_ENV)" != "local" ]; then
  echo "refusing: the php container is not APP_ENV=local" >&2
  exit 1
fi

cp scripts/portfolio-media/site-demo-data.php api/storage/app/portfolio-site-demo-data.php
trap 'rm -f api/storage/app/portfolio-site-demo-data.php' EXIT
docker compose exec -T php php artisan tinker --no-ansi --execute 'require storage_path("app/portfolio-site-demo-data.php");'
docker compose exec -T php php artisan cache:clear --no-ansi >/dev/null

# The key stays in this variable and is never printed.
key=$(curl -fsS "$api/demo" | python3 -c 'import sys, json; print(json.load(sys.stdin)["demo"]["api_key"])')
generate() {
  curl -fsS -o /dev/null -X POST "$api/generate" -H 'Content-Type: application/json' -H 'Accept: application/json' \
    -H "X-API-Key: $key" -d "{\"entity_type\":\"$1\",\"slug\":\"$2\",\"locale\":\"en-US\",\"context_tag\":\"modern\"}"
  echo "queued $2"
}
for slug in $(curl -fsS "$api/tv-series?per_page=50" | python3 -c 'import sys, json; print(" ".join(i["slug"] for i in json.load(sys.stdin)["data"]))'); do generate TV_SERIES "$slug"; done
for slug in $(curl -fsS "$api/tv-shows?per_page=50" | python3 -c 'import sys, json; print(" ".join(i["slug"] for i in json.load(sys.stdin)["data"]))'); do generate TV_SHOW "$slug"; done
echo "Horizon is generating the descriptions; give it about a minute before recording."
