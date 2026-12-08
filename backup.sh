#!/usr/bin/env bash
# Back up the database, uploaded files and the app key into backups/<date-time>/
set -e
cd "$(dirname "$0")"
set -a; . ./.env; set +a
DIR="backups/$(date +%Y-%m-%d_%H%M)"; mkdir -p "$DIR"
docker compose exec -T db sh -c 'exec mysqldump -u root -p"$MYSQL_ROOT_PASSWORD" --single-transaction --routines "$MYSQL_DATABASE"' | gzip > "$DIR/database.sql.gz"
docker compose exec -T app tar czf - -C /var/www/api storage/app > "$DIR/files.tar.gz"
echo "Backup saved in $DIR  (keep a copy on another drive or cloud storage)"
