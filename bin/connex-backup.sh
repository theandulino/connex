#!/bin/bash
# =============================================================================
#  CONNEX backup — database, every uploaded file (chat photos and voice
#  messages, post images, profile pictures, materials) and the keys, in ONE
#  archive per run. Runs every night (cron.daily, set up by install.sh).
#
#    sudo bash bin/connex-backup.sh                  make a backup now
#    sudo bash bin/connex-backup.sh check FILE       test an archive (opens the database)
#    sudo bash bin/connex-backup.sh restore FILE     put an archive back (asks first)
#
#  Settings (environment or .env): BACKUP_DIR (default /var/backups/connex),
#  BACKUP_KEEP_DAYS (default 14).
# =============================================================================
set -euo pipefail
umask 077

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENV_FILE="$DIR/.env"
env_get() { [ -f "$ENV_FILE" ] && sed -n "s/^$1=//p" "$ENV_FILE" | tail -1 | tr -d '\r' || true; }

DATA="${CONNEX_DATA:-$(env_get DATA_DIR)}"
DATA="${DATA:-$DIR/web/data}"
OUT="${BACKUP_DIR:-$(env_get BACKUP_DIR)}"
OUT="${OUT:-/var/backups/connex}"
KEEP="${BACKUP_KEEP_DAYS:-$(env_get BACKUP_KEEP_DAYS)}"
KEEP="${KEEP:-14}"
DRIVER="$(env_get DB_DRIVER)"
DRIVER="${DRIVER:-sqlite}"

say() { echo "$(date '+%F %T') $*"; }
die() { echo "FEHLER: $*" >&2; exit 1; }

# Checks an unpacked archive in $1: the database opens and is intact.
check_dir() {
    local d="$1"
    if [ -f "$d/data/connex.sqlite" ]; then
        [ "$(sqlite3 "$d/data/connex.sqlite" 'PRAGMA integrity_check;')" = "ok" ] || die "Datenbank im Backup ist beschädigt."
        local users files
        users=$(sqlite3 "$d/data/connex.sqlite" 'SELECT COUNT(*) FROM users;')
        files=$(find "$d/data" -type f ! -name 'connex.sqlite' | wc -l)
        echo "Datenbank ok · $users Konten · $files Dateien"
    elif [ -f "$d/data/connex.sql" ]; then
        grep -q 'CREATE TABLE' "$d/data/connex.sql" || die "SQL-Dump im Backup ist leer."
        echo "SQL-Dump ok · $(find "$d/data" -type f ! -name 'connex.sql' | wc -l) Dateien"
    else
        die "Im Backup ist keine Datenbank."
    fi
}

unpack() {   # archive → temp dir (printed)
    local f="$1" t
    [ -f "$f" ] || die "Datei nicht gefunden: $f"
    t=$(mktemp -d /tmp/connex-restore.XXXXXX)
    tar -xzf "$f" -C "$t"
    echo "$t"
}

# Tells the admins (push + e-mail) when the nightly backup fails.
notify_fail() {
    local why="Das Backup ist fehlgeschlagen. Details: /var/log/connex-backup.log"
    if [ -f "$DIR/bin/connex-notify.php" ] && command -v php >/dev/null; then
        if [ "$(id -u)" = 0 ] && id www-data >/dev/null 2>&1; then
            timeout 60 runuser -u www-data -- php "$DIR/bin/connex-notify.php" "Backup fehlgeschlagen" "$why" || true
        else
            timeout 60 php "$DIR/bin/connex-notify.php" "Backup fehlgeschlagen" "$why" || true
        fi
    fi
}

