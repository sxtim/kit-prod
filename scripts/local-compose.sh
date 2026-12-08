#!/usr/bin/env bash
set -euo pipefail
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_SOURCE="${APP_SOURCE:-$PROJECT_DIR}"
export APP_SOURCE

if [ ! -f "$APP_SOURCE/.env.local-docker" ]; then
    echo "Local configuration missing: $APP_SOURCE/.env.local-docker"
    echo "Create it with LOCAL_APP_KEY, LOCAL_DB_PASSWORD and LOCAL_DB_ROOT_PASSWORD."
    exit 1
fi

exec docker compose --project-directory "$PROJECT_DIR" \
    --env-file "$APP_SOURCE/.env.local-docker" \
    -f "$PROJECT_DIR/docker-compose.local.yml" "$@"
