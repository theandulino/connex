# Datei-Referenz

Jede Datei im Repository mit kurzer Beschreibung. Bilder ohne Beschreibung sind selbsterklärend.

## Root

| Datei | Beschreibung |
|---|---|
| `README.md` | Projektbeschreibung, Schnellstart |
| `CHANGELOG.md` | alle Versionen mit ihren Neuerungen; erscheint in der App unter Hilfe → Was ist neu |
| `.env.example` | Vorlage der Konfiguration ([konfiguration.md](konfiguration.md)) |
| `.gitignore` | ignoriert `.env`, `web/data/*` (außer `.htaccess`), `web/.well-known/assetlinks.json` |
| `.gitattributes` | Zeilenenden: `.sh` LF, `.bat` CRLF, PNG binär |
| `install.sh` | **Server-Installer und Updater** (nginx/Apache, PHP-FPM-Pool, SQLite/MariaDB, Let's Encrypt, WebSocket-Dienst, TURN, Jobs, Backup, Auto-Update). `install` / `update`, `--help` |
| `router.php` | Router für den PHP-Entwicklungsserver (sperrt `includes/`, `data/`, Punkt-Dateien) |
| `start-local.sh` / `start-local.bat` | lokaler Start für macOS/Linux bzw. Windows |
| `index.html` | **alte statische Startseite** aus der GitHub-Pages-Zeit (wird vom Server nicht ausgeliefert, Document Root ist `web/`) |
| `tests/smoke.sh` | Smoke-Test: Syntax, alle Seiten pro Rolle, wichtigste Regeln (siehe [entwicklung.md](entwicklung.md)) |
| `.github/workflows/check.yml` | GitHub Action: führt den Smoke-Test bei jedem Pull Request aus |
| `.claude/launch.json` | Startkonfiguration für Claude Code (`php -S localhost:8000`) |

## `bin/` – Kommandozeile (nie über das Web erreichbar)

| Datei | Beschreibung |
|---|---|
| `connex-ws.php` | WebSocket-Server in reinem PHP: Live-Updates, „schreibt …“, Videocall-Signalisierung; systemd-Dienst `connex-ws` |
| `connex-jobs.php` | Hintergrund-Aufgaben alle 5 min: Termin-Erinnerungen, Stundenplan-Änderungen; `--force`, `--days=N` |
| `connex-backup.sh` | Backup (`backup`), Prüfen (`check DATEI`), Wiederherstellen (`restore DATEI`) |
| `connex-mail-test.php` | Test-E-Mail mit den aktuellen Einstellungen |
| `connex-notify.php` | Push + E-Mail an alle Admins (vom Auto-Update bei Rollback und vom Backup bei Fehlern) |
| `connex-sqlite-to-mysql.php` | Umzug aller Daten von SQLite nach MySQL/MariaDB mit Zeilenvergleich |

## `docs/` und `store/`

| Datei | Beschreibung |
|---|---|
| `docs/*.md` | diese Dokumentation |
| `store/icon-512.png`, `store/feature-graphic.png`, `store/screenshots/play-*.png` | Grafiken für den Play-Store-Eintrag (Demo-Personen) |

## `web/` – Document Root

| Datei | Beschreibung |
|---|---|
| `.htaccess` | Apache: Sperren, MIME-Typ für das Manifest, Cache-Header, Upload-Limits |
| `index.php` | öffentliche Startseite mit Anmeldeformular (angemeldet: „Zur App“) |
| `offline.html` | Seite, wenn offline und keine Kopie im Cache ist |
| `manifest.webmanifest` | PWA-Manifest |
| `sw.js` | Service Worker (Cache, Offline, Push) |
| `data/.htaccess` | `Require all denied` – der Rest von `data/` ist nicht im Repository |

### `web/includes/` – gemeinsamer PHP-Code (gesperrt)

| Datei | Beschreibung |
|---|---|
| `bootstrap.php` | Einstieg jeder Seite: Konfiguration, alle Includes, Header, Session, CSRF, `APP_VERSION` |
| `config.php` | `.env` lesen, `config()` |
| `helpers.php` | `e()`, `url()`, `redirect()`, `input()`, `json_out()`, CSRF, Flash, Zeitformate, `rich_text()`, Klassenliste, Konstanten (Fächer, Rollen, Farben) |
| `db.php` | Datenbank-Klasse (SQLite/MySQL), `q_*`, `setting()`, **Migrationen v1–v23** |
| `auth.php` | angemeldete Person, Rollen, Login/Logout, Reset-Link, Freundschaften, Badge-Zähler |
| `security.php` | echte IP hinter Cloudflare, Rate-Limits, Content-Security-Policy |
| `layout.php` | Seitenrahmen (`layout_start`/`layout_end`), Avatare, Rollen-Badges, leere Zustände |
| `icons.php` | Inline-SVG-Icons (`icon('name')`) |
| `mail.php` | E-Mail über SMTP2GO oder `mail()` |
| `social.php` | Feed: Beiträge, Fotos, Umfragen, Kommentare rendern |
| `images.php` | Bilder speichern (drehen, verkleinern, EXIF entfernen, WebP), Dateien löschen |
| `materials.php` | Lernmaterial-Uploads prüfen und speichern, Listeneintrag |
| `books.php` | digi4school-Links, Bücher, generierte Cover |
| `untis.php` | WebUntis (Gastzugang + iCal), Cache, „Jetzt / Als Nächstes“ |
| `termine.php` | Terminarten, Speiseplan-Mahlzeiten, Termine einer Person |
| `chat.php` | Einzel- und Gruppenchats, automatische Gruppen, Zustellung, Reaktionen, Antworten, Sprachnachrichten |
| `live.php` | Live-Updates, WebSocket-Token/-Signale, TURN-Zugangsdaten |
| `push.php` | Web Push (VAPID, Verschlüsselung, Versand) |
| `worksheets.php` | Arbeitsblätter: Felder, Auswertung, PDF-Umwandlung, Abgabe-Termin |
| `export.php` | „Meine Daten herunterladen“ als ZIP |
| `grades.php` | Noten: Werte einlesen, Durchschnitt/Punkte/Notenspiegel berechnen, offene Aufgaben |
| `courses.php` | Lehrgänge: Zuordnung Klasse → Lehrgang, Filter für Inhalte und Personen, Auswahlfeld für Lehrkräfte |
| `moderation.php` | Meldungen, Verwarnungen/Sperren (Gründe, Popup, Sperr-Hinweis, automatisches Ende) und Admin-Protokoll |
| `microsoft.php` | Anmeldung mit Microsoft (OpenID Connect): Start, Rücksprung prüfen, Konto finden/anmelden |
| `totp.php` | Zwei-Faktor-Anmeldung, Wiederherstellungscodes, QR-Code-Generator |

### `web/api/`

| Datei | Beschreibung |
|---|---|
| `index.php` | JSON-API (Login nötig), `?action=`: `pulse`, `badges`, `read`, `messages`, `send`, `send_file`, `react`, `unsend`, `pin`, `chatfile`, `like`, `vote`, `download`, `avatar`, `image`, `push_subscribe`, `push_unsubscribe`, `push_log` |
| `me.php` | wer ist angemeldet (für die statische Startseite und die Gesundheitsprüfung des Auto-Updates) |

### `web/account/`

| Datei | Beschreibung |
|---|---|
| `index.php` | leitet zu MyLBS |
| `login/index.php` | Anmeldung |
| `login/code/index.php` | zweiter Schritt (2FA) |
| `report/index.php` | „Melden“-Formular |
| `notice/index.php` | „Verstanden“ im Verwarnungs-Popup |
| `microsoft/index.php` | Anmeldung mit Microsoft: Start, Rücksprung (Redirect-URI), neues Konto / Konto verbinden |
| `register/index.php` | Registrierung |
| `forgot-password/index.php` | Passwort zurücksetzen |
| `logout/index.php` | Abmelden (POST) |
| `feedback/index.php` | Feedback-Formular |

### `web/home/`

| Datei | Beschreibung |
|---|---|
| `index.php` | Feed |
| `app/index.php` | Bereiche (Kachel-Übersicht) |
| `app/admin/index.php` | Admin: Übersicht |
| `app/admin/overview/index.php` | Admin: Benutzer (mit Mehrfachauswahl), Meldungen, Feedback, Beiträge, Protokoll |
| `app/admin/settings/index.php` | Admin: Einstellungen, Microsoft, Android-App |
| `app/admin/lehrgaenge/index.php` | Admin: Lehrgänge (Termine, Klassen, Trennung) |
| `app/admin/statistik/index.php` | Admin: Statistik pro Lehrgang/Klasse, CSV-Export |
| `app/arbeitsblaetter/index.php` | Arbeitsblätter |
| `app/assets/index.php` | Lernmaterial |
| `app/books/index.php` | Schulbücher |
| `app/brett/index.php` | Schwarzes Brett |
| `app/karteikarten/index.php` | Karteikarten |
| `app/lernhilfe/index.php` | Lernhilfe-Liste |
| `app/lernhilfe/call/index.php` | Videocall |
| `app/bewertung/index.php` | Noten: Notenbücher, Listen- und Einzelbewertung, Einstellungen, Export; „Meine Noten“ mit Notenkalkulator |
| `app/noten/index.php` | Notenrechner (nur im Browser) |
| `app/speiseplan/index.php` | Speiseplan |
| `app/termine/index.php` | Termine |
| `app/timer/index.php` | Lern-Timer |
| `app/mylbs/index.php` | MyLBS |
| `app/mylbs/profile/index.php` | Profil einer Person |
| `app/mylbs/settings/index.php` | Einstellungen, 2FA, Export, Konto löschen |
| `app/mylbs/mylessons/index.php` | Stundenplan |
| `app/mylbs/friends/index.php` | Freunde und Anfragen |
| `app/mylbs/friends/add/index.php` | Personen suchen |
| `app/mylbs/friends/remove/index.php` | Freundschaft beenden |
| `app/mylbs/friends/chat/index.php` | Chats und Gruppen |

### Weitere Seiten

| Datei | Beschreibung |
|---|---|
| `help/index.php` | Hilfe mit Schritt-für-Schritt-Anleitungen |
| `help/neu/index.php` | „Was ist neu“: zeigt `CHANGELOG.md` an |
| `install/index.php` | „App installieren“ |
| `legal/index.php` | Übersicht Rechtliches |
| `legal/impressum/index.php` | Impressum |
| `legal/datenschutz/index.php` | Datenschutzerklärung |
| `legal/terms-of-service/index.php` | Nutzungsbedingungen |
| `legal/verantwortliche/index.php` | Verantwortliche + Liste der Admins und Lehrkräfte |
| `share/index.php` | Teilen-Ziel der App |
| `open/index.php` | `web+connex:`-Links |
| `widgets/news-data.php`, `widgets/news-template.json` | Windows-Widget (Daten + Adaptive-Card-Vorlage) |
| `assets/index.php` | leitet zu `/home/app/assets/` |
| `assets/lesson-material/class/index.php` | Lernmaterial nach Klasse |

### `web/assets/`

| Datei | Beschreibung |
|---|---|
| `css/home.css` | das gesamte Design |
| `js/app.js` | allgemeines JavaScript (Live, Chat, Lightbox, Push, Installieren, …) |
| `js/call.js` | WebRTC-Videocalls |
| `js/study.js` | Karteikarten lernen, Notenrechner, Timer |
| `js/worksheet.js` | Arbeitsblatt-Editor und Ausfüllen |
| `icons/` | App-Icons (SVG, 32–512 px, maskable, Apple, Benachrichtigungs-Badge) |
| `screenshots/` | Screenshots für das Manifest (Installationsdialog) |
