# Architektur

## Aufbau in Kürze

- **Document Root ist `web/`.** Alles außerhalb (`bin/`, `install.sh`, `.env`) ist nie über das Web erreichbar.
- `web/includes/` und `web/data/` liegen im Document Root, werden aber von nginx (`location ~ ^/(includes|data)`),
  Apache (`.htaccess`) und dem lokalen `router.php` gesperrt. Zusätzlich sind `.sqlite`, `.env`, `.md`, `.log` und
  Punkt-Dateien (außer `.well-known`) gesperrt.
- Jede Seite = ein Ordner mit `index.php`. Es gibt keinen zentralen Router.
- Eine Datei pro Thema in `web/includes/`, alle werden von `bootstrap.php` geladen.

## Ablauf einer Anfrage

`require …/includes/bootstrap.php` macht der Reihe nach:

1. `APP_ROOT`, `APP_VERSION`, `.env` lesen (`config.php`: erst echte Umgebungsvariablen, dann `.env` im Repo-Root, dann `web/.env`).
2. `DATA_DIR`, `UPLOAD_DIR` festlegen, alle Includes laden.
3. Zeitzone, Fehleranzeige (`APP_DEBUG`).
4. Sicherheits-Header: `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`,
   `Permissions-Policy` (Kamera/Mikro/Standort aus – nur die Call-Seite erlaubt sie), `Strict-Transport-Security` bei HTTPS.
5. Session `connex_sid` (30 Tage, HttpOnly, SameSite=Lax, Secure bei HTTPS, strict mode).
6. **Bei POST:** zu großer Upload → verständliche Meldung; **CSRF-Prüfung** (Formularfeld `_csrf` oder Header `X-CSRF-Token`);
   `live_after_post()` wird für das Ende der Anfrage registriert.
7. `touch_last_seen()` (höchstens einmal pro Minute) für die „online“-Anzeige.

Die Datenbankverbindung entsteht erst beim ersten `q_*`-Aufruf (`db()`), dabei laufen offene **Migrationen** automatisch.

HTML-Seiten rufen `layout_start($titel, $optionen)` und `layout_end()` (`layout.php`). `layout_start` setzt die strenge
**Content-Security-Policy** (Skripte nur von der eigenen Domain oder mit Nonce), baut Desktop-Navigation, mobile App-Leiste,
Ankündigungs-Banner, Toasts und am Ende die Tab-Leiste (Feed · Bereiche · Chat · MyLBS). Außerdem hält es die
automatischen Chatgruppen aktuell (`chat_sync_class`).

## Rollen

| Rolle | `users.role` | Darf zusätzlich |
|---|---|---|
| Schüler:in | `user` | – |
| Lehrkraft | `teacher` | Schultermine, Speiseplan, Klassen-Schulbücher und digi4school-Klassenlinks, Arbeitsblätter erstellen, Klassenchat-Nachrichten anpinnen, alle Klassen in Termine sehen, Lehrkräfte-Gruppe |
| Admin | `admin` | alles von Lehrkräften + Administration (nur mit **Zwei-Faktor-Anmeldung**), fremde Beiträge/Kommentare/Nachrichten löschen |

Die erste registrierte Person wird Admin. Rollen vergibt ein Admin unter Administration → Benutzer.
Hilfsfunktionen: `is_admin()`, `is_teacher()` (Lehrkraft **oder** Admin), `require_login()`, `require_admin()`.

## Sicherheit

