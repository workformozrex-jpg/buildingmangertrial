#!/usr/bin/env bash
# Restore a backup made by backup.sh:  ./restore.sh backups/2026-12-08_1900
# Replaces the current database and uploaded files.
set -e
cd "$(dirname "$0")"
DIR="${1:?Usage: ./restore.sh backups/<folder>}"
read -r -p "This replaces ALL current data with the backup in $DIR. Type YES to continue: " ok
[ "$ok" = "YES" ] || { echo "Cancelled."; exit 1; }
docker compose up -d db app
if [ -f "$DIR/database.sql.gz" ]; then SQL="gunzip -c $DIR/database.sql.gz"; else SQL="cat $DIR/database.sql"; fi
$SQL | docker compose exec -T db sh -c 'exec mysql -u root -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"'
docker compose exec -T app sh -c 'rm -rf /var/www/api/storage/app && tar xzf - -C /var/www/api && chown -R www-data:www-data /var/www/api/storage'< "$DIR/files.tar.gz"
docker compose restart app scheduler web
echo "Restored from $DIR."
