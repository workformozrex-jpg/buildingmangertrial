@echo off
rem Restore a backup made by backup.bat:  restore.bat backups\2026-12-08_1900
rem Replaces the current database and uploaded files.
cd /d "%~dp0"
if "%~1"=="" ( echo Usage: restore.bat backups\^<folder^> & exit /b 1 )
set DIR=%~1
set /p OK=This replaces ALL current data with the backup in %DIR%. Type YES to continue: 
if not "%OK%"=="YES" ( echo Cancelled. & exit /b 1 )
docker compose up -d db app
docker compose exec -T db sh -c "exec mysql -u root -p$MYSQL_ROOT_PASSWORD $MYSQL_DATABASE" < "%DIR%\database.sql"
docker compose exec -T app sh -c "rm -rf /var/www/api/storage/app && tar xzf - -C /var/www/api && chown -R www-data:www-data /var/www/api/storage" < "%DIR%\files.tar.gz"
docker compose restart app scheduler web
echo Restored from %DIR%.
pause
