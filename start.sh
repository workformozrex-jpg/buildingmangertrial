#!/usr/bin/env bash
# Start The Corporate Canvas on this computer (Linux / macOS). Needs Docker.
set -e
cd "$(dirname "$0")"

if ! docker info >/dev/null 2>&1; then
  echo "Docker is not running. Start Docker (Docker Desktop on Mac) and try again."; exit 1
fi

if [ ! -f .env ]; then
  cp .env.example .env
  rnd() { LC_ALL=C tr -dc 'A-Za-z0-9' </dev/urandom | head -c 24; }
  sed -i.bak "s/^DB_PASSWORD=.*/DB_PASSWORD=$(rnd)/; s/^DB_ROOT_PASSWORD=.*/DB_ROOT_PASSWORD=$(rnd)/" .env && rm -f .env.bak
  echo "Created .env with new database passwords. Edit it later for email and the office address."
fi

echo "Building and starting (the first time downloads and builds everything: 5-15 minutes)..."
docker compose up -d --build

PORT=$(grep -E '^WEB_PORT=' .env | cut -d= -f2); PORT=${PORT:-8080}
printf "Waiting for the app"
for i in $(seq 1 90); do
  if curl -fs "http://localhost:$PORT/up" >/dev/null 2>&1; then echo " ready."; break; fi
  printf "."; sleep 3
done

IP=$( (hostname -I 2>/dev/null || ipconfig getifaddr en0 2>/dev/null) | awk '{print $1}')
cat <<MSG

  The Corporate Canvas is running.
    On this computer:        http://localhost:$PORT
    From office computers:   http://${IP:-<this-computer-IP>}:$PORT
    Test emails (Mailpit):   http://localhost:8025

  First sign-in: admin@example.com / password  (you will be asked to choose a new password)
  Stop: docker compose stop     Back up: ./backup.sh
MSG
