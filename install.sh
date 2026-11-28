#!/usr/bin/env bash
# =============================================================================
#  CONNEX @ LBS1 Salzburg — server installer
#  Debian 12+ / Ubuntu 22.04+ · nginx (default) or Apache · PHP-FPM
#  SQLite (default) or MySQL/MariaDB · optional free HTTPS via Let's Encrypt
#
#  Fresh install (interactive):
#      sudo bash install.sh
#
#  Fresh install (unattended):
#      sudo bash install.sh --domain connex.example.at --email admin@example.at
#      sudo bash install.sh --domain connex.example.at --db mysql --webserver apache --no-ssl
#
#  Update an existing install (keeps database, uploads and .env):
#      sudo bash install.sh update
#
#  Options:
#      --domain NAME        domain or server IP (required for HTTPS)
#      --email ADDRESS      e-mail for Let's Encrypt notices
#      --db sqlite|mysql    database (default: sqlite)
#      --webserver nginx|apache   (default: nginx)
#      --dir PATH           install directory (default: /var/www/connex)
#      --repo URL           git repository (default: GitHub repo of this project)
#      --branch NAME        git branch (default: main)
#      --no-ssl             skip HTTPS certificate
#      --port N             run on another port (e.g. 8080) next to existing websites
#      --keep-sites         never disable other/default sites of the web server
#      --no-autoupdate      don't install automatic updates from GitHub
#      --platform DOMAIN    several schools: DOMAIN shows the platform page, each school
#                           gets <school>.DOMAIN (e.g. --platform connex.schule)
#      -y, --yes            don't ask questions, use defaults
# =============================================================================
set -euo pipefail

# Run from a private copy: updating the code also replaces this file, and bash
# reads scripts line by line while running them.
if [ -z "${CONNEX_INSTALLER_COPY:-}" ] && [ -f "${BASH_SOURCE[0]:-}" ]; then
    _self="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/$(basename "${BASH_SOURCE[0]}")"
    _copy="$(mktemp /tmp/connex-install.XXXXXX)"
    cp "$_self" "$_copy"
    CONNEX_INSTALLER_COPY="$_copy" CONNEX_SCRIPT_DIR="$(dirname "$_self")" exec bash "$_copy" "$@"
fi
[ -n "${CONNEX_INSTALLER_COPY:-}" ] && trap 'rm -f "$CONNEX_INSTALLER_COPY"' EXIT

# ---------- defaults ----------
MODE="install"
DOMAIN=""
EMAIL=""
DB="sqlite"
WEBSERVER="nginx"
DIR="/var/www/connex"
REPO="https://github.com/theandulino/connex.github.io.git"
BRANCH="main"
SSL="yes"
PORT="80"
KEEP_SITES="no"
ASSUME_YES="no"
SCRIPT_DIR="${CONNEX_SCRIPT_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]:-.}")" && pwd)}"
AUTOUPDATE="yes"
NO_PULL="no"
PLATFORM=""   # e.g. connex.schule: several schools, each at <school>.connex.schule

# ---------- output helpers ----------
if [ -t 1 ]; then B=$'\e[1m'; R=$'\e[31m'; G=$'\e[32m'; Y=$'\e[33m'; C=$'\e[38;5;161m'; N=$'\e[0m'; else B=; R=; G=; Y=; C=; N=; fi
step() { echo; echo "${C}${B}==>${N}${B} $*${N}"; }
ok()   { echo "  ${G}✔${N} $*"; }
warn() { echo "  ${Y}!${N} $*"; }
die()  { echo "${R}${B}Fehler:${N} $*" >&2; exit 1; }
ask()  { # ask VAR "Question" "default"
    local __var=$1 __q=$2 __def=${3:-} __ans
    if [ "$ASSUME_YES" = "yes" ] || [ ! -t 0 ]; then printf -v "$__var" '%s' "$__def"; return; fi
    read -r -p "  $__q${__def:+ [$__def]}: " __ans
    printf -v "$__var" '%s' "${__ans:-$__def}"
}

# ---------- arguments ----------
while [ $# -gt 0 ]; do
    case "$1" in
        install|update) MODE="$1" ;;
        --domain)    DOMAIN="${2:?}"; shift ;;
        --email)     EMAIL="${2:?}"; shift ;;
        --db)        DB="${2:?}"; shift ;;
        --webserver) WEBSERVER="${2:?}"; shift ;;
        --dir)       DIR="${2:?}"; shift ;;
        --repo)      REPO="${2:?}"; shift ;;
        --branch)    BRANCH="${2:?}"; shift ;;
        --no-ssl)    SSL="no" ;;
        --port)      PORT="${2:?}"; shift ;;
        --keep-sites) KEEP_SITES="yes" ;;
        -y|--yes)    ASSUME_YES="yes" ;;
        --no-autoupdate) AUTOUPDATE="no" ;;
        --no-pull)   NO_PULL="yes" ;;
        --platform)  PLATFORM="${2:?}"; shift ;;   # several schools on <school>.DOMAIN   # update: use the code that is already checked out (auto-update/rollback)
        -h|--help)   awk 'NR>2 && /^# =+$/ {exit} NR>2' "$0"; exit 0 ;;
        *) die "Unbekannte Option: $1 (siehe --help)" ;;
    esac
    shift
done

[ "$(id -u)" -eq 0 ] || die "Bitte mit sudo/root ausführen: sudo bash $0"
[ -r /etc/os-release ] && . /etc/os-release
case "${ID:-}${ID_LIKE:-}" in *debian*|*ubuntu*) ;; *) die "Dieses Skript unterstützt Debian/Ubuntu (gefunden: ${PRETTY_NAME:-unbekannt})." ;; esac
[[ "$DB" =~ ^(sqlite|mysql)$ ]] || die "--db muss sqlite oder mysql sein."
[[ "$WEBSERVER" =~ ^(nginx|apache)$ ]] || die "--webserver muss nginx oder apache sein."

export DEBIAN_FRONTEND=noninteractive
# "update" reuses the settings saved during installation
if [ "$MODE" = "update" ] && [ -f /etc/connex/connex.conf ]; then
    CLI_PLATFORM="$PLATFORM"
    . /etc/connex/connex.conf
    [ -n "$CLI_PLATFORM" ] && PLATFORM="$CLI_PLATFORM"
fi
PLATFORM=$(echo "${PLATFORM:-}" | tr 'A-Z' 'a-z')
WEBROOT="$DIR/web"
DATA="$WEBROOT/data"

