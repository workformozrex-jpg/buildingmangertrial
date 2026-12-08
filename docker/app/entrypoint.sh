#!/bin/sh
# Starts the API (default) or the scheduler ("schedule").
# The API container also: creates the app key once, runs migrations, and seeds an empty database.
set -e
cd /var/www/api
as_web() { setpriv --reuid=www-data --regid=www-data --init-groups -- "$@"; }

# App key: kept in the storage volume so it survives rebuilds. Needed to read encrypted ID numbers -- back it up.
KEYFILE=storage/app/.app_key
if [ -z "$APP_KEY" ]; then
  if [ "$1" = "php-fpm" ]; then
    [ -s "$KEYFILE" ] || { echo "base64:$(head -c 32 /dev/urandom | base64)" > "$KEYFILE"; echo "Created a new app key."; }
  else
    i=0; while [ ! -s "$KEYFILE" ] && [ $i -lt 120 ]; do sleep 2; i=$((i+2)); done
  fi
  APP_KEY="$(cat "$KEYFILE")"; export APP_KEY
fi
chown -R www-data:www-data storage bootstrap/cache

# Wait for MySQL
i=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }' 2>/dev/null; do
  i=$((i+1)); [ $i -gt 60 ] && { echo "MySQL is not reachable."; exit 1; }
  echo "Waiting for MySQL..."; sleep 3
done

if [ "$1" = "php-fpm" ]; then
  as_web php artisan migrate --force
  USERS=$(php -r '$p = new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306).";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); echo (int) $p->query("SELECT COUNT(*) FROM users")->fetchColumn();')
  if [ "$USERS" = "0" ]; then
    echo "Empty database: creating the first logins and sample data."
    as_web php artisan db:seed --force
  fi
  as_web php artisan route:cache || true
  as_web php artisan view:cache || true
  exec "$@"
fi

if [ "$1" = "schedule" ]; then
  # Give the API container time to finish migrations.
  sleep 20
  echo "Scheduler running (daily invoices at 06:00, reminders at 06:30, $APP_TIMEZONE)."
  exec setpriv --reuid=www-data --regid=www-data --init-groups -- php artisan schedule:work
fi

exec "$@"
