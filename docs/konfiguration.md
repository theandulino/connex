# Konfiguration (`.env`)

Die `.env` liegt im Repository-Root (auf dem Server `/var/www/connex/.env`, Rechte `root:www-data 640`) und ist in
`.gitignore` – **niemals committen**. Vorlage: `.env.example`. Gelesen wird zuerst eine echte Umgebungsvariable,
dann `.env` im Root, dann `web/.env` (`web/includes/config.php`). Werte ohne Anführungszeichen, keine Leerzeichen um `=`.

Nach einer Änderung auf dem Server reicht meist das nächste Laden der Seite. Für `LIVE_WS`, `WS_*`, `TURN_*` einmal
`sudo bash /var/www/connex/install.sh update` (startet die Dienste neu).

## App

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `APP_URL` | – | öffentliche Adresse, z. B. `https://lbs1-salzburg.connex.schule`. Für Links in E-Mails, Push (VAPID `sub`), Widget. `install.sh` setzt sie |
| `APP_BASE` | leer | Unterordner, falls CONNEX nicht an der Domain-Wurzel läuft (z. B. `/connex`) |
| `APP_TIMEZONE` | `Europe/Vienna` | Zeitzone |
| `APP_DEBUG` | `0` | `1` zeigt PHP-Fehler – **nie in Produktion** |

## Datenbank

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `DB_DRIVER` | `sqlite` | `sqlite` oder `mysql` |
| `DATA_DIR` | `web/data` | Ordner für Datenbank, Uploads und Schlüssel |
| `DB_PATH` | `DATA_DIR/connex.sqlite` | SQLite-Datei |
| `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS` | `127.0.0.1`, `3306`, `connex`, `connex`, – | nur für `mysql` |

## E-Mail

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `MAIL_FROM` | `noreply@<host>` | Absender; die Domain muss bei SMTP2GO verifiziert sein |
| `MAIL_FROM_NAME` | `CONNEX` | Absendername |
| `SMTP2GO_API_KEY` | leer | mit Schlüssel: Versand über die SMTP2GO-API; ohne: PHP `mail()` (braucht einen Mailserver) |

Testen: `sudo -u www-data php bin/connex-mail-test.php du@example.com`

## Anmeldung mit Microsoft

Anleitung: [microsoft-login.md](microsoft-login.md). Ohne `MS_CLIENT_ID` und `MS_CLIENT_SECRET` ist die Funktion aus.

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `MS_CLIENT_ID` | leer | Anwendungs-ID der App-Registrierung in Microsoft Entra |
| `MS_CLIENT_SECRET` | leer | geheimer Clientschlüssel (läuft ab – Datum notieren!) |
| `MS_TENANT` | `lbs1.salzburg.at` | Mandant (Domain oder ID); nur dessen Konten kommen herein |
| `MS_ALLOWED_DOMAINS` | `lbs1.salzburg.at` | erlaubte E-Mail-Domains, kommagetrennt |

## WebUntis

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `UNTIS_SERVER` | `lbs1-salzburg.webuntis.com` | voreingestellte Schule |
| `UNTIS_SCHOOL` | `lbs1-salzburg` | Login-Name der Schule in WebUntis |
| `UNTIS_SCHOOL_NAME` | `LBS 1 Salzburg` | Anzeigename |
| `UNTIS_SCHOOL_SEARCH` | `https://mobile.webuntis.com/ms/schoolquery2` | Schulsuche |
| `UNTIS_DEV_HOSTS` | leer | nur Entwicklung: weitere erlaubte Hosts (kommagetrennt, auch `http`) |

## Live-Updates (WebSocket)

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `LIVE_WS` | `0` | `1` = Browser verbinden sich per WebSocket. `install.sh` setzt das automatisch auf `1`, wenn der Dienst läuft, sonst `0` |
| `WS_PORT` | `8090` | TCP-Port des Dienstes (nur localhost) |
| `WS_NOTIFY_PORT` | `8091` | UDP-Port für Signale von PHP (nur localhost) |
| `WS_URL` | `wss://<host>/ws` | abweichende öffentliche WebSocket-Adresse (wird auch in die CSP übernommen) |

## Videocalls (TURN)

Werden von `install.sh` automatisch gesetzt (`setup_turn`):

| Schlüssel | Bedeutung |
|---|---|
| `TURN_SECRET` | gemeinsames Geheimnis mit coturn (zufällig erzeugt) |
| `TURN_HOST` | **öffentliche IPv4** des Servers – nicht die Domain, weil Cloudflare kein TURN weiterleitet |
| `TURN_PORT` | `3478` |
| `TURN_ALT_PORT` | `8080` = zweites Relay auf TCP 8080 für strenge Netze, `0` = aus |

Ohne `TURN_HOST`/`TURN_SECRET` funktionieren Calls nur, wenn direkte Verbindungen möglich sind.

## Backup

| Schlüssel | Standard | Bedeutung |
|---|---|---|
| `BACKUP_DIR` | `/var/backups/connex` | Zielordner von `bin/connex-backup.sh` |
| `BACKUP_KEEP_DAYS` | `14` | Aufbewahrung in Tagen |

## Nicht mehr verwendet

`JITSI_URL` aus älteren Installationen kann in der `.env` stehen bleiben oder gelöscht werden – Lernhilfe-Calls laufen über eigenes WebRTC.
