#!/usr/bin/env bash
# Whizzonby production setup, step 1 (non-destructive). Run on the server as ubuntu, after
# cloning the repository to /var/www/whizzonby and uploading the website bundle to /tmp:
#   MAIL_FROM=<sender address> bash /var/www/whizzonby/release/server-setup.sh
# Leaves the current whizzonby.com (/var/www/sports) untouched. Safe to re-run: existing
# .env, database and secrets are kept.
set -euo pipefail

: "${MAIL_FROM:?Set MAIL_FROM to the address emails are sent from, e.g. MAIL_FROM=you@yourdomain bash /var/www/whizzonby/release/server-setup.sh}"
APP=/var/www/whizzonby
BACKEND=$APP/apps/backend
WEB=$APP/web-dist   # pre-built Next.js bundle (not in git); apps/web holds the source
REPO=https://github.com/whizzonby/Whizzonby-V2.git
DB_NAME=whizzonby
DB_USER=whizzonby

echo "== 1. Code from GitHub, website bundle from /tmp"
if [ -d "$APP/.git" ]; then
  git -C "$APP" pull --ff-only
else
  git clone "$REPO" "$APP"
fi
[ -f /tmp/whizzonby-web.tar.gz ] || { echo "Upload whizzonby-web.tar.gz to /tmp first"; exit 1; }
rm -rf "$WEB.new" && mkdir -p "$WEB.new"
tar -xzf /tmp/whizzonby-web.tar.gz -C "$WEB.new"
# pnpm keeps shared runtime packages (e.g. @swc/helpers) in a hidden folder; make them resolvable.
cp -rn "$WEB.new/node_modules/.pnpm/node_modules/." "$WEB.new/node_modules/" 2>/dev/null || true
rm -rf "$WEB.old"; [ -d "$WEB" ] && mv "$WEB" "$WEB.old"; mv "$WEB.new" "$WEB"

echo "== 2. PostgreSQL database (own login, separate from the other apps)"
if ! sudo -u postgres psql -tAc "select 1 from pg_roles where rolname='$DB_USER'" | grep -q 1; then
  DB_PASS=$(openssl rand -hex 24)
  sudo -u postgres psql -v ON_ERROR_STOP=1 -q -c "CREATE ROLE $DB_USER LOGIN PASSWORD '$DB_PASS';"
  sudo -u postgres psql -v ON_ERROR_STOP=1 -q -c "CREATE DATABASE $DB_NAME OWNER $DB_USER;"
  echo "   created role and database"
else
  DB_PASS=""
  echo "   role exists: keeping it"
fi

echo "== 3. Backend .env (secrets generated here, never printed)"
if [ ! -f "$BACKEND/.env" ]; then
  [ -n "$DB_PASS" ] || { echo "Role existed but there is no .env: set DB_PASSWORD by hand"; exit 1; }
  INTERNAL=$(openssl rand -hex 32)
  REVALIDATE=$(openssl rand -hex 32)
  cat > "$BACKEND/.env" <<EOF
APP_NAME=Whizzonby
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://whizzonby.com
APP_TIMEZONE=UTC
APP_LOCALE=en
APP_FALLBACK_LOCALE=en
FRONTEND_URL=https://whizzonby.com
ADMIN_PATH=admin
ADMIN_REQUIRE_MFA=true
TRUSTED_PROXIES=127.0.0.1

LOG_CHANNEL=daily
LOG_LEVEL=warning
LOG_DAILY_DAYS=14

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=$DB_NAME
DB_USERNAME=$DB_USER
DB_PASSWORD=$DB_PASS

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
CACHE_STORE=database
QUEUE_CONNECTION=database
FILESYSTEM_DISK=local

# Email: not verified yet (SES pending), so messages are written to the log, not sent.
MAIL_MAILER=log
MAIL_FROM_ADDRESS=$MAIL_FROM
MAIL_FROM_NAME=Whizzonby
ENQUIRY_SEND_ACKNOWLEDGEMENT=false
MARKETING_SENDING_ENABLED=false

# No malware scanner yet: uploads stay quarantined until a person reviews them.
FILE_SCANNER=none

