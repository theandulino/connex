# Produktionsserver

> Was hier steht, folgt aus `install.sh` und `bin/`. Punkte, die **nur auf dem Server** eingerichtet sind und
> sich aus dem Repository nicht ablesen lassen, sind mit ⚠️ markiert – bitte bei Änderungen am Server hier nachtragen.

## Überblick

```text
Browser / App ──HTTPS──▶ Cloudflare ──HTTPS──▶ Hetzner-VPS (Nürnberg)
                                               ├─ nginx  :80/:443   → PHP-FPM-Pool "connex" (/run/php/connex.sock)
                                               │   └─ /ws           → connex-ws (127.0.0.1:8090, WebSocket)
                                               ├─ coturn :3478 (+ TCP 8080)  ← Videocall-Relay, direkt (nicht über Cloudflare)
                                               ├─ systemd-Timer: connex-autoupdate (10 min), connex-jobs (5 min)
                                               └─ cron.daily: connex-backup → /var/backups/connex
GitHub theandulino/connex (main) ◀── git fetch alle 10 min ── connex-autoupdate
```

| | |
|---|---|
| Domain | `lbs1-salzburg.connex.schule` |
| Hoster | Hetzner Online GmbH, VPS im Rechenzentrum Nürnberg (laut Datenschutzerklärung) |
| Vor dem Server | Cloudflare (Proxy, TLS, Schutz vor Angriffen) |
| Betriebssystem | Debian 12+ / Ubuntu 22.04+ (das unterstützt `install.sh`) |
| Webserver | nginx (Standard von `install.sh`) |
| PHP | PHP-FPM ≥ 8.1, eigener Pool `connex` |
| Datenbank | SQLite in `/var/www/connex/web/data/connex.sqlite` (Standard). MariaDB ist vorbereitet, siehe [Umzug auf MariaDB](#umzug-sqlite--mariadb) |
| Mail | SMTP2GO (API), nur für „Passwort vergessen“ |
| Code-Ordner | `/var/www/connex` (Git-Checkout von `main`) |

⚠️ Nicht im Repo: Cloudflare-Konfiguration (SSL-Modus, Caching-Regeln), DNS-Einträge, Hetzner-Cloud-Firewall,
die tatsächliche `.env` (enthält Geheimnisse), die Backup-Kopie auf den eigenen Server in Österreich.

## Pfade auf dem Server

| Pfad | Inhalt | Besitzer / Rechte |
|---|---|---|
| `/var/www/connex` | Code (Git-Checkout) | `root:www-data`, Dateien 644, Ordner 755 – PHP kann den Code **nicht** ändern |
| `/var/www/connex/.env` | Konfiguration mit Geheimnissen | `root:www-data` 640 |
| `/var/www/connex/web/data/` | Datenbank + alle Uploads + Schlüssel | `www-data` 770 |
| `web/data/live.key` | Geheimnis für WebSocket-Token, Signaturen, TOTP-Verschlüsselung | 600 – **nie verlieren** (sonst sind alle 2FA-Einrichtungen ungültig) |
| `web/data/vapid.json` | Schlüsselpaar für Push-Benachrichtigungen | 600 – bei Verlust müssen alle Geräte Push neu einschalten |
| `web/.well-known/assetlinks.json` | Android-App-Verknüpfung, geschrieben von Admin → Einstellungen | `www-data` |
| `/etc/connex/connex.conf` | Einstellungen der Installation (DIR, BRANCH, DOMAIN, PORT, AUTOUPDATE) – gelesen von `update` und `connex-autoupdate` | root |
| `/etc/php/<v>/fpm/pool.d/connex.conf` | PHP-Pool | root |
| `/etc/nginx/sites-available/connex` | nginx-Seite (von certbot um HTTPS ergänzt) | root |
| `/etc/nginx/snippets/connex-ws.conf` | Weiterleitung `/ws` → WebSocket-Dienst | root |
| `/var/lib/connex-sessions` | PHP-Sessions (30 Tage) | `www-data` 700 |
| `/var/lib/connex/skip-commit` | Commit, dessen Update fehlgeschlagen ist (wird nicht erneut versucht) | root |
| `/var/backups/connex` | Backups (14 Tage) | root 700 |
| `/usr/local/bin/connex-autoupdate` | Update-Skript (wird von `install.sh` erzeugt) | root |

## Dienste

| Dienst | Was | Prüfen / Log |
|---|---|---|
| `nginx` | Webserver | `nginx -t`, `/var/log/nginx/` |
| `php<v>-fpm` | PHP, Pool `connex` (`pm = ondemand`, max. 12 Prozesse, Uploads bis 16 MB, `open_basedir` auf den Code-Ordner) | `journalctl -u php8.x-fpm` |
| `connex-ws` | WebSocket für Live-Updates, Chat-„schreibt…“, Videocall-Signalisierung (`bin/connex-ws.php`) | `systemctl status connex-ws`, `journalctl -u connex-ws`, `curl http://127.0.0.1:8090/health` |
| `connex-jobs.timer` | alle 5 min: Termin-Erinnerungen, Stundenplan-Änderungen aus WebUntis (`bin/connex-jobs.php`) | `journalctl -u connex-jobs` |
| `connex-autoupdate.timer` | alle 10 min: neue Version von GitHub holen | `/var/log/connex-update.log` |
| `coturn` | TURN-Relay für Videocalls auf Port 3478 (UDP/TCP) | `journalctl -u coturn` |
| `connex-turn-web` | zweites TURN auf **TCP 8080** für strenge Netze (Schul-WLAN) | `journalctl -u connex-turn-web` |
| `/etc/cron.daily/connex-backup` | nächtliches Backup | `/var/log/connex-backup.log` |

Fällt `connex-ws` aus, funktioniert CONNEX weiter: Seiten fragen dann alle 4 Sekunden nach Änderungen (`/api/?action=pulse`).
Nur Videocalls brauchen den Dienst.

## Ports und Firewall

| Port | Wofür | Von außen |
|---|---|---|
| 80, 443 TCP | nginx (über Cloudflare) | ja |
| 3478 UDP+TCP | TURN | ja, **direkt** (nicht über Cloudflare – `TURN_HOST` ist die öffentliche IPv4 des Servers) |
| 8080 TCP | TURN für strenge Netze | ja |
| 49160–49660 UDP | TURN-Relay (coturn) | ja |
| 49661–49960 UDP | TURN-Relay (connex-turn-web) | ja |
| 8090 TCP | WebSocket-Dienst | nein, nur 127.0.0.1 (nginx leitet `/ws` weiter) |
| 8091 UDP | Signal PHP → WebSocket-Dienst | nein, nur 127.0.0.1 |

`install.sh` öffnet die Ports in `ufw`, wenn ufw aktiv ist. ⚠️ Eine **Hetzner-Cloud-Firewall** muss man in der
Hetzner-Konsole selbst passend einstellen.

**Cloudflare:** CONNEX erkennt die echte Besucher-IP nur über `CF-Connecting-IP`, und nur wenn die Anfrage
wirklich aus einem Cloudflare-Netz kommt (Liste in `web/includes/security.php` → `CLOUDFLARE_NETS`).
Ändert Cloudflare seine IP-Bereiche, muss die Liste aktualisiert werden, sonst zählen die Login-Sperren
alle Besucher als eine IP. WebSocket-Verbindungen schickt der Browser alle 25 s einen Ping, damit Cloudflare
(Leerlauf-Limit 100 s) sie nicht schließt.

## Automatisches Deployment

Der Server **holt** sich neue Versionen selbst (Pull, kein Webhook, keine GitHub Action):

1. `connex-autoupdate.timer` startet alle 10 Minuten (±60 s) `/usr/local/bin/connex-autoupdate`.
2. Das Skript nimmt eine Sperre (`/run/connex-update.lock`), macht `git fetch origin main` in `/var/www/connex`.
3. Gleicher Commit wie lokal → Ende. Commit steht in `/var/lib/connex/skip-commit` (ist schon einmal gescheitert) → Ende.
4. Wurden im Code-Ordner Dateien **direkt auf dem Server geändert**, wird das Update übersprungen (Log-Eintrag).
5. Sicherung der SQLite-Datenbank nach `/var/backups/connex/pre-update-<Datum>.sqlite.gz`.
6. `git reset --hard <neuer Commit>`, dann `install.sh update --no-pull`: Berechtigungen setzen, PHP/nginx neu laden,
   WebSocket-Dienst, TURN, Jobs, Backup und Updater neu schreiben, **Datenbank-Migrationen laufen sofort**.
7. Gesundheitsprüfung: `https://<domain>/api/me.php` (lokal aufgelöst) muss `"loggedIn"` enthalten.
8. Klappt das nicht: **Rollback** auf den alten Commit, `install.sh update --no-pull`, der neue Commit wird in
   `skip-commit` gemerkt. Erst ein **neuerer** Commit auf `main` wird wieder versucht.

Folgen für die Arbeit:

- **Alles, was auf `main` landet, ist spätestens nach ~11 Minuten live.** Unfertiges gehört auf einen Branch.
- Datenbank-Migrationen laufen beim Update automatisch. Ein Rollback des Codes macht eine Migration **nicht** rückgängig –
  Migrationen deshalb immer so schreiben, dass auch der alte Code mit der neuen Struktur läuft (nur Spalten/Tabellen hinzufügen).
- Die Gesundheitsprüfung testet nur, ob PHP und die Datenbank antworten – ein Fehler auf einer einzelnen Seite wird **nicht** erkannt.
- `install.sh` selbst wird bei jedem Update neu ausgeführt; Änderungen daran wirken also auch automatisch.

Von Hand:

```bash
sudo connex-autoupdate                 # jetzt nach Updates suchen
tail -f /var/log/connex-update.log     # Verlauf
git -C /var/www/connex log -1 --oneline   # welche Version läuft
sudo rm /var/lib/connex/skip-commit    # gescheiterten Commit doch noch einmal versuchen
sudo bash /var/www/connex/install.sh update   # Update ohne Timer (holt selbst von GitHub)
```

> Das Repository hieß früher `theandulino/connex.github.io`. `install.sh update` stellt die Git-Adresse einer
> bestehenden Installation automatisch auf `https://github.com/theandulino/connex.git` um (prüfen: `git -C /var/www/connex remote -v`).

## Backups

**Nächtlich** (`/etc/cron.daily/connex-backup` → `bin/connex-backup.sh`): ein Archiv
`/var/backups/connex/connex-JJJJ-MM-TT-HHMMSS.tar.gz` mit

- der Datenbank (konsistente Kopie per `sqlite3 .backup`, bei MySQL `mysqldump`),
- allen Dateien aus `web/data/` (Uploads, Chat-Fotos/-Sprachnachrichten, Profilbilder, Lernmaterial, `live.key`, `vapid.json`) ohne Cache/Temp,
- der `.env`.

Jedes Archiv wird beim Erstellen geprüft (`PRAGMA integrity_check`, Anzahl Konten/Dateien). Aufbewahrung 14 Tage
(`BACKUP_KEEP_DAYS`), ebenso die `pre-update-*`-Sicherungen.

⚠️ Laut Datenschutzerklärung liegt eine **Kopie der Backups verschlüsselt übertragen auf einem eigenen Server in Österreich**.
Das ist nicht im Repository eingerichtet – wie die Kopie läuft (rsync/cron, Zielserver), bitte hier eintragen.

```bash
sudo bash /var/www/connex/bin/connex-backup.sh                         # Backup jetzt
sudo bash /var/www/connex/bin/connex-backup.sh check  /var/backups/connex/connex-….tar.gz
sudo bash /var/www/connex/bin/connex-backup.sh restore /var/backups/connex/connex-….tar.gz
```

`restore` (nur SQLite) verschiebt die aktuellen Daten vorher nach `/var/backups/connex/vor-restore-<Datum>` und legt die
`.env` aus dem Backup als `.env.aus-backup` daneben (die aktuelle `.env` bleibt).

## Neu aufsetzen (frischer Server)

```bash
# DNS-A-Record (bzw. Cloudflare) zeigt auf den neuen Server
git clone https://github.com/theandulino/connex.git /root/connex
sudo bash /root/connex/install.sh --domain lbs1-salzburg.connex.schule --email <adresse> -y
```

Danach:

1. Backup zurückspielen: `sudo bash /var/www/connex/bin/connex-backup.sh restore <archiv>` – oder als erste Person registrieren (wird Admin).
2. `.env` ergänzen: `SMTP2GO_API_KEY`, `MAIL_FROM` (siehe [konfiguration.md](konfiguration.md)), dann `sudo bash /var/www/connex/install.sh update`.
3. Hetzner-Firewall für die TURN-Ports öffnen, Cloudflare prüfen.
4. Android-App: Admin → Einstellungen → Android-App die Fingerabdrücke neu speichern (falls kein Backup).

`install.sh --help` zeigt alle Optionen (`--db mysql`, `--webserver apache`, `--port`, `--no-autoupdate`, …).

## Umzug SQLite → MariaDB

Vorbereitet, aber (Stand dieser Doku) nicht vollzogen:

1. MariaDB installieren, Datenbank `connex` (utf8mb4) und Benutzer anlegen.
2. In `.env`: `DB_DRIVER=mysql`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`.
3. Einmal eine Seite aufrufen oder `install.sh update` → CONNEX legt die Tabellen an.
4. `sudo -u www-data php /var/www/connex/bin/connex-sqlite-to-mysql.php /var/www/connex/web/data/connex.sqlite`
   (kopiert jede Zeile mit ID und vergleicht am Ende die Zeilenzahlen).

Achtung: Die Sicherung vor jedem Auto-Update (`pre-update-*`) gibt es nur für SQLite; das nächtliche Backup kann beides.

## Benachrichtigungen

Schlägt ein Auto-Update fehl (Rollback) oder das nächtliche Backup, bekommen alle Admins einen Push und – wenn sie eine
E-Mail-Adresse im Profil haben und der Mailversand eingerichtet ist – eine E-Mail. Von Hand testen:

```bash
sudo -u www-data php /var/www/connex/bin/connex-notify.php "Test" "Nur ein Test"
```

## Fehlersuche

| Problem | Nachsehen |
|---|---|
| Seite zeigt „Die Datenbank ist gerade nicht erreichbar“ | PHP-Fehlerlog (`journalctl -u php8.x-fpm`), Rechte auf `web/data/`; kurz `APP_DEBUG=1` in `.env` zeigt die Meldung |
| Update kommt nicht an | `/var/log/connex-update.log`; „Dateien wurden direkt geändert“ → `git -C /var/www/connex status`; gescheiterter Commit → `skip-commit` |
| Live-Updates/Chat langsam (4-s-Takt) | `systemctl status connex-ws`, `curl 127.0.0.1:8090/health`, `LIVE_WS=1` in `.env`? |
| Videocall ohne Bild | `systemctl status coturn connex-turn-web`, Hetzner-Firewall (3478, 8080, 49160–49960 UDP), `TURN_HOST` = öffentliche IPv4 |
| Keine Erinnerungen / Stundenplan-Pushes | `systemctl list-timers connex-jobs.timer`, `journalctl -u connex-jobs`, von Hand: `sudo -u www-data php bin/connex-jobs.php --force` |
| E-Mails kommen nicht an | `sudo -u www-data php /var/www/connex/bin/connex-mail-test.php du@example.com`, Absender-Domain in SMTP2GO verifiziert? |
| „Zu viele Fehlversuche“ für alle | IP-Erkennung hinter Cloudflare kaputt → `CLOUDFLARE_NETS` prüfen |
| Admin kommt nicht mehr rein (2FA-Handy weg) | anderer Admin: Admin → Benutzer → „2FA zurücksetzen“. Kein anderer Admin: `sqlite3 web/data/connex.sqlite "UPDATE users SET totp_secret=NULL, totp_recovery=NULL, totp_last=NULL WHERE username='…'"` |
