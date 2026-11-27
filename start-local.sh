#!/usr/bin/env bash
# CONNEX — local development server (macOS / Linux)
#   ./start-local.sh [port]
# Needs PHP 8.1+ with the sqlite3 (or pdo_sqlite) extension:
#   macOS:  brew install php
#   Debian: sudo apt install php-cli php-sqlite3 php-mbstring
set -euo pipefail
cd "$(dirname "$0")"
PORT="${1:-8000}"

command -v php >/dev/null || { echo "PHP wurde nicht gefunden (siehe Kommentar oben)."; exit 1; }
php -r 'exit(PHP_VERSION_ID >= 80100 ? 0 : 1);' || { echo "CONNEX braucht PHP 8.1 oder neuer."; exit 1; }
php -r 'exit(class_exists("SQLite3") || in_array("sqlite", PDO::getAvailableDrivers()) ? 0 : 1);' \
    || { echo "SQLite-Erweiterung fehlt (z. B. sudo apt install php-sqlite3)."; exit 1; }

if [ ! -f .env ]; then
    printf 'APP_DEBUG=1\nDB_DRIVER=sqlite\nAPP_URL=http://localhost:%s\n' "$PORT" > .env
    echo "[i] .env für lokale Entwicklung erstellt."
fi
mkdir -p web/data

echo
echo "  CONNEX läuft auf  http://localhost:$PORT"
echo "  Das erste registrierte Konto wird Admin."
echo "  Beenden mit Strg+C"
echo
( sleep 1; command -v xdg-open >/dev/null && xdg-open "http://localhost:$PORT" || open "http://localhost:$PORT" ) >/dev/null 2>&1 &
exec php -d upload_max_filesize=16M -d post_max_size=48M -d display_errors=1 -S "localhost:$PORT" -t web router.php
