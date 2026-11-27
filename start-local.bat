@echo off
rem ============================================================
rem  CONNEX - local development server (Windows)
rem  Double-click this file, or run:  start-local.bat [port]
rem  Needs PHP 8.1+ in PATH (https://windows.php.net/download)
rem ============================================================
setlocal
cd /d "%~dp0"

set PORT=%1
if "%PORT%"=="" set PORT=8000

where php >nul 2>nul
if errorlevel 1 (
    echo [!] PHP wurde nicht gefunden. Installiere PHP 8.1+ z. B. mit:
    echo     winget install PHP.PHP.8.4
    echo     und den Microsoft Visual C++ Redistributable: winget install Microsoft.VCRedist.2015+.x64
    pause
    exit /b 1
)

rem Find PHP's ext folder so extensions load even with an empty php.ini
for /f "delims=" %%i in ('where php') do set "PHPEXE=%%i" & goto :found
:found
for %%i in ("%PHPEXE%") do set "PHPDIR=%%~dpi"
set "EXTDIR=%PHPDIR%ext"

set ARGS=-d extension_dir="%EXTDIR%" -d extension=sqlite3 -d extension=mbstring -d extension=fileinfo -d extension=gd -d extension=exif -d extension=openssl -d upload_max_filesize=16M -d post_max_size=48M -d display_errors=1

if not exist ".env" (
    >.env  echo APP_DEBUG=1
    >>.env echo DB_DRIVER=sqlite
    >>.env echo APP_URL=http://localhost:%PORT%
    echo [i] .env fuer lokale Entwicklung erstellt.
)
if not exist "web\data" mkdir "web\data"

echo.
echo   CONNEX laeuft auf  http://localhost:%PORT%
echo   Das erste registrierte Konto wird Admin.
echo   Beenden mit Strg+C
echo.
if not "%NO_BROWSER%"=="1" start "" "http://localhost:%PORT%"
php %ARGS% -S localhost:%PORT% -t web router.php