case "${1:-backup}" in
backup)
    WORK=""
    # Any failure (set -e or die) ends here: clean up and tell the admins.
    trap 'rc=$?; [ -n "$WORK" ] && rm -rf "$WORK"; [ "$rc" -eq 0 ] || notify_fail' EXIT
    mkdir -p "$OUT"
    chmod 700 "$OUT"
    STAMP=$(date +%F-%H%M%S)
    WORK=$(mktemp -d /tmp/connex-backup.XXXXXX)
    mkdir -p "$WORK/data" "$WORK/env"

    # Database: a consistent copy while the site keeps running.
    if [ "$DRIVER" = "mysql" ]; then
        H="$(env_get DB_HOST)"; PORT="$(env_get DB_PORT)"; U="$(env_get DB_USER)"; NAME="$(env_get DB_NAME)"
        MYSQL_PWD="$(env_get DB_PASS)" mysqldump --single-transaction --no-tablespaces \
            -h "${H:-127.0.0.1}" -P "${PORT:-3306}" -u "${U:-connex}" "${NAME:-connex}" > "$WORK/data/connex.sql"
    else
        [ -f "$DATA/connex.sqlite" ] || die "Keine Datenbank in $DATA"
        sqlite3 "$DATA/connex.sqlite" ".backup '$WORK/data/connex.sqlite'"
    fi

    # Every other file in data/, without caches and the live database files.
    tar -C "$DATA" -cf - \
        --exclude='./connex.sqlite' --exclude='./connex.sqlite-*' --exclude='./cache' --exclude='./tmp' \
        --exclude='./jobs.lock' --exclude='./*.lock' . | tar -C "$WORK/data" -xf -
    [ -f "$ENV_FILE" ] && cp -p "$ENV_FILE" "$WORK/env/.env"

    check_dir "$WORK" > "$WORK/check.txt"
    FILE="$OUT/connex-$STAMP.tar.gz"
    tar -czf "$FILE.part" -C "$WORK" data env
    mv "$FILE.part" "$FILE"
    chmod 600 "$FILE"

    # Old backups (also the older db-*/uploads-*/pre-update-* files) go after KEEP days.
    find "$OUT" -maxdepth 1 -type f -mtime +"$KEEP" -delete
    say "Backup fertig: $FILE ($(du -h "$FILE" | cut -f1)) · $(cat "$WORK/check.txt")"
    ;;

check)
    [ -n "${2:-}" ] || die "Aufruf: $0 check DATEI"
    T=$(unpack "$2")
    trap 'rm -rf "$T"' EXIT
    check_dir "$T"
    ;;

restore)
    [ -n "${2:-}" ] || die "Aufruf: $0 restore DATEI"
    [ "$(id -u)" = 0 ] || die "Bitte mit sudo ausführen."
    T=$(unpack "$2")
    trap 'rm -rf "$T"' EXIT
    check_dir "$T"
    [ -f "$T/data/connex.sqlite" ] || die "Wiederherstellen geht automatisch nur bei SQLite. MySQL: $T/data/connex.sql von Hand einspielen."
    echo "Das ersetzt alle aktuellen Daten in $DATA durch den Stand aus $(basename "$2")."
    echo "Die jetzigen Daten werden vorher nach $OUT/vor-restore-… verschoben."
    if [ "${3:-}" != "--yes" ]; then
        read -r -p "Wirklich wiederherstellen? (ja/nein) " a
        [ "$a" = "ja" ] || { echo "Abgebrochen."; exit 1; }
    fi
    # Keep the current data outside the web folder (never reachable from the internet).
    mkdir -p "$OUT"; chmod 700 "$OUT"
    KEEPDIR="$OUT/vor-restore-$(date +%F-%H%M%S)"
    mv "$DATA" "$KEEPDIR"
    mkdir -p "$DATA"
    cp -a "$T/data/." "$DATA/"
    mkdir -p "$DATA/cache" "$DATA/tmp" "$DATA/uploads"
    chown -R www-data:www-data "$DATA"
    chmod 770 "$DATA" "$DATA/uploads"
    for key in "$DATA/live.key" "$DATA/vapid.json"; do [ -f "$key" ] && chmod 600 "$key"; done
    # The current .env stays; the one from the backup is put next to it for comparison.
    if [ -f "$T/env/.env" ]; then
        if [ -f "$ENV_FILE" ]; then cp -p "$T/env/.env" "$ENV_FILE.aus-backup"; chmod 600 "$ENV_FILE.aus-backup"; else cp -p "$T/env/.env" "$ENV_FILE"; fi
    fi
    say "Wiederhergestellt aus $(basename "$2"). Vorherige Daten: $KEEPDIR"
    ;;

*)
    die "Unbekannter Befehl: $1 (backup, check oder restore)"
    ;;
esac
