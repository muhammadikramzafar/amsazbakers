#!/bin/bash
# Runs on the HostGator server via .cpanel.yml, from the cPanel clone of the
# `production` branch (already built by GitHub Actions: vendor/ and build/ included).
#
# Persistent data lives OUTSIDE the docroot in $SHARED and is symlinked in:
#   $SHARED/.env       production environment (never in git)
#   $SHARED/storage/   Laravel storage (logs, sessions, cache, views, uploads)
# First run migrates the docroot's existing .env and storage/ into $SHARED.
# Optional: touch $SHARED/AUTO_MIGRATE to run `php artisan migrate --force` on deploy.
set -euo pipefail

SRC="$(pwd)"
DEPLOYPATH=/home2/hxexlrte/public_html/website_07ffb681
SHARED=/home2/hxexlrte/amsazsweets_shared

PHP=""
for p in /opt/cpanel/ea-php85/root/usr/bin/php /opt/cpanel/ea-php84/root/usr/bin/php /usr/local/bin/php; do
  if [ -x "$p" ]; then PHP="$p"; break; fi
done
[ -n "$PHP" ] || PHP="$(command -v php)"
echo "Using PHP: $PHP ($("$PHP" -r 'echo PHP_VERSION;'))"

# 1. Shared, persistent data (one-time migration from the old docroot layout)
mkdir -p "$SHARED"
if [ ! -f "$SHARED/.env" ] && [ -f "$DEPLOYPATH/.env" ] && [ ! -L "$DEPLOYPATH/.env" ]; then
  cp -p "$DEPLOYPATH/.env" "$SHARED/.env"; echo "Migrated .env into $SHARED"
fi
if [ ! -d "$SHARED/storage" ] && [ -d "$DEPLOYPATH/storage" ] && [ ! -L "$DEPLOYPATH/storage" ]; then
  cp -a "$DEPLOYPATH/storage" "$SHARED/storage"; echo "Migrated storage/ into $SHARED"
fi
mkdir -p "$SHARED/storage/app/public" "$SHARED/storage/framework/cache/data" \
         "$SHARED/storage/framework/sessions" "$SHARED/storage/framework/views" \
         "$SHARED/storage/logs"
if [ ! -f "$SHARED/.env" ]; then
  echo "ERROR: $SHARED/.env is missing. Create it (see .env.example) and redeploy." >&2
  exit 1
fi
chmod 600 "$SHARED/.env"
# Never run production with debug on.
sed -i -e 's/^APP_ENV=.*/APP_ENV=production/' -e 's/^APP_DEBUG=.*/APP_DEBUG=false/' "$SHARED/.env"

# 2. Maintenance mode while files change (if an app is already there)
if [ -f "$DEPLOYPATH/artisan" ] && [ -f "$DEPLOYPATH/vendor/autoload.php" ]; then
  (cd "$DEPLOYPATH" && "$PHP" artisan down --retry=15) || true
fi
trap '(cd "$DEPLOYPATH" && "$PHP" artisan up) || true' EXIT

# 3. Keep any cPanel-generated PHP handler block from the current .htaccess
HANDLER=""
if [ -f "$DEPLOYPATH/.htaccess" ]; then
  HANDLER="$(sed -n '/# php -- BEGIN cPanel-generated handler/,/# php -- END cPanel-generated handler/p' "$DEPLOYPATH/.htaccess")"
fi

# 4. Sync code. No --delete: server-only files are left alone.
mkdir -p "$DEPLOYPATH"
/bin/rsync -rlt \
  --exclude='.git' --exclude='/.cpanel.yml' \
  --exclude='/.env' --exclude='/storage' --exclude='/public/storage' \
  --exclude='/.well-known' --exclude='/cgi-bin' --exclude='/error_log' \
  --exclude='/.user.ini' --exclude='/php.ini' \
  "$SRC"/ "$DEPLOYPATH"/

if [ -n "$HANDLER" ]; then
  printf '\n%s\n' "$HANDLER" >> "$DEPLOYPATH/.htaccess"
fi

# 5. Link shared data into the release
link() { # target linkpath
  if [ -e "$2" ] && [ ! -L "$2" ]; then
    mv "$2" "$2.pre-deploy.$(date +%Y%m%d%H%M%S)"
  fi
  ln -sfn "$1" "$2"
}
link "$SHARED/.env"     "$DEPLOYPATH/.env"
link "$SHARED/storage"  "$DEPLOYPATH/storage"
# Old copies moved aside by link() must not stay web-reachable
chmod 000 "$DEPLOYPATH"/.env.pre-deploy.* 2>/dev/null || true

# 6. Laravel housekeeping (non-fatal: the app may be waiting on DB credentials)
cd "$DEPLOYPATH"
warn() { echo "WARNING: '$*' failed (check $SHARED/.env / database)"; }
# Drop bootstrap caches synced from older releases (they can list dev-only providers)
rm -f bootstrap/cache/packages.php bootstrap/cache/services.php bootstrap/cache/config.php bootstrap/cache/routes-*.php bootstrap/cache/events.php
"$PHP" artisan package:discover || warn package:discover
if ! grep -qE '^APP_KEY=.+' .env; then "$PHP" artisan key:generate --force || warn key:generate; fi
"$PHP" artisan optimize:clear || warn optimize:clear
if [ -f "$SHARED/AUTO_MIGRATE" ]; then "$PHP" artisan migrate --force || warn migrate; fi
"$PHP" artisan config:cache || warn config:cache
"$PHP" artisan route:cache || "$PHP" artisan route:clear || true
"$PHP" artisan view:cache || warn view:cache
"$PHP" artisan event:cache || true

echo "Deployed revision $(cat REVISION 2>/dev/null || echo unknown) to $DEPLOYPATH"