ANALYTICS_ENABLED=true

INTERNAL_API_TOKEN=$INTERNAL
FRONTEND_INTERNAL_URL=http://127.0.0.1:3300
FRONTEND_REVALIDATE_SECRET=$REVALIDATE
EOF
  chmod 640 "$BACKEND/.env"
  echo "   written"
else
  echo "   exists: keeping it"
fi
INTERNAL=$(grep '^INTERNAL_API_TOKEN=' "$BACKEND/.env" | cut -d= -f2-)
REVALIDATE=$(grep '^FRONTEND_REVALIDATE_SECRET=' "$BACKEND/.env" | cut -d= -f2-)

echo "== 4. PHP dependencies (production only)"
cd "$BACKEND"
composer install --no-dev --optimize-autoloader --no-interaction --no-progress
grep -q '^APP_KEY=base64' .env || php artisan key:generate --force

echo "== 5. Storage permissions (Apache runs as www-data, workers as ubuntu)"
command -v setfacl >/dev/null || sudo apt-get install -y -qq acl
mkdir -p storage/app/private storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
sudo setfacl -R -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
sudo setfacl -R -d -m u:www-data:rwX -m u:ubuntu:rwX storage bootstrap/cache
sudo chgrp www-data .env && sudo chmod 640 .env

echo "== 6. Database schema and content seeders (no development data)"
php artisan migrate --force
php artisan db:seed --force
php artisan db:seed --class=ContentSeeder --force
php artisan db:seed --class=PortfolioSeeder --force
php artisan storage:link || true
php artisan filament:assets
php artisan optimize

echo "== 7. Image processing for the website (Linux build of sharp)"
mkdir -p "$APP/sharp" && cd "$APP/sharp"
[ -f package.json ] || npm init -y >/dev/null
npm install --no-audit --no-fund sharp@0.35.6 >/dev/null

echo "== 8. Website process config (PM2)"
cat > "$APP/ecosystem.config.cjs" <<EOF
module.exports = {
  apps: [
    {
      name: "whizzonby-web",
      cwd: "$WEB",
      script: "server.js",
      env: {
        NODE_ENV: "production", PORT: "3300", HOSTNAME: "127.0.0.1",
        SITE_ENV: "production", SITE_URL: "https://whizzonby.com", SITE_INDEXABLE: "true",
        API_INTERNAL_URL: "http://127.0.0.1:8300",
        INTERNAL_API_TOKEN: "$INTERNAL", REVALIDATE_SECRET: "$REVALIDATE",
        NEXT_SHARP_PATH: "$APP/sharp/node_modules/sharp",
      },
      max_memory_restart: "400M",
    },
    {
      name: "whizzonby-queue",
      cwd: "$BACKEND",
      script: "artisan",
      interpreter: "php",
      args: "queue:work database --sleep=3 --tries=3 --timeout=120 --max-time=3600",
      max_memory_restart: "200M",
    },
  ],
};
EOF
chmod 600 "$APP/ecosystem.config.cjs"

echo "== 9. Internal-only Laravel endpoint for the website (127.0.0.1:8300)"
sudo cp "$APP/release/whizzonby-internal.conf" /etc/apache2/sites-available/whizzonby-internal.conf
sudo a2ensite -q whizzonby-internal
sudo apachectl configtest
sudo systemctl reload apache2

echo "== 10. Start the website and queue worker"
cd "$APP"
pm2 startOrReload ecosystem.config.cjs
pm2 save

echo "== 11. Scheduler (cron, every minute)"
( crontab -l 2>/dev/null | grep -v 'whizzonby/apps/backend' ; echo "* * * * * cd $BACKEND && php artisan schedule:run >> /dev/null 2>&1" ) | crontab -

echo "== 12. Checks"
sleep 4
curl -s -o /dev/null -w "Laravel API (internal):  %{http_code}\n" http://127.0.0.1:8300/api/v1/health
curl -s -o /dev/null -w "Website (internal):      %{http_code}\n" http://127.0.0.1:3300/
pm2 ls | grep whizzonby
echo
echo "Step 1 done. whizzonby.com still shows the old site. Next: create the admin account."
