#!/usr/bin/env bash
# Bilder des Handbuchs neu aufnehmen. Siehe README.md.   run.sh [Namen der Bilder …]
set -euo pipefail
cd "$(dirname "$0")/../.."
. scripts/handbook-shots/env.sh
[ -f public/build/manifest.json ] && [ -f public/build-admin/manifest.json ] || { echo "Erst bauen: npm run build"; exit 1; }
stop() { [ -n "${SERVER:-}" ] && kill "$SERVER" 2>/dev/null; bash scripts/handbook-shots/db.sh stop; }
trap stop EXIT
node scripts/handbook-shots/levels.mjs
bash scripts/handbook-shots/db.sh start
rm -rf "$HANDBOOK_RUN/files" && mkdir -p "$HANDBOOK_RUN/files"
php scripts/handbook-shots/config.php
php scripts/handbook-shots/migrate.php
php scripts/handbook-shots/seed.php
(cd public && PHP_CLI_SERVER_WORKERS=4 exec php -d upload_max_filesize=64M -d post_max_size=64M -S "127.0.0.1:$HANDBOOK_PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php >"$HANDBOOK_RUN/server.log" 2>&1) &
SERVER=$!
sleep 2
node scripts/handbook-shots/shots.mjs "$@"
