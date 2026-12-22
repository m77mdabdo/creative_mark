#!/usr/bin/env bash
# Runs on the Hostinger server for every deploy (called by .github/workflows/deploy.yml).
# Unpacks a release next to the previous ones, links the shared .env, storage and uploads, installs PHP
# dependencies, migrates, warms the caches and only then switches `current`, so visitors never see a half-deployed
# site. The last three releases are kept for a quick rollback: ln -sfn releases/<older> current
# (three, not more: each release carries its own vendor folder, about 52,000 files, and the plan allows 600,000).
set -euo pipefail

APP="${APP_DIR:-$HOME/apps/creativemark}"
ARCHIVE="$1"
SHA="${2:-manual}"
RELEASE="$APP/releases/$(date +%Y%m%d%H%M%S)-${SHA:0:12}"

mkdir -p "$RELEASE"
tar -xzf "$ARCHIVE" -C "$RELEASE"
rm -f "$ARCHIVE"

ln -sfn "$APP/shared/.env" "$RELEASE/.env"
rm -rf "$RELEASE/storage" && ln -sfn "$APP/shared/storage" "$RELEASE/storage"
# Images uploaded in the dashboard live outside the releases (photography shipped with the site comes with the code).
rm -rf "$RELEASE/public/media/uploads" && ln -sfn "$APP/shared/media-uploads" "$RELEASE/public/media/uploads"

# Sessions and cache live in files on the shared storage, not in the database: shared hosting allows only about 20
# database connections at the same moment, and visitors' page views should need none (App\Content\ContentCache).
ENV_FILE="$(readlink -f "$APP/shared/.env")"
mkdir -p "$APP/shared/storage/framework/sessions" "$APP/shared/storage/framework/cache/data"
if grep -qE '^(SESSION_DRIVER|CACHE_STORE)=database' "$ENV_FILE"; then
  cp "$ENV_FILE" "$ENV_FILE.bak-$(date +%Y%m%d%H%M%S)"
  sed -i -E 's/^SESSION_DRIVER=database/SESSION_DRIVER=file/; s/^CACHE_STORE=database/CACHE_STORE=file/' "$ENV_FILE"
fi

cd "$RELEASE"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --no-progress
php artisan migrate --force --database=mariadb_migrate
php artisan optimize

# Atomic switch: the web server follows the symlink to the new release.
ln -sfn "$RELEASE" "$APP/current.next" && mv -Tf "$APP/current.next" "$APP/current"

cd "$APP/releases" && ls -1dt */ | tail -n +4 | xargs -r rm -rf
echo "Deployed $RELEASE"