| Thema | Umsetzung | Datei |
|---|---|---|
| Passwörter | `password_hash()` (bcrypt/argon je nach PHP), Rehash beim Login, min. 8 Zeichen | `account/login`, `register` |
| Login-Bremse | 5 Fehlversuche/Session, 8 pro Konto in 15 min, 200 pro IP in 15 min (eine ganze Schule teilt eine IP); in der DB gespeichert, Cookie löschen hilft nicht; gleiche Antwortzeit für unbekannte Konten | `account/login`, `security.php` |
| Weitere Limits | Registrierung 60/h pro IP, 2FA-Codes 8 in 15 min, Datenexport 5/h, Beiträge 1 pro 10 s, Chat 15 Nachrichten pro 10 s | diverse |
| Zwei-Faktor (TOTP) | RFC 6238, ±30 s, kein Wiederverwenden eines Codes; Geheimnis mit libsodium verschlüsselt (Schlüssel aus `live.key`), 8 Wiederherstellungscodes als SHA-256; QR-Code als SVG ohne externe Bibliothek; für Admins optional verpflichtend (Einstellung `admin_2fa_required`, Standard aus) | `totp.php`, `account/login/code`, `mylbs/settings` |
| Microsoft-Anmeldung | OpenID Connect mit PKCE, nur Mandant `MS_TENANT` und E-Mail-Domains aus `MS_ALLOWED_DOMAINS`, Verknüpfung über die Objekt-ID; siehe [microsoft-login.md](microsoft-login.md) | `microsoft.php`, `account/microsoft` |
| Passwort-Reset | Einmal-Link, 1 h gültig, nur Hash in der DB; per E-Mail oder vom Admin erzeugt | `auth.php`, `account/forgot-password` |
| CSRF | Token pro Session, jeder POST geprüft | `bootstrap.php`, `helpers.php` |
| XSS | `e()` überall, CSP mit Nonce, `rich_text()` | `helpers.php`, `security.php` |
| Uploads | Endung **und** erkannter Typ geprüft, HTML/JS/SVG/PHP abgelehnt, zufällige Dateinamen, Auslieferung nur über `/api/` mit eigenem CSP-Sandbox-Header | `materials.php`, `api/index.php` |
| Fotos | mit GD neu kodiert (WebP), gedreht, verkleinert, **EXIF/GPS entfernt** | `images.php` |
| Server-seitige Abrufe (SSRF) | WebUntis nur `*.webuntis.com`, Push nur an bekannte Push-Dienste, digi4school-Links nur `*.digi4school.at`, keine Weiterleitungen | `untis.php`, `push.php`, `books.php` |
| Echte IP hinter Cloudflare | `CF-Connecting-IP` nur von Cloudflare-Netzen | `security.php` |
| Logout | nur per POST; `Clear-Site-Data: "cache"` löscht offline gespeicherte Seiten (geteilte Schul-PCs) | `auth.php` |
| Sperren | gesperrte Konten werden bei jeder Anfrage abgemeldet | `auth.php` |

## Lehrgänge

Inhalte bekommen beim Erstellen den Lehrgang ihrer Verfasser:in (`course_id`), Personen haben den Lehrgang ihrer Klasse.
Alle Listen filtern mit `course_filter()` / `course_people_filter()`, Einzelzugriffe (Beitrag öffnen, liken, kommentieren,
Datei/Foto laden, Profil, Chat) prüfen `course_visible()` / `users_meet()`. Lehrkräfte und Admins sind nie gefiltert.
Details: [lehrgaenge.md](lehrgaenge.md).

## Live-Updates

Ziel: Neue Beiträge, Likes, Chat-Nachrichten usw. erscheinen sofort bei allen, ohne Neuladen.

1. Jede Änderung ist ein POST. Am Ende ruft `live_after_post()` (`live.php`) `live_bump()` auf: In `live_revs` bekommt der
   Bereich `all` (für alle sichtbar) oder `u:<id>` (privat, z. B. Chat) einen neuen Zufallswert.
2. **Mit WebSocket** (`LIVE_WS=1`): PHP schickt eine signierte UDP-Nachricht an `127.0.0.1:8091`. `bin/connex-ws.php`
   gibt sie an die verbundenen Browser weiter: `{"t":"change"}` für alle oder `{"t":"user", badges, msg}` für einzelne Personen.
3. **Ohne WebSocket:** Die Seite fragt alle 4 s `/api/?action=pulse` und vergleicht den Wert.
4. Hat sich etwas geändert, lädt `app.js` die **eigene Seite im Hintergrund** (Header `X-Live: 1`) und baut nur die Unterschiede
   ein (Elemente mit `data-key`, `data-live-skip` bleibt unangetastet). Kleine Änderungen (Like-Zähler, Umfrage-Stimmen)
   kommen als `patch` und werden direkt gesetzt.
5. **Themen** (`live_topic`, `data-topics`): Seiten laden nur bei Änderungen, die sie betreffen – bei 300+ Personen online
   lädt nicht jeder Like jede Seite neu.

Der Browser verbindet sich mit `wss://<domain>/ws?t=<token>`; das Token ist ein HMAC (24 h gültig) mit `live.key`.
Grenzen des Dienstes: 900 Verbindungen gesamt, 25 pro Person, Frames bis 32 KB, Ping alle 25 s, tote Verbindungen nach 75 s.

## Push-Benachrichtigungen

Eigene Web-Push-Umsetzung ohne Bibliothek (`push.php`): VAPID-Signatur (RFC 8292) und Verschlüsselung `aes128gcm`
(RFC 8291) mit `openssl`. Schlüsselpaar in `data/vapid.json`, Abos in `push_subs` (max. 10 Geräte pro Person).

