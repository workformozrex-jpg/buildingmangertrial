@echo off
rem Back up the database, uploaded files and the app key into backups\<date-time>\
cd /d "%~dp0"
for /f %%a in ('powershell -NoProfile -Command "Get-Date -Format yyyy-MM-dd_HHmm"') do set STAMP=%%a
set DIR=backups\%STAMP%
mkdir "%DIR%" 2>nul
docker compose exec -T db sh -c "exec mysqldump -u root -p$MYSQL_ROOT_PASSWORD --single-transaction --routines $MYSQL_DATABASE" > "%DIR%\database.sql"
docker compose exec -T app tar czf - -C /var/www/api storage/app > "%DIR%\files.tar.gz"
echo Backup saved in %DIR%  (keep a copy on another drive or cloud storage)
pause
