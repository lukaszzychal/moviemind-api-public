#!/usr/bin/env bash
# Deploys the images of one commit to the VPS and rolls back when the API does not come up.
# Usage: deploy-vps.sh <full commit sha>
# On the server this script is installed as ~/bin/moviemind-deploy and is the forced command
# of the CI deploy key, so the sha arrives in SSH_ORIGINAL_COMMAND (see docs/deployment/VPS.md).
set -euo pipefail

sha=${1:-${SSH_ORIGINAL_COMMAND:-}}
if [[ ! $sha =~ ^[0-9a-f]{40}$ ]]; then
  echo "usage: deploy-vps.sh <full 40-character commit sha>" >&2
  exit 2
fi

APP_DIR=${APP_DIR:-/srv/apps/moviemind}
BACKUP_DIR=${BACKUP_DIR:-/var/backups/moviemind}
HEALTH_URL=${HEALTH_URL:-https://moviemind-api.lukaszzychal.dev/api/v1/health}
HEALTH_TRIES=${HEALTH_TRIES:-40}
HEALTH_DELAY=${HEALTH_DELAY:-5}

cd "$APP_DIR"
export COMPOSE_ENV_FILES=api/.env
compose() { docker compose -f compose.vps.yml "$@"; }

exec 9>"${TMPDIR:-/tmp}/moviemind-deploy.lock"
flock -n 9 || { echo "another deployment is running" >&2; exit 1; }

image_tag() { sed -n 's/^IMAGE_TAG=//p' api/.env | tail -1; }

set_image_tag() {
  if grep -q '^IMAGE_TAG=' api/.env; then
    sed -i "s/^IMAGE_TAG=.*/IMAGE_TAG=$1/" api/.env
  else
    printf '\nIMAGE_TAG=%s\n' "$1" >> api/.env
  fi
}

# Both containers healthy and the public endpoint reaching the database.
# /health answers 503 when an optional integration (e.g. OpenAI) is degraded, so the HTTP code is not enough.
healthy() {
  local service status db
  for _ in $(seq 1 "$HEALTH_TRIES"); do
    status=ok
    for service in php mcp; do
      [ "$(docker inspect -f '{{.State.Health.Status}}' "$(compose ps -q "$service")" 2>/dev/null)" = healthy ] || status=waiting
    done
    if [ "$status" = ok ]; then
      db=$(curl -s --max-time 10 "$HEALTH_URL" | jq -r '.checks.database.status // empty' 2>/dev/null || true)
      [ "$db" = ok ] && return 0
    fi
    sleep "$HEALTH_DELAY"
  done
  return 1
}

start() {
  set_image_tag "$1"
  compose pull -q php mcp
  compose up -d php mcp
}

previous_tag=$(image_tag)
previous_tag=${previous_tag:-staging}
previous_commit=$(git rev-parse HEAD)
target_tag="sha-$sha"
echo "Deploying $target_tag (running: $previous_tag, $previous_commit)"

# Migrations run when the new container starts; a fresh dump makes them reversible by hand.
./scripts/backup-db.sh compose.vps.yml "$BACKUP_DIR" 14

git fetch -q --depth 1 origin "$sha"
git reset -q --hard "$sha"

if start "$target_tag" && healthy; then
  echo "Deployed $target_tag"
  exit 0
fi

echo "Deployment of $target_tag failed, rolling back to $previous_tag" >&2
git reset -q --hard "$previous_commit"
start "$previous_tag" || true
if healthy; then
  echo "Rolled back to $previous_tag. Database migrations of $target_tag are not undone." >&2
else
  echo "Rollback to $previous_tag is not healthy either: check the server now." >&2
fi
exit 1
