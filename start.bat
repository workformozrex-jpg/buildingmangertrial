@echo off
rem Start The Corporate Canvas on this Windows computer. Needs Docker Desktop.
cd /d "%~dp0"

docker info >nul 2>&1
if errorlevel 1 (
  echo Docker Desktop is not running. Open Docker Desktop, wait until it says "Running", then run this again.
  pause
  exit /b 1
)

if not exist .env (
  powershell -NoProfile -Command "$r={-join ((48..57)+(65..90)+(97..122) | Get-Random -Count 24 | ForEach-Object {[char]$_})}; (Get-Content .env.example) -replace '^DB_PASSWORD=.*', ('DB_PASSWORD=' + (& $r)) -replace '^DB_ROOT_PASSWORD=.*', ('DB_ROOT_PASSWORD=' + (& $r)) | Set-Content .env"
  echo Created .env with new database passwords. Edit it later for email and the office address.
)

echo Building and starting (the first time downloads and builds everything: 5-15 minutes)...
docker compose up -d --build
if errorlevel 1 ( pause & exit /b 1 )

set PORT=8080
for /f "tokens=2 delims==" %%a in ('findstr /b "WEB_PORT=" .env') do set PORT=%%a

echo Waiting for the app...
powershell -NoProfile -Command "for($i=0;$i -lt 90;$i++){ try { Invoke-WebRequest -UseBasicParsing -TimeoutSec 3 http://localhost:%PORT%/up | Out-Null; exit 0 } catch { Start-Sleep 3 } }; exit 1"

for /f "tokens=2 delims=:" %%a in ('ipconfig ^| findstr /c:"IPv4"') do (set IP=%%a & goto gotip)
:gotip
echo.
echo   The Corporate Canvas is running.
echo     On this computer:        http://localhost:%PORT%
echo     From office computers:   http://%IP: =%:%PORT%
echo     Test emails (Mailpit):   http://localhost:8025
echo.
echo   First sign-in: admin@example.com / password  (you will be asked to choose a new password)
echo   Stop: docker compose stop     Back up: backup.bat
start http://localhost:%PORT%
pause