- `push_queue()` sammelt während der Anfrage, `push_flush()` verschickt **nach** der Antwort (`fastcgi_finish_request`),
  parallel mit `curl_multi` in Paketen zu 50.
- Abgelaufene Abos (404/410/403) werden gelöscht.
- Typen (`PUSH_TYPES`): `chat`, `friends`, `comments`, `likes`, `news`, `termine`, `timetable` – jede Person kann einzelne
  in den Einstellungen abschalten (`users.push_off`).
- Der Service Worker (`web/sw.js`) zeigt die Benachrichtigung an und öffnet beim Antippen die passende Seite.

## Videocalls (Lernhilfe)

Eigene WebRTC-Calls statt Jitsi (`web/assets/js/call.js`, `home/app/lernhilfe/call/`):

- **Mesh**: jede Person verbindet sich direkt mit jeder anderen, max. **6** pro Call.
- Signalisierung (wer ist da, Offer/Answer/ICE) läuft über den WebSocket (`call_join`, `call_signal`, `call_leave`);
  Beitritt ist mit `live_call_sig()` signiert.
- Bild und Ton laufen nie über den Server – außer über das **TURN-Relay** (coturn), wenn das Netz direkte Verbindungen
  blockiert. TURN-Zugangsdaten sind zeitlich begrenzt (12 h, `call_ice_servers()`).
- Der WebSocket-Dienst führt `help_rooms.live_count` und löscht einen Raum 10 s nachdem die letzte Person gegangen ist.
- Ohne laufenden WebSocket-Dienst gibt es keine Calls.

## Hintergrund-Jobs (`bin/connex-jobs.php`, alle 5 min)

1. **17:00–22:00:** Erinnerung an alle Termine von morgen (erledigte Hausaufgaben ausgenommen), einmal pro Termin (`events.reminded`).
2. **05:30–21:30:** Für jede Klasse, die jemand verbunden hat, den öffentlichen WebUntis-Stundenplan (heute + morgen) laden,
   Entfall/Vertretung/Raumänderung/Zusatzstunde/Verschiebung/Prüfung erkennen und **neue** Änderungen als Push an die Klasse
   schicken (`untis_alerts` merkt sich, was schon gemeldet ist; beim ersten Blick auf eine Klasse wird nichts gemeldet).

`--force` ignoriert die Uhrzeit, `--days=N` schaut N Tage voraus.

## WebUntis

Zwei Wege, beide **ohne WebUntis-Passwort** (`untis.php`):

1. **Öffentlicher Klassen-Stundenplan** (Gastzugang): Schule + Klasse wählen; Voreinstellung LBS 1 Salzburg
   (`lbs1-salzburg.webuntis.com`). Klassenliste 12 h, Stundenplan einer Klasse 20 min in `data/cache/` gecacht – Mitschüler:innen teilen sich einen Abruf.
2. **Persönlicher iCal-Link** für Schulen ohne Gastzugang.

Die Stunden werden pro Person in `untis_events` gespeichert (7 Tage zurück, 42 Tage voraus) und spätestens nach 30 min aktualisiert.
Doppelstunden werden zusammengefasst. Ohne WebUntis gibt es den Stundenplan zum Selbsteintragen (`lessons`).

## Frontend

| Datei | Inhalt |
|---|---|
| `web/assets/css/home.css` | das ganze Design (~6000 Zeilen): Variablen, Hell/Dunkel, Desktop + Handy, „Liquid Glass“-Tab-Leiste |
| `web/assets/js/app.js` | alles Allgemeine: Live-Updates, WebSocket, Chat (Text, Fotos, Sprachnachrichten, Reaktionen, Antworten, Häkchen), Lightbox, Fotos im Browser verkleinern, Push einschalten, Installieren, Zurück-Taste wie in einer App, Stundenplan-Wischen |
| `web/assets/js/call.js` | Videocalls (WebRTC) |
| `web/assets/js/study.js` | Karteikarten lernen, Notenrechner (nur `localStorage`), Lern-Timer |
| `web/assets/js/worksheet.js` | Arbeitsblatt-Editor (Felder platzieren) und automatisches Speichern beim Ausfüllen |
| `web/sw.js` | Service Worker: statische Dateien „cache first“, Seiten „network first“ mit Offline-Kopie, Push |
| `web/manifest.webmanifest` | PWA: Icons, Shortcuts, Teilen-Ziel (`/share/`), Datei-Handler, `web+connex:`-Links (`/open/`), Windows-Widget |

Das Design arbeitet mit `data-theme` (`system`/`light`/`dark`) und `data-nav` (`glass`/`normal`) am `<html>`.
