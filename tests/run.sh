#!/usr/bin/env bash
# Run from any directory. Keep all API files and test data outside the checkout.
set -euo pipefail
root=$(cd "$(dirname "$0")/.." && pwd)
cd "$root"
mode=${1:-all}
case "$mode" in
  all|api|web|live) ;;
  *) echo 'Usage: bash tests/run.sh [all|api|web|live]' >&2; exit 2 ;;
esac
mkdir -p test-results
tmp=$(mktemp -d)
container=''
cleanup() {
  if [[ -n "$container" ]]; then docker rm -fv "$container" >/dev/null || true; fi
  rm -rf -- "$tmp"
}
trap cleanup EXIT
trap 'exit 130' INT TERM

if [[ "$mode" != api ]]; then
  unset BM_API_DIR
  (cd frontend && npm ci --no-audit --no-fund && VITE_API_URL=/api npm run build)
  if [[ -z "${PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH:-}" ]]; then
    flags=(--only-shell)
    if [[ "${GITHUB_ACTIONS:-}" == true ]]; then flags+=(--with-deps); fi
    (cd frontend && npx playwright install "${flags[@]}" chromium)
  fi
  if [[ "$mode" != live ]]; then
    (cd frontend && node --test --test-reporter=spec --test-reporter-destination=stdout \
      --test-reporter=junit --test-reporter-destination=../test-results/unit.xml tests/unit/*.test.js)
    (cd frontend && npm run test:browser)
  fi
  if [[ "$mode" == web ]]; then exit 0; fi
fi

# Same skeleton and overlay strategy as docker/app/Dockerfile. Use test-only locks.
api="$tmp/api"
composer create-project laravel/laravel "$api" 11.6.1 --prefer-dist --no-interaction --no-install --no-scripts --quiet
cp tests/api/composer.{json,lock} "$api/"
(cd "$api" && composer install --prefer-dist --no-interaction --no-progress --no-scripts --quiet)
for dir in app config database/migrations database/seeders public/images resources routes; do
  mkdir -p "$api/$dir"
  cp -R "backend/$dir/." "$api/$dir/"
done
cp backend/bootstrap/app.php "$api/bootstrap/"
cp "$api"/vendor/laravel/sanctum/database/migrations/*create_personal_access_tokens_table.php "$api/database/migrations/"
rm -f "$api"/tests/{Feature,Unit}/ExampleTest.php
cp -R tests/api/{Unit,Feature,TestCase.php} "$api/tests/"
cp tests/api/phpunit.xml "$api/"

# A random host port and a container without any bind mounts or persistent volumes.
port=${BM_TEST_PORT:-}
if [[ -z "$port" ]]; then
  case "${BM_TEST_ENGINE:-mysql}" in
    mysql) image=mysql:8.0 ;;
    mysql84) image=mysql:8.4 ;;
    mariadb) image=mariadb:11.8 ;;
    *) echo 'Expected BM_TEST_ENGINE=mysql, mysql84 or mariadb.' >&2; exit 2 ;;
  esac
  container=$(docker run --rm -d -p 127.0.0.1::3306 -e MYSQL_RANDOM_ROOT_PASSWORD=yes \
    -e MYSQL_DATABASE=building_manager_test -e MYSQL_USER=bm_test -e MYSQL_PASSWORD=bm_test "$image")
  port=$(docker port "$container" 3306/tcp | cut -d: -f2)
fi
[[ "$port" =~ ^[1-9][0-9]{3,4}$ && "$port" -ge 1024 && "$port" != 3306 && "$port" -le 65535 ]] || {
  echo "Expected a dedicated test port (1024–65535, excluding 3306)." >&2; exit 2;
}

# Ignore local app secrets, DB_URL, socket settings, cached config and SMTP settings.
isolated=(env -i "PATH=$PATH" "HOME=$HOME" "PHPRC=${PHPRC:-}" "LD_LIBRARY_PATH=${LD_LIBRARY_PATH:-}"
  "TMPDIR=$tmp" APP_ENV=testing APP_DEBUG=false APP_TIMEZONE=Asia/Kolkata APP_URL=http://127.0.0.1:18081
  APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
  DB_CONNECTION=mysql DB_HOST=127.0.0.1 "DB_PORT=$port" DB_DATABASE=building_manager_test
  DB_USERNAME=bm_test DB_PASSWORD=bm_test MAIL_MAILER=array CACHE_STORE=array
  SESSION_DRIVER=array QUEUE_CONNECTION=sync BCRYPT_ROUNDS=4 LOG_CHANNEL=single)
cd "$api"
"${isolated[@]}" php "$root/tests/check-database.php"
"${isolated[@]}" php artisan package:discover --quiet
"${isolated[@]}" php artisan migrate --no-interaction
if [[ "$mode" != live ]]; then
  "${isolated[@]}" php vendor/bin/phpunit --log-junit "$root/test-results/phpunit.xml" "${@:2}"
fi
if [[ "$mode" != api ]]; then
  "${isolated[@]}" php artisan db:seed --no-interaction
  cd "$root/frontend"
  "${isolated[@]}" "BM_API_DIR=$api" "PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH=${PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH:-}" \
    "PLAYWRIGHT_BROWSERS_PATH=${PLAYWRIGHT_BROWSERS_PATH:-}" node node_modules/@playwright/test/cli.js test --config playwright.live.config.js
fi