# ---------- code deployment (shared by install + update) ----------
deploy_code() {
    step "Code nach $DIR bereitstellen"
    if [ -d "$SCRIPT_DIR/web/includes" ] && [ "$SCRIPT_DIR" != "$DIR" ]; then
        # Running from a checkout / uploaded folder → copy it over (keeps database, uploads and .env).
        mkdir -p "$DIR"
        rsync -a --delete \
            --exclude '.env' --exclude 'web/data/' --exclude '.claude/' \
            "$SCRIPT_DIR/" "$DIR/"
        ok "Dateien aus $SCRIPT_DIR kopiert"
    elif [ -d "$DIR/.git" ] && [ "$NO_PULL" = "yes" ]; then
        ok "Code bleibt auf Version $(git -C "$DIR" rev-parse --short HEAD)"
    elif [ -d "$DIR/.git" ]; then
        git config --global --add safe.directory "$DIR" 2>/dev/null || true
        git -C "$DIR" config core.fileMode false   # install.sh manages permissions itself
        if [ -n "$(git -C "$DIR" status --porcelain --untracked-files=no)" ]; then
            git -C "$DIR" status --short --untracked-files=no
            die "In $DIR wurden Dateien direkt geändert (siehe oben). Übernimm die Änderungen ins Repository, oder verwirf sie mit: git -C $DIR checkout -- ."
        fi
        git -C "$DIR" fetch --quiet origin "$BRANCH"
        git -C "$DIR" reset --quiet --hard "origin/$BRANCH"
        ok "Git aktualisiert ($(git -C "$DIR" rev-parse --short HEAD))"
    elif [ -d "$WEBROOT/includes" ]; then
        [ "$MODE" = "update" ] && die "$DIR ist kein Git-Repository. Lade die neue Version in einen anderen Ordner und starte dort: sudo bash install.sh update --dir $DIR"
        ok "Code liegt bereits in $DIR"
    else
        git clone --quiet --branch "$BRANCH" "$REPO" "$DIR"
        ok "Repository geklont ($(git -C "$DIR" rev-parse --short HEAD))"
    fi
    mkdir -p "$DATA/uploads"
    [ -f "$DATA/.htaccess" ] || echo "Require all denied" > "$DATA/.htaccess"
}

fix_permissions() {
    step "Berechtigungen setzen"
    chown -R root:www-data "$DIR"
    find "$DIR" -type d -exec chmod 755 {} +
    find "$DIR" -type f -exec chmod 644 {} +
    chown -R www-data:www-data "$DATA"
    chmod 770 "$DATA" "$DATA/uploads"
    # Secret keys (live updates, push notifications): readable only by PHP itself.
    for key in "$DATA/live.key" "$DATA/vapid.json"; do [ -f "$key" ] && chmod 600 "$key"; done
    [ -d "$DATA/schools" ] && find "$DATA/schools" -name vapid.json -exec chmod 600 {} +
    [ -f "$DIR/.env" ] && { chown root:www-data "$DIR/.env"; chmod 640 "$DIR/.env"; }
    chmod 755 "$DIR/install.sh" 2>/dev/null || true
    # Admin → Einstellungen writes the Android assetlinks.json here.
    mkdir -p "$WEBROOT/.well-known"
    chown -R www-data:www-data "$WEBROOT/.well-known"
    chmod 755 "$WEBROOT/.well-known"
    ok "Code gehört root (nur lesbar für PHP), data/ ist für www-data beschreibbar"
}

