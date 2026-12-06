#!/usr/bin/env bash
# Rebuilds the LOCAL development database with the demo data used for the portfolio recordings.
# It wipes the local database (migrate:fresh). Never point it at a shared or production database.
# Usage: ADMIN_PASSWORD=... scripts/portfolio-media/reseed-demo.sh
set -euo pipefail
if [ -z "${ADMIN_PASSWORD:-}" ]; then
  echo "usage: ADMIN_PASSWORD=<local admin password> reseed-demo.sh" >&2
  exit 2
fi
cd "$(dirname "$0")/../.."

if [ "$(docker compose exec -T php printenv APP_ENV)" != "local" ]; then
  echo "refusing: the php container is not APP_ENV=local" >&2
  exit 1
fi

docker compose exec -T php php artisan migrate:fresh --seed --force --no-ansi >/dev/null
cp scripts/portfolio-media/demo-data.php api/storage/app/portfolio-demo-data.php
trap 'rm -f api/storage/app/portfolio-demo-data.php' EXIT
docker compose exec -T -e ADMIN_PASSWORD="$ADMIN_PASSWORD" php php artisan tinker --no-ansi --execute '
require storage_path("app/portfolio-demo-data.php");
$admin = App\Models\User::first();
$admin->password = Hash::make(getenv("ADMIN_PASSWORD"));
$admin->save();
echo "admin=" . $admin->email . PHP_EOL;'
