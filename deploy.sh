#!/usr/bin/env bash
set -euo pipefail

APP_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
TARGET="${1:-${DEPLOY_REF:-}}"

cd "$APP_DIR"

if [ -z "$TARGET" ]; then
    echo "Usage: ./deploy.sh <commit-hash-or-tag>"
    echo "Example: ./deploy.sh 2ff2fd0"
    exit 1
fi

if [ ! -d .git ]; then
    echo "Deploy stopped: $APP_DIR is not a git repository."
    echo "Set up git deploy on the server first, then run this script again."
    exit 1
fi

HAS_HEAD=0
if git rev-parse --verify HEAD >/dev/null 2>&1; then
    HAS_HEAD=1
fi

if [ "$HAS_HEAD" = "1" ]; then
    if ! git diff --quiet || ! git diff --cached --quiet; then
        echo "Deploy stopped: working tree has local changes."
        git status --short
        exit 1
    fi
elif [ "${FIRST_GIT_DEPLOY:-0}" != "1" ]; then
    echo "Deploy stopped: this repository has no checked out commit yet."
    echo "Run the first deploy explicitly: FIRST_GIT_DEPLOY=1 ./deploy.sh <commit-hash-or-tag>"
    exit 1
fi

PREVIOUS_COMMIT="$(git rev-parse --short HEAD 2>/dev/null || true)"

echo "Fetch git refs"
git fetch --all --tags --prune

COMMIT="$(git rev-parse --verify "$TARGET^{commit}")"
echo "Deploy commit: $COMMIT"
if [ -n "$PREVIOUS_COMMIT" ]; then
    echo "Previous commit: $PREVIOUS_COMMIT"
fi

CURRENT_LOCK_HASH=""
if [ -f composer.lock ]; then
    CURRENT_LOCK_HASH="$(sha256sum composer.lock | awk '{print $1}')"
fi
TARGET_LOCK_HASH="$(git show "$COMMIT:composer.lock" | sha256sum | awk '{print $1}')"

INSTALL_DEPENDENCIES=0
if [ ! -f vendor/autoload.php ] || [ "$CURRENT_LOCK_HASH" != "$TARGET_LOCK_HASH" ]; then
    if [ "${RUN_COMPOSER:-0}" != "1" ]; then
        echo "Deploy stopped before reset: Composer dependencies differ or vendor is missing."
        echo "Run with RUN_COMPOSER=1 to check Composer 2.2+ and target PHP requirements first."
        exit 1
    fi

    INSTALL_DEPENDENCIES=1
fi

if [ "$INSTALL_DEPENDENCIES" = "1" ]; then
    if [ -z "${COMPOSER_BIN:-}" ]; then
        if command -v composer2 >/dev/null 2>&1; then
            COMPOSER_BIN="composer2"
        else
            COMPOSER_BIN="composer"
        fi
    fi

    if ! COMPOSER_PATH="$(command -v -- "$COMPOSER_BIN")"; then
        echo "Deploy stopped before reset: Composer executable not found: $COMPOSER_BIN"
        echo "Install Composer 2.2+ or set COMPOSER_BIN to its executable path."
        exit 1
    fi
    COMPOSER_BIN="$COMPOSER_PATH"

    if ! COMPOSER_VERSION="$("$COMPOSER_BIN" --version --no-ansi 2>&1)"; then
        echo "Deploy stopped before reset: cannot run $COMPOSER_BIN --version."
        exit 1
    fi

    if [[ "$COMPOSER_VERSION" =~ Composer[[:space:]]version[[:space:]]([0-9]+)\.([0-9]+)\.([0-9]+) ]]; then
        COMPOSER_MAJOR="${BASH_REMATCH[1]}"
        COMPOSER_MINOR="${BASH_REMATCH[2]}"
        COMPOSER_RELEASE="${BASH_REMATCH[1]}.${BASH_REMATCH[2]}.${BASH_REMATCH[3]}"
    else
        echo "Deploy stopped before reset: cannot identify Composer version."
        exit 1
    fi

    if (( COMPOSER_MAJOR != 2 || COMPOSER_MINOR < 2 )); then
        echo "Deploy stopped before reset: Composer 2.2+ is required; found $COMPOSER_RELEASE."
        exit 1
    fi
    echo "Use Composer $COMPOSER_RELEASE: $COMPOSER_BIN"

    COMPOSER_PREFLIGHT_DIR="$(mktemp -d "${TMPDIR:-/tmp}/kit-deploy-composer.XXXXXX")"
    trap 'rm -rf -- "$COMPOSER_PREFLIGHT_DIR"' EXIT
    git show "$COMMIT:composer.json" > "$COMPOSER_PREFLIGHT_DIR/composer.json"
    git show "$COMMIT:composer.lock" > "$COMPOSER_PREFLIGHT_DIR/composer.lock"

    echo "Check PHP platform requirements from target composer.lock"
    if ! "$COMPOSER_BIN" --no-ansi --no-interaction --no-plugins --no-scripts \
        --working-dir="$COMPOSER_PREFLIGHT_DIR" check-platform-reqs --lock --no-dev; then
        echo "Deploy stopped before reset: target PHP platform requirements are not met."
        exit 1
    fi
fi

git reset --hard "$COMMIT"

if [ "$INSTALL_DEPENDENCIES" = "1" ]; then
    echo "Install PHP dependencies"
    "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction
else
    echo "Skip Composer: composer.lock is unchanged and vendor is present"
fi

if [ ! -f public/build/manifest.json ]; then
    echo "Deploy stopped: frontend assets are missing."
    echo "Run npm ci && npm run build locally, commit public/build, then deploy again."
    exit 1
fi

if [ ! -L public/storage ]; then
    echo "Create storage symlink"
    php artisan storage:link
fi

if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    echo "Run migrations"
    php artisan migrate --force
else
    echo "Skip migrations. Run with RUN_MIGRATIONS=1 when the deploy includes DB migrations."
fi

echo "Clear and warm Laravel cache"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "Deploy completed"