php_version() { php -r 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;'; }

reload_services() {
    local v; v=$(php_version)
    systemctl reload "php$v-fpm" 2>/dev/null || systemctl restart "php$v-fpm"
    if [ -f /etc/nginx/sites-available/connex ]; then nginx -t -q && systemctl reload nginx; fi
    if [ -f /etc/apache2/sites-available/connex.conf ]; then apachectl -t 2>/dev/null && systemctl reload apache2; fi
}

# ---------- live updates (WebSocket service) ----------
# bin/connex-ws.php runs as systemd service "connex-ws"; nginx forwards /ws to it.
# If anything here fails, CONNEX keeps working: pages then poll every few seconds.
env_get() { { grep -E "^$1=" "$DIR/.env" 2>/dev/null || true; } | tail -1 | cut -d= -f2- | tr -d "\"'"; }
env_set() {
    [ -f "$DIR/.env" ] || return 0
    if grep -qE "^$1=" "$DIR/.env"; then sed -i "s|^$1=.*|$1=$2|" "$DIR/.env"; else printf '\n%s=%s\n' "$1" "$2" >> "$DIR/.env"; fi
}

write_ws_snippet() {
    local port; port=$(env_get WS_PORT); port=${port:-8090}
    mkdir -p /etc/nginx/snippets
    cat > /etc/nginx/snippets/connex-ws.conf <<WSNGINX
# CONNEX live updates — generated by install.sh
location = /ws {
    proxy_pass http://127.0.0.1:$port;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host \$host;
    proxy_set_header X-Forwarded-For \$remote_addr;
    proxy_read_timeout 120s;
    proxy_send_timeout 120s;
    proxy_buffering off;
}
WSNGINX
}

setup_live() {
    [ -f "$DIR/bin/connex-ws.php" ] || return 0
    step "Live-Updates (WebSocket) einrichten"
    if [ ! -f /etc/nginx/sites-available/connex ]; then
        env_set LIVE_WS 0
        warn "WebSocket wird nur mit nginx eingerichtet – Seiten aktualisieren sich per Abfrage alle 4 Sekunden."
        return 0
    fi
    local site=/etc/nginx/sites-available/connex port
    port=$(env_get WS_PORT); port=${port:-8090}
    write_ws_snippet
    # Every open WebSocket keeps two nginx connections busy (browser + service). The default of
    # 768 per worker is too little for 300+ students; raise it (only ever upwards).
    local wc
    wc=$( { grep -oE '^[[:space:]]*worker_connections[[:space:]]+[0-9]+' /etc/nginx/nginx.conf || true; } | grep -oE '[0-9]+' | head -1)
    if [ -n "$wc" ] && [ "$wc" -lt 4096 ]; then
        cp /etc/nginx/nginx.conf /tmp/connex-nginx-main.bak
        sed -i -E 's/^([[:space:]]*worker_connections[[:space:]]+)[0-9]+;/\14096;/' /etc/nginx/nginx.conf
        if nginx -t -q 2>/dev/null; then
            ok "nginx: worker_connections $wc → 4096 (für viele gleichzeitige Live-Verbindungen)"
        else
            cp /tmp/connex-nginx-main.bak /etc/nginx/nginx.conf
            warn "nginx: worker_connections konnte nicht erhöht werden – unverändert gelassen."
        fi
    fi
    if ! grep -q 'snippets/connex-ws.conf' "$site"; then
        cp "$site" /tmp/connex-nginx.bak
        # Right after the "root" line of the CONNEX server block (certbot keeps that block).
        sed -i '0,/^[[:space:]]*root[[:space:]].*;$/s//&\n    include snippets\/connex-ws.conf;/' "$site"
        if ! nginx -t -q 2>/dev/null; then
            cp /tmp/connex-nginx.bak "$site"
            env_set LIVE_WS 0
            warn "nginx lehnt die WebSocket-Weiterleitung ab – zurückgesetzt, Seiten aktualisieren sich per Abfrage."
            return 0
        fi
    fi
    cat > /etc/systemd/system/connex-ws.service <<UNIT
[Unit]
Description=CONNEX Live-Updates (WebSocket)
After=network.target

[Service]
User=www-data
Group=www-data
ExecStart=/usr/bin/php $DIR/bin/connex-ws.php
Restart=always
RestartSec=2
LimitNOFILE=4096
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=true
ReadWritePaths=$DATA

[Install]
WantedBy=multi-user.target
UNIT
    systemctl daemon-reload
    systemctl enable connex-ws >/dev/null 2>&1 || true
    systemctl restart connex-ws || true
    local up=no
    for _ in 1 2 3 4 5 6 7 8 9 10; do
        curl -s -m 2 "http://127.0.0.1:$port/health" | grep -q '^ok' && { up=yes; break; }
        sleep 1
    done
    if [ "$up" = "yes" ]; then
        env_set LIVE_WS 1
        nginx -t -q && systemctl reload nginx
        ok "Dienst 'connex-ws' läuft – Änderungen erscheinen sofort bei allen (Log: journalctl -u connex-ws)"
    else
        env_set LIVE_WS 0
        warn "Dienst 'connex-ws' startet nicht (journalctl -u connex-ws) – Seiten aktualisieren sich per Abfrage."
    fi
}

# ---------- background jobs (reminders, timetable changes) ----------
setup_jobs() {
    [ -f "$DIR/bin/connex-jobs.php" ] || return 0
    step "Hintergrund-Aufgaben einrichten (Erinnerungen, Stundenplan-Änderungen)"
    cat > /etc/systemd/system/connex-jobs.service <<UNIT
[Unit]
Description=CONNEX Hintergrund-Aufgaben (Erinnerungen, Stundenplan-Änderungen)
After=network.target

[Service]
Type=oneshot
User=www-data
Group=www-data
ExecStart=/usr/bin/php $DIR/bin/connex-jobs.php
NoNewPrivileges=true
PrivateTmp=true
ProtectSystem=strict
ProtectHome=true
ReadWritePaths=$DATA
UNIT
    cat > /etc/systemd/system/connex-jobs.timer <<'UNIT'
[Unit]
Description=CONNEX Hintergrund-Aufgaben alle 5 Minuten

[Timer]
OnBootSec=2min
OnUnitActiveSec=5min
AccuracySec=30s

[Install]
WantedBy=timers.target
UNIT
    systemctl daemon-reload
    systemctl enable --now connex-jobs.timer >/dev/null 2>&1 || true
    ok "Läuft alle 5 Minuten (Log: journalctl -u connex-jobs)"
    # Arbeitsblätter: PDFs are turned into page images with pdftoppm.
    if ! command -v pdftoppm >/dev/null 2>&1; then
        if apt-get install -y -qq poppler-utils >/dev/null 2>&1; then
            ok "PDF-Umwandlung für Arbeitsblätter installiert (poppler-utils)"
        else
            warn "poppler-utils nicht installiert – Arbeitsblätter gehen dann nur als Bilder, nicht als PDF."
        fi
    fi
}

# ---------- video call relay (TURN, coturn) ----------
# Lernhilfe calls go directly between the browsers. Some networks (school Wi-Fi, mobile data)
# block that — then coturn on this server relays the (still encrypted) media.
setup_turn() {
    [ -f "$DIR/bin/connex-ws.php" ] || return 0
    step "Video-Relay (TURN) für Lernhilfe-Calls"
    if ! command -v turnserver >/dev/null 2>&1; then
        if ! timeout 300 apt-get install -y -qq -o DPkg::Lock::Timeout=120 coturn >/dev/null 2>&1; then
            warn "coturn ließ sich nicht installieren – Calls laufen ohne Relay (in strengen Netzen evtl. ohne Bild)."
            return 0
        fi
    fi
    local secret host port=3478 alt
    secret=$(env_get TURN_SECRET)
    # Strict networks often let only TCP 80/443/8080 out — a second listener on 8080 gets through there.
    alt=$(env_get TURN_ALT_PORT); alt=${alt:-8080}
    if [ "$alt" != "0" ] && ss -ltn 2>/dev/null | grep -qE "[:.]$alt[[:space:]]" && ! ss -ltnp 2>/dev/null | grep -E "[:.]$alt[[:space:]]" | grep -q turnserver; then
        warn "Port $alt ist schon belegt – Relay nur auf $port."
        alt=""
    fi
    [ "$alt" = "0" ] && alt=""
    if [ -z "$secret" ]; then secret=$(openssl rand -hex 32); env_set TURN_SECRET "$secret"; fi
    host=$(env_get TURN_HOST)
    # The relay must be reached directly (not through a proxy like Cloudflare) → public IPv4.
    [ -n "$host" ] || host=$(hostname -I 2>/dev/null | tr ' ' '\n' | grep -E '^[0-9]+\.' | grep -vE '^(10|127|192\.168|172\.(1[6-9]|2[0-9]|3[01]))\.' | head -1)
    if [ -z "$host" ]; then
        warn "Keine öffentliche IPv4-Adresse gefunden – TURN übersprungen (TURN_HOST in .env setzen)."
        return 0
    fi
    cat > /etc/turnserver.conf <<TURN
# CONNEX video call relay — generated by install.sh
listening-port=$port
fingerprint
use-auth-secret
static-auth-secret=$secret
realm=${DOMAIN:-connex}
external-ip=$host
min-port=49160
max-port=49660
total-quota=300
user-quota=12
stale-nonce=600
no-tls
no-dtls
no-cli
no-multicast-peers
# never relay into private networks (protects this server and its neighbours)
denied-peer-ip=0.0.0.0-0.255.255.255
denied-peer-ip=10.0.0.0-10.255.255.255
denied-peer-ip=100.64.0.0-100.127.255.255
denied-peer-ip=127.0.0.0-127.255.255.255
denied-peer-ip=169.254.0.0-169.254.255.255
denied-peer-ip=172.16.0.0-172.31.255.255
denied-peer-ip=192.0.0.0-192.0.0.255
denied-peer-ip=192.168.0.0-192.168.255.255
denied-peer-ip=198.18.0.0-198.19.255.255
denied-peer-ip=::1
denied-peer-ip=fc00::-fdff:ffff:ffff:ffff:ffff:ffff:ffff:ffff
denied-peer-ip=fe80::-febf:ffff:ffff:ffff:ffff:ffff:ffff:ffff
syslog
simple-log
TURN
    chmod 640 /etc/turnserver.conf
    chown root:turnserver /etc/turnserver.conf 2>/dev/null || true
    # Second small instance only for strict networks: TCP on $alt, own relay ports.
    if [ -n "$alt" ]; then
        sed -e "s/^listening-port=.*/listening-port=$alt/" -e 's/^min-port=.*/min-port=49661/' -e 's/^max-port=.*/max-port=49960/' \
            /etc/turnserver.conf > /etc/turnserver-connex-web.conf
        printf 'no-udp\npidfile=/run/turnserver/connex-web.pid\n' >> /etc/turnserver-connex-web.conf
        chmod 640 /etc/turnserver-connex-web.conf
        chown root:turnserver /etc/turnserver-connex-web.conf 2>/dev/null || true
        cat > /etc/systemd/system/connex-turn-web.service <<UNIT
[Unit]
Description=CONNEX Video-Relay auf TCP $alt (für strenge Netzwerke)
After=network-online.target
Wants=network-online.target

[Service]
User=turnserver
Group=turnserver
RuntimeDirectory=turnserver
RuntimeDirectoryPreserve=yes
ExecStart=/usr/bin/turnserver -c /etc/turnserver-connex-web.conf
Restart=always
RestartSec=3
NoNewPrivileges=true

[Install]
WantedBy=multi-user.target
UNIT
        systemctl daemon-reload
        systemctl enable connex-turn-web >/dev/null 2>&1 || true
        systemctl restart connex-turn-web || true
    else
        systemctl disable --now connex-turn-web >/dev/null 2>&1 || true
    fi
    [ -f /etc/default/coturn ] && sed -i 's/^#\?TURNSERVER_ENABLED=.*/TURNSERVER_ENABLED=1/' /etc/default/coturn
    if command -v ufw >/dev/null 2>&1 && ufw status 2>/dev/null | grep -q 'Status: active'; then
        ufw allow $port/udp comment 'CONNEX TURN' >/dev/null
        ufw allow $port/tcp comment 'CONNEX TURN' >/dev/null
        ufw allow 49160:49660/udp comment 'CONNEX TURN relay' >/dev/null
        if [ -n "$alt" ]; then
            ufw allow "$alt"/tcp comment 'CONNEX TURN (strict networks)' >/dev/null
            ufw allow 49661:49960/udp comment 'CONNEX TURN relay (strict networks)' >/dev/null
        fi
    fi
    systemctl enable coturn >/dev/null 2>&1 || true
    systemctl restart coturn || true
    sleep 1
    if [ -n "$alt" ] && ! systemctl is-active --quiet connex-turn-web; then
        warn "Relay auf TCP $alt startet nicht (journalctl -u connex-turn-web) – nur Port $port."
        alt=""
    fi
    if systemctl is-active --quiet coturn; then
        env_set TURN_HOST "$host"
        env_set TURN_PORT "$port"
        env_set TURN_ALT_PORT "${alt:-0}"
        ok "Relay läuft auf $host:$port${alt:+ und TCP $alt} (Firewall: $port tcp/udp${alt:+, $alt tcp}, 49160-49660/udp offen)"
        warn "Falls du in der Hetzner-Konsole eine Cloud-Firewall nutzt: dort dieselben Ports freigeben."
    else
        env_set TURN_HOST ""
        warn "coturn startet nicht (journalctl -u coturn) – Calls laufen ohne Relay."
    fi
}

# ---------- several schools (--platform connex.schule) ----------
# connex.schule shows the platform page, every school lives at <school>.connex.schule with its own data.
# TLS: put a certificate for "connex.schule + *.connex.schule" (e.g. a Cloudflare origin certificate)
# at /etc/connex/platform.crt + platform.key; otherwise a self-signed one is made, which works
# behind Cloudflare with SSL mode "Full".
setup_platform() {
    [ -n "$PLATFORM" ] || return 0
    [[ "$PLATFORM" =~ ^[a-z0-9-]+(\.[a-z0-9-]+)+$ ]] || { warn "--platform: ungültige Domain '$PLATFORM' – übersprungen"; return 0; }
    [ -f /etc/nginx/sites-available/connex ] || { warn "Mehrere Schulen werden nur mit nginx eingerichtet."; return 0; }
    step "Mehrere Schulen auf $PLATFORM einrichten"
    env_set PLATFORM_DOMAIN "$PLATFORM"
    # The address used so far keeps leading to the first school.
    if [ -z "$(env_get LEGACY_HOSTS)" ] && [ -n "$DOMAIN" ] && [[ "$DOMAIN" != *".$PLATFORM" ]] && [ "$DOMAIN" != "$PLATFORM" ]; then
        env_set LEGACY_HOSTS "$DOMAIN"
    fi

    local crt=/etc/connex/platform.crt key=/etc/connex/platform.key site=/etc/nginx/sites-available/connex-platform
    mkdir -p /etc/connex
    if [ ! -s "$crt" ] || [ ! -s "$key" ]; then
        openssl req -x509 -newkey rsa:2048 -nodes -days 3650 -subj "/CN=$PLATFORM" \
            -addext "subjectAltName=DNS:$PLATFORM,DNS:*.$PLATFORM" -keyout "$key" -out "$crt" >/dev/null 2>&1 \
            || { warn "Zertifikat konnte nicht erstellt werden – übersprungen"; return 0; }
        ok "Selbst signiertes Zertifikat für $PLATFORM und *.$PLATFORM erstellt (Cloudflare: SSL-Modus „Full“)"
    fi
    chmod 600 "$key"

    [ -f "$site" ] && cp "$site" /tmp/connex-platform.bak
    cat > "$site" <<NGINX
# CONNEX — several schools, generated by install.sh (--platform $PLATFORM)
server {
    listen 80;
    listen [::]:80;
    server_name $PLATFORM *.$PLATFORM;
    location / { return 301 https://\$host\$request_uri; }
}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    server_name $PLATFORM *.$PLATFORM;
    ssl_certificate $crt;
    ssl_certificate_key $key;

    root $WEBROOT;
    include snippets/connex-ws.conf;
    index index.php index.html;
    client_max_body_size 48m;
    charset utf-8;

    location ~ ^/(includes|data)(/|\$) { return 404; }
    location ~ /\.(?!well-known) { return 404; }
    location ~* \.(sqlite|sqlite-wal|sqlite-shm|env|md|log)\$ { return 404; }

    location = /sw.js { add_header Cache-Control "no-cache"; try_files \$uri =404; }
    location = /manifest.webmanifest {
        default_type application/manifest+json;
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }
    location /assets/ {
        add_header Cache-Control "public, max-age=604800";
        try_files \$uri \$uri/ =404;
    }
    location / {
        try_files \$uri \$uri/ =404;
    }
    location ~ \.php\$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/connex.sock;
        fastcgi_read_timeout 60s;
    }

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml application/manifest+json;
}
NGINX
    ln -sf "$site" /etc/nginx/sites-enabled/connex-platform
    # A hand-made forwarding page for the platform address is replaced by the real one.
    for f in /etc/nginx/sites-enabled/*; do
        [ "$f" = /etc/nginx/sites-enabled/connex-platform ] && continue
        if head -1 "$f" 2>/dev/null | grep -q "(platform address)"; then
            rm -f "$f"; ok "Alte Weiterleitung $(basename "$f") entfernt"
        fi
    done
    if nginx -t -q 2>/tmp/connex-nginx-test.log; then
        systemctl reload nginx
        ok "nginx: $PLATFORM und *.$PLATFORM zeigen auf CONNEX"
    else
        rm -f /etc/nginx/sites-enabled/connex-platform
        [ -f /tmp/connex-platform.bak ] && cp /tmp/connex-platform.bak "$site"
        cat /tmp/connex-nginx-test.log >&2
        warn "nginx lehnt die Konfiguration ab – mehrere Schulen nicht aktiviert, alles andere läuft unverändert."
    fi
}

# ---------- automatic updates from GitHub ----------
# Every 10 minutes: if GitHub has a newer version, back up the database, update,
# check that the site still answers — and roll back automatically if it doesn't.
setup_autoupdate() {
    mkdir -p /etc/connex
    cat > /etc/connex/connex.conf <<CONF
# CONNEX — written by install.sh, read by connex-autoupdate
DIR=$DIR
BRANCH=$BRANCH
DOMAIN=$DOMAIN
PORT=$PORT
AUTOUPDATE=$AUTOUPDATE
PLATFORM=$PLATFORM
CONF

    if [ "$AUTOUPDATE" != "yes" ]; then
        systemctl disable --now connex-autoupdate.timer >/dev/null 2>&1 || true
        ok "Automatische Updates sind ausgeschaltet"
        return
    fi
    step "Automatische Updates einrichten"

    # Written to a temp file and moved into place atomically: the updater may be the
    # very script that is running right now (it calls "install.sh update").
    cat > /usr/local/bin/connex-autoupdate.new <<'UPDATER'
#!/bin/bash
# CONNEX auto-update (installed by install.sh). Run by connex-autoupdate.timer,
# or by hand: sudo connex-autoupdate
set -uo pipefail
. /etc/connex/connex.conf
LOG=/var/log/connex-update.log
SKIP=/var/lib/connex/skip-commit
log() { echo "$(date '+%F %T') $*" | tee -a "$LOG"; }

exec 9>/run/connex-update.lock
flock -n 9 || exit 0                       # another update is running
cd "$DIR" || { log "Ordner $DIR fehlt"; exit 1; }
git config --global --add safe.directory "$DIR" 2>/dev/null || true
git config core.fileMode false   # permissions are managed by install.sh, not git

git fetch -q origin "$BRANCH" 2>/dev/null || { log "GitHub nicht erreichbar – nächster Versuch später"; exit 0; }
OLD=$(git rev-parse HEAD)
NEW=$(git rev-parse "origin/$BRANCH")
[ "$OLD" = "$NEW" ] && exit 0                                   # already up to date
[ -f "$SKIP" ] && [ "$(cat "$SKIP")" = "$NEW" ] && exit 0      # this version failed before
if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    log "Übersprungen: Dateien in $DIR wurden direkt geändert (git -C $DIR status)"
    exit 0
fi

healthy() {
    local body
    if grep -q '^APP_URL=https' "$DIR/.env" 2>/dev/null; then
        body=$(curl -sk -m 20 --resolve "$DOMAIN:443:127.0.0.1" "https://$DOMAIN/api/me.php")
    else
        body=$(curl -s -m 20 -H "Host: $DOMAIN" "http://127.0.0.1:$PORT/api/me.php")
    fi
    echo "$body" | grep -q '"loggedIn"'
}

log "Neue Version gefunden: $(git rev-parse --short "$OLD") → $(git rev-parse --short "$NEW") ($(git log -1 --format=%s "$NEW"))"
mkdir -p /var/backups/connex /var/lib/connex
DATA="$DIR/web/data"
if [ -f "$DATA/connex.sqlite" ]; then
    STAMP=$(date +%F-%H%M)
    sqlite3 "$DATA/connex.sqlite" ".backup '/var/backups/connex/pre-update-$STAMP.sqlite'" && gzip -f "/var/backups/connex/pre-update-$STAMP.sqlite"
fi

git reset -q --hard "$NEW"
if bash "$DIR/install.sh" update --no-pull >>"$LOG" 2>&1 && sleep 2 && healthy; then
    rm -f "$SKIP"
    log "✔ Update erfolgreich – CONNEX läuft auf $(git rev-parse --short HEAD)"
else
    log "✘ Neue Version antwortet nicht – Rollback auf $(git rev-parse --short "$OLD")"
    echo "$NEW" > "$SKIP"
    git reset -q --hard "$OLD"
    bash "$DIR/install.sh" update --no-pull >>"$LOG" 2>&1
    healthy && log "✔ Rollback erfolgreich" || log "✘ Auch nach dem Rollback keine Antwort – bitte prüfen!"
fi
find /var/backups/connex -name 'pre-update-*' -mtime +14 -delete 2>/dev/null
UPDATER
    chmod 755 /usr/local/bin/connex-autoupdate.new
    mv -f /usr/local/bin/connex-autoupdate.new /usr/local/bin/connex-autoupdate

    cat > /etc/systemd/system/connex-autoupdate.service <<'UNIT'
[Unit]
Description=CONNEX: neue Version von GitHub installieren
After=network-online.target
Wants=network-online.target

[Service]
Type=oneshot
ExecStart=/usr/local/bin/connex-autoupdate
UNIT
    cat > /etc/systemd/system/connex-autoupdate.timer <<'UNIT'
[Unit]
Description=CONNEX: alle 10 Minuten nach Updates suchen

[Timer]
OnBootSec=3min
OnUnitActiveSec=10min
RandomizedDelaySec=60
Persistent=true

[Install]
WantedBy=timers.target
UNIT
    cat > /etc/logrotate.d/connex <<'ROT'
/var/log/connex-update.log {
    monthly
    rotate 6
    compress
    missingok
    notifempty
}
ROT
    systemctl daemon-reload
    systemctl enable --now connex-autoupdate.timer >/dev/null 2>&1
    ok "Sucht alle 10 Minuten nach neuen Versionen auf GitHub (Log: /var/log/connex-update.log)"
}

# =============================================================================
#  UPDATE
# =============================================================================
if [ "$MODE" = "update" ]; then
    [ -d "$WEBROOT/includes" ] || die "Keine Installation in $DIR gefunden. Erst installieren: sudo bash $0"
    command -v rsync >/dev/null || apt-get install -y -qq rsync >/dev/null
    deploy_code
    fix_permissions
    reload_services
    setup_live
    setup_turn
    setup_jobs
    setup_platform
    [ -f /etc/connex/connex.conf ] && setup_autoupdate
    # Touch the DB once so pending schema migrations run immediately.
    sudo -u www-data php -r "chdir('$WEBROOT'); \$_SERVER['REQUEST_METHOD']='GET'; require 'includes/bootstrap.php'; db(); echo '  DB ok'.PHP_EOL;" 2>/dev/null || warn "DB-Check übersprungen"
    echo; echo "${G}${B}CONNEX wurde aktualisiert.${N}"
    exit 0
fi

# =============================================================================
#  INSTALL
# =============================================================================
cat <<EOF

${C}${B}   ██████  ██████  ███    ██ ███    ██ ███████ ██   ██
  ██      ██    ██ ████   ██ ████   ██ ██       ██ ██
  ██      ██    ██ ██ ██  ██ ██ ██  ██ █████     ███
  ██      ██    ██ ██  ██ ██ ██  ██ ██ ██       ██ ██
   ██████  ██████  ██   ████ ██   ████ ███████ ██   ██${N}
              Installer · LBS1 Salzburg

EOF

if [ -z "$DOMAIN" ]; then
    DEFAULT_IP=$(hostname -I 2>/dev/null | awk '{print $1}')
    ask DOMAIN "Domain oder IP-Adresse des Servers" "${DEFAULT_IP:-localhost}"
fi
IS_IP="no"; [[ "$DOMAIN" =~ ^[0-9.]+$|^localhost$ ]] && IS_IP="yes"
[[ "$PORT" =~ ^[0-9]+$ ]] && [ "$PORT" -ge 1 ] && [ "$PORT" -le 65535 ] || die "--port muss eine Zahl zwischen 1 und 65535 sein."
PORT_SUFFIX=""
if [ "$PORT" != "80" ]; then
    PORT_SUFFIX=":$PORT"
    KEEP_SITES="yes"
    if [ "$SSL" = "yes" ]; then
        warn "Mit eigenem Port (--port $PORT) wird kein HTTPS-Zertifikat eingerichtet."
        SSL="no"
    fi
fi
if [ "$IS_IP" = "yes" ] && [ "$SSL" = "yes" ]; then
    warn "Für eine IP-Adresse gibt es kein Let's-Encrypt-Zertifikat → HTTPS wird übersprungen."
    warn "Hinweis: Ohne HTTPS lässt sich CONNEX auf Handys NICHT als App installieren."
    SSL="no"
fi
if [ "$SSL" = "yes" ] && [ -z "$EMAIL" ]; then
    ask EMAIL "E-Mail für Let's Encrypt (Ablauf-Warnungen)" "admin@$DOMAIN"
fi

echo
echo "  Domain:     ${B}$DOMAIN${N}"
echo "  Webserver:  ${B}$WEBSERVER${N}"
echo "  Datenbank:  ${B}$DB${N}"
echo "  HTTPS:      ${B}$SSL${N}"
echo "  Port:       ${B}$PORT${N}$( [ "$KEEP_SITES" = yes ] && echo " (andere Websites bleiben unverändert)")"
echo "  Ordner:     ${B}$DIR${N}"
if [ "$ASSUME_YES" != "yes" ] && [ -t 0 ]; then
    read -r -p "  Fortfahren? [J/n] " go
    [[ "${go:-j}" =~ ^[JjYy]$ ]] || die "Abgebrochen."
fi

# ---------- packages ----------
step "Pakete installieren"
apt-get update -qq
PKGS=(php-fpm php-cli php-sqlite3 php-mbstring php-xml php-gd git rsync curl ca-certificates sqlite3 unzip)
[ "$WEBSERVER" = "nginx" ] && PKGS+=(nginx)
[ "$WEBSERVER" = "apache" ] && PKGS+=(apache2)
[ "$DB" = "mysql" ] && PKGS+=(php-mysql mariadb-server)
[ "$SSL" = "yes" ] && PKGS+=(certbot "python3-certbot-$WEBSERVER")
apt-get install -y -qq "${PKGS[@]}" >/dev/null
PHPV=$(php_version)
ok "PHP $PHPV, $WEBSERVER$( [ "$DB" = mysql ] && echo ', MariaDB')"
dpkg --compare-versions "$PHPV" ge 8.1 || die "CONNEX braucht PHP 8.1 oder neuer (gefunden: $PHPV)."

# ---------- code ----------
deploy_code

# ---------- database + .env ----------
step "Konfiguration (.env)"
if [ -f "$DIR/.env" ]; then
    # Keep everything, but follow a new domain/port/HTTPS setting.
    NEW_URL="$([ "$SSL" = "yes" ] && echo https || echo http)://$DOMAIN$PORT_SUFFIX"
    sed -i "s|^APP_URL=.*|APP_URL=$NEW_URL|" "$DIR/.env"
    sed -i -E "s|^MAIL_FROM=noreply@[0-9.]+$|MAIL_FROM=noreply@$DOMAIN|" "$DIR/.env"
    ok ".env existiert bereits – Adresse auf $NEW_URL gesetzt, Rest unverändert"
else
    SCHEME=$([ "$SSL" = "yes" ] && echo https || echo http)
    DB_LINES="DB_DRIVER=sqlite"
    if [ "$DB" = "mysql" ]; then
        step "MariaDB-Datenbank anlegen"
        systemctl enable --now mariadb >/dev/null 2>&1
        DBPASS=$(head -c 32 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 28)
        mysql <<SQL
CREATE DATABASE IF NOT EXISTS connex CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'connex'@'localhost' IDENTIFIED BY '$DBPASS';
ALTER USER 'connex'@'localhost' IDENTIFIED BY '$DBPASS';
GRANT ALL PRIVILEGES ON connex.* TO 'connex'@'localhost';
FLUSH PRIVILEGES;
SQL
        DB_LINES=$'DB_DRIVER=mysql\nDB_HOST=127.0.0.1\nDB_PORT=3306\nDB_NAME=connex\nDB_USER=connex\nDB_PASS='"$DBPASS"
        ok "Datenbank 'connex' + Benutzer angelegt (Passwort steht in .env)"
    fi
    cat > "$DIR/.env" <<ENV
# Generated by install.sh on $(date -Iseconds)
APP_URL=$SCHEME://$DOMAIN$PORT_SUFFIX
APP_BASE=
APP_TIMEZONE=Europe/Vienna
APP_DEBUG=0
$DB_LINES
MAIL_FROM=noreply@$DOMAIN
JITSI_URL=https://meet.jit.si
ENV
    ok ".env erstellt"
fi

# ---------- PHP settings ----------
# CONNEX gets its own PHP-FPM pool: its settings never affect other websites on
# the same server, and PHP is only reloaded gracefully (no restart).
step "PHP konfigurieren (eigener PHP-Pool)"
rm -f "/etc/php/$PHPV/fpm/conf.d/90-connex.ini"   # older installer versions used a global file
mkdir -p /var/lib/connex-sessions
chown www-data:www-data /var/lib/connex-sessions
chmod 700 /var/lib/connex-sessions
cat > "/etc/php/$PHPV/fpm/pool.d/connex.conf" <<POOL
; CONNEX — generated by install.sh
[connex]
user = www-data
group = www-data
listen = /run/php/connex.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660
pm = ondemand
pm.max_children = 12
pm.process_idle_timeout = 30s
pm.max_requests = 500
php_admin_value[upload_max_filesize] = 16M
php_admin_value[post_max_size] = 48M
php_admin_value[max_file_uploads] = 20
php_admin_value[memory_limit] = 256M
php_admin_value[date.timezone] = Europe/Vienna
php_admin_value[session.save_path] = /var/lib/connex-sessions
php_admin_value[session.gc_maxlifetime] = 2592000
php_admin_flag[session.cookie_httponly] = on
php_admin_flag[session.use_strict_mode] = on
php_admin_value[open_basedir] = $DIR:/var/lib/connex-sessions:/tmp:/usr/share/php
POOL
php-fpm$PHPV -t >/dev/null 2>&1 || die "PHP-FPM-Konfiguration ist fehlerhaft."
systemctl enable --now "php$PHPV-fpm" >/dev/null 2>&1
systemctl reload "php$PHPV-fpm"
for _ in 1 2 3 4 5 6 7 8 9 10; do [ -S /run/php/connex.sock ] && break; sleep 1; done
[ -S /run/php/connex.sock ] || die "PHP-Pool 'connex' ist nicht gestartet (siehe: journalctl -u php$PHPV-fpm)."
ok "Eigener PHP-Pool 'connex' läuft (Uploads bis 16 MB, sichere Sessions)"

# ---------- web server ----------
SOCK="/run/php/connex.sock"
if [ "$WEBSERVER" = "nginx" ]; then
    step "nginx einrichten"
    cat > /etc/nginx/sites-available/connex <<NGINX
# CONNEX — generated by install.sh
server {
    listen $PORT;
    listen [::]:$PORT;
    server_name $DOMAIN;

    root $WEBROOT;
    include snippets/connex-ws.conf;
    index index.php index.html;
    client_max_body_size 48m;
    charset utf-8;

    # Internal folders and secrets are never served
    location ~ ^/(includes|data)(/|\$) { return 404; }
    location ~ /\.(?!well-known) { return 404; }
    location ~* \.(sqlite|sqlite-wal|sqlite-shm|env|md|log)\$ { return 404; }

    # PWA files must always be fresh so app updates arrive
    location = /sw.js { add_header Cache-Control "no-cache"; try_files \$uri =404; }
    location = /manifest.webmanifest {
        default_type application/manifest+json;
        add_header Cache-Control "no-cache";
        try_files \$uri =404;
    }
    location /assets/ {
        add_header Cache-Control "public, max-age=604800";
        try_files \$uri \$uri/ =404;
    }

    location / {
        try_files \$uri \$uri/ =404;
    }

    location ~ \.php\$ {
        # snippets/fastcgi-php.conf already does "try_files \$fastcgi_script_name =404"
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:$SOCK;
        fastcgi_read_timeout 60s;
    }

    gzip on;
    gzip_types text/css application/javascript application/json image/svg+xml application/manifest+json;
}
NGINX
    write_ws_snippet
    ln -sf /etc/nginx/sites-available/connex /etc/nginx/sites-enabled/connex
    [ "$KEEP_SITES" = "no" ] && rm -f /etc/nginx/sites-enabled/default
    if ! nginx -t -q 2>/tmp/connex-nginx-test.log; then
        # Never leave a broken config behind — it would block reloads for every other site.
        rm -f /etc/nginx/sites-enabled/connex
        cat /tmp/connex-nginx-test.log >&2
        die "nginx-Konfiguration ist fehlerhaft. Die CONNEX-Seite wurde wieder deaktiviert, andere Seiten laufen unverändert."
    fi
    systemctl enable --now nginx >/dev/null 2>&1
    systemctl reload nginx
    ok "nginx-Seite 'connex' aktiv"
else
    step "Apache einrichten"
    [ "$KEEP_SITES" = "no" ] && { a2dismod -q "php$PHPV" >/dev/null 2>&1 || true; }
    a2enmod -q proxy_fcgi setenvif headers rewrite >/dev/null
    cat > /etc/apache2/sites-available/connex.conf <<APACHE
# CONNEX — generated by install.sh
<VirtualHost *:$PORT>
    ServerName $DOMAIN
    DocumentRoot $WEBROOT

    <Directory $WEBROOT>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    <DirectoryMatch "^$WEBROOT/(includes|data)">
        Require all denied
    </DirectoryMatch>
    <FilesMatch "\.php\$">
        SetHandler "proxy:unix:$SOCK|fcgi://localhost"
    </FilesMatch>

    LimitRequestBody 50331648
    ErrorLog \${APACHE_LOG_DIR}/connex-error.log
    CustomLog \${APACHE_LOG_DIR}/connex-access.log combined
</VirtualHost>
APACHE
    [ "$KEEP_SITES" = "no" ] && { a2dissite -q 000-default >/dev/null 2>&1 || true; }
    grep -qxF "Listen $PORT" /etc/apache2/ports.conf || echo "Listen $PORT" >> /etc/apache2/ports.conf
    a2ensite -q connex >/dev/null
    apachectl -t 2>/dev/null || die "Apache-Konfiguration ist fehlerhaft."
    systemctl enable --now apache2 >/dev/null 2>&1
    systemctl reload apache2
    ok "Apache-Seite 'connex' aktiv"
fi

fix_permissions

# ---------- firewall ----------
if command -v ufw >/dev/null && ufw status | grep -q "Status: active"; then
    step "Firewall öffnen"
    ufw allow "$PORT"/tcp >/dev/null; [ "$PORT" = "80" ] && ufw allow 443/tcp >/dev/null
    ok "Port $PORT$( [ "$PORT" = "80" ] && echo " und 443") freigegeben"
fi

# ---------- HTTPS ----------
if [ "$SSL" = "yes" ]; then
    step "HTTPS-Zertifikat (Let's Encrypt)"
    if certbot "--$WEBSERVER" -d "$DOMAIN" --non-interactive --agree-tos -m "$EMAIL" --redirect --quiet; then
        ok "HTTPS aktiv, Zertifikat erneuert sich automatisch"
    else
        warn "Zertifikat fehlgeschlagen. Zeigt die Domain (DNS A-Record) auf diesen Server?"
        warn "Später nachholen mit: sudo certbot --$WEBSERVER -d $DOMAIN"
        sed -i "s|^APP_URL=https://|APP_URL=http://|" "$DIR/.env"
    fi
fi

# ---------- daily backup ----------
step "Tägliches Backup einrichten"
mkdir -p /var/backups/connex
chmod 700 /var/backups/connex
cat > /etc/cron.daily/connex-backup <<CRON
#!/bin/sh
# CONNEX daily backup — keeps 14 days in /var/backups/connex
set -e
STAMP=\$(date +%F)
OUT=/var/backups/connex
. $DIR/.env 2>/dev/null || true
if [ "\${DB_DRIVER:-sqlite}" = "mysql" ]; then
    mysqldump --single-transaction connex | gzip > "\$OUT/db-\$STAMP.sql.gz"
else
    sqlite3 "$DATA/connex.sqlite" ".backup '\$OUT/db-\$STAMP.sqlite'" && gzip -f "\$OUT/db-\$STAMP.sqlite"
fi
tar -czf "\$OUT/uploads-\$STAMP.tar.gz" -C "$DATA" uploads
find "\$OUT" -type f -mtime +14 -delete
CRON
chmod 755 /etc/cron.daily/connex-backup
ok "Backups landen täglich in /var/backups/connex (14 Tage)"

# ---------- automatic updates + live updates ----------
setup_autoupdate
setup_live
setup_turn
setup_jobs
setup_platform

# ---------- smoke test ----------
step "Funktionstest"
sleep 1
# With HTTPS, plain HTTP only redirects — so test the real HTTPS site locally.
if grep -q '^APP_URL=https' "$DIR/.env"; then
    probe() { curl -sk -m 20 --resolve "$DOMAIN:443:127.0.0.1" "$@"; }
    URL="https://$DOMAIN/"
else
    probe() { curl -s -m 20 -H "Host: $DOMAIN" "$@"; }
    URL="http://127.0.0.1:$PORT/"
fi
CODE=$(probe -o /dev/null -w '%{http_code}' "$URL" || true)
API=$(probe "${URL}api/me.php" || true)
LEAK=$(probe -o /dev/null -w '%{http_code}' "${URL}includes/config.php" || true)
[ "$CODE" = "200" ] && ok "Startseite antwortet ($CODE)" || warn "Startseite antwortet mit $CODE"
echo "$API" | grep -q loggedIn && ok "PHP + Datenbank funktionieren" || warn "API antwortet nicht wie erwartet: $(echo "$API" | head -c 200)"
[ "$LEAK" = "404" ] || [ "$LEAK" = "403" ] && ok "Interne Ordner sind geschützt" || warn "includes/ ist erreichbar ($LEAK) – Konfiguration prüfen!"

SCHEME=$(grep -q '^APP_URL=https' "$DIR/.env" && echo https || echo http)
cat <<EOF

${G}${B}✔ CONNEX ist installiert!${N}

  Öffne ${B}$SCHEME://$DOMAIN$PORT_SUFFIX/account/register/${N}
  → Das ${B}erste Konto${N}, das du registrierst, wird automatisch ${B}Admin${N}.

  Danach unter Bereiche → Administration → Einstellungen:
    • Schul-Code setzen, damit sich nur Schüler:innen registrieren können
    • Impressum/Datenschutz: Platzhalter in web/legal/ ausfüllen

  Konfiguration:  $DIR/.env
  Backups:        /var/backups/connex
  Updates:        $([ "$AUTOUPDATE" = yes ] && echo "automatisch alle 10 Min. von GitHub (jetzt prüfen: sudo connex-autoupdate)" || echo "sudo bash $DIR/install.sh update")
EOF
[ "$SCHEME" = "http" ] && echo "  ${Y}Ohne HTTPS funktioniert die App-Installation am Handy nicht.${N}"
echo
