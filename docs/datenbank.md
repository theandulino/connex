# Datenbank

- Standard: **SQLite** in `web/data/connex.sqlite` (WAL-Modus, Fremdschlüssel an, `busy_timeout` 5 s).
  Mit `pdo_sqlite`, sonst der `sqlite3`-Erweiterung.
- Alternativ **MySQL/MariaDB** (`DB_DRIVER=mysql`, utf8mb4, InnoDB). Strict-Mode wird abgeschaltet, damit zu langer Text wie
  in SQLite abgeschnitten statt abgelehnt wird.
- Code: `web/includes/db.php`. Zugriff nur über `q_all`, `q_one`, `q_val`, `q_exec`, `db_tx`.
- Zeitstempel sind **Unix-Sekunden** (Integer), keine DATETIME-Spalten.
- Das Schema legt CONNEX selbst an: `migrate()` läuft bei der ersten Datenbankabfrage jeder Anfrage und holt fehlende
  Versionen nach. Aktuelle Version steht in `settings.schema_version`.

## Migrationen

| Version | Inhalt |
|---|---|
| v1 | Grundschema: `users`, `posts`, `post_likes`, `comments`, `friendships`, `messages`, `materials`, `lessons`, `help_rooms`, `feedback`, `password_resets` |
| v2 | Profilbilder (`users.avatar`), Fotos zu Lernmaterial (`material_images`) |
| v3 | Fotos in Beiträgen (`post_images`) |
| v4 | digi4school-Schulbücher (`books`, `class_links`, `materials.book_id/book_page`, `lessons.book_id`) |
| v5 | WebUntis per iCal (`users.untis_ical/untis_synced_at/untis_error`, `untis_events`) |
| v6 | WebUntis öffentlicher Klassen-Stundenplan (`users.untis_server/school/school_name/class_id/class`) |
| v7 | Live-Updates (`live_revs`) |
| v8 | Push (`push_subs`, `users.push_off`) |
| v9 | eigene Videocalls (`help_rooms.live_count/live_since`) |
| v10 | Rate-Limits (`rate_hits`) |
| v11 | Navigations-Stil (`users.nav_style`: `glass`/`normal`) |
| v12 | Termine (`events`, `event_done`), Stundenplan-Änderungen (`untis_alerts`) |
| v13 | Gruppenchats (`chat_groups`, `chat_members`, `group_messages`), Reaktionen (`msg_reactions`), Fotos/Sprachnachrichten in Einzelchats (`messages.kind/file/meta`) |
| v14 | Umfragen (`polls`, `poll_options`, `poll_votes`), Schwarzes Brett (`board_items`, `board_replies`), Speiseplan (`menus`) |
| v15 | Karteikarten (`decks`, `cards`, `card_progress`) |
| v16 | Arbeitsblätter (`worksheets`, `worksheet_pages`, `worksheet_answers`) |
| v17 | Antworten (`messages.reply_to`, `group_messages.reply_to`, `comments.parent_id`) |
| v18 | angepinnte Nachricht pro Gruppe (`chat_groups.pinned_id/pinned_by`) |
| v19 | Zwei-Faktor-Anmeldung (`users.totp_secret/totp_recovery/totp_last`) |
| v20 | Anmeldung mit Microsoft (`users.ms_id`, eindeutig) |
| v23 | Noten (`gradebooks`, `grade_items`, `grade_entries`) |
| v22 | Verwarnungen/Sperren (`sanctions`), befristete Sperren (`users.banned_until`) |
| v21 | Lehrgänge (`courses`, `class_courses`, `course_id` auf `posts`, `board_items`, `help_rooms`, `materials`, `events`), Meldungen (`reports`), Admin-Protokoll (`admin_log`) |

## Tabellen

### Konten

| Tabelle | Spalten (Auswahl) | Hinweise |
|---|---|---|
| `users` | `username` (unique, a–z0–9._-, 3–24), `email` (optional, unique), `password_hash`, `display_name`, `class_name` (groß geschrieben), `bio`, `role` (`user`/`teacher`/`admin`), `avatar_color`, `avatar`, `theme`, `nav_style`, `banned`, `banned_until` (Ende einer befristeten Sperre), `created_at`, `last_seen`, `push_off` (CSV), `untis_*`, `totp_*`, `ms_id` (`<Mandanten-ID>:<Objekt-ID>` des verbundenen Microsoft-Kontos) | Löschen eines Kontos löscht per `ON DELETE CASCADE` fast alles Zugehörige; Dateien löscht `delete_user_files()` |
| `password_resets` | `user_id`, `token_hash`, `expires_at`, `used` | 1 h gültig |
| `rate_hits` | `k` (Art + gekürzter SHA-256 von IP/Konto), `t` | wird nach 24 h aufgeräumt |
| `push_subs` | `user_id`, `endpoint_hash` (unique), `endpoint`, `p256dh`, `auth`, `ua`, `last_used` | max. 10 pro Person |

### Feed

| Tabelle | Hinweise |
|---|---|
| `posts` | `body` max. 2000 Zeichen |
| `post_images` | max. 4 pro Beitrag, Dateien in `data/images/` |
| `post_likes` | PK (`post_id`, `user_id`) |
| `comments` | max. 500 Zeichen; `parent_id` zeigt immer auf den **ersten** Kommentar eines Threads (nur eine Ebene) |
| `polls`, `poll_options`, `poll_votes` | 2–6 Antworten, `multi` = mehrere Antworten; anonym (nur Zählung wird angezeigt) |

### Freunde und Chats

| Tabelle | Hinweise |
|---|---|
| `friendships` | `requester_id`, `addressee_id`, `status` `pending`/`accepted` |
| `messages` | Einzelchat (nur zwischen Freund:innen); `kind` `text`/`image`/`voice`/`deleted`, `file`, `meta` (JSON: Breite/Höhe/Dauer, `admin`), `read_at`, `reply_to` |
| `chat_groups` | `class_name` = Schlüssel automatischer Gruppen: Klassenname (groß) für Klassengruppen, `lehrkraefte` (klein) für die Lehrkräfte-Gruppe, leer für eigene Gruppen; `pinned_id/pinned_by` |
| `chat_members` | `role` `member`/`admin`, `last_read` (Nachrichten-ID), `muted`; eigene Gruppen max. 60 Mitglieder |
| `group_messages` | wie `messages`, aber `group_id` |
| `msg_reactions` | `scope` `d`/`g`, eine Reaktion pro Person und Nachricht (❤️ 👍 😂 😮 😢 🙏) |

### Lernen und Schule

| Tabelle | Hinweise |
|---|---|
| `materials` | Datei in `data/uploads/` (max. 10 MB, erlaubte Endungen in `MATERIAL_TYPES`), `downloads`, optional `book_id` + `book_page` |
| `material_images` | bis 10 Fotos pro Material |
| `books` | digi4school-Bücher: nur Titel, Fach, Verlag, Link; `class_name` leer = persönlich, sonst für die Klasse |
| `class_links` | digi4school-Einladungslink pro Klasse |
| `lessons` | selbst eingetragener Stundenplan (`weekday` 1–6, `start_time`/`end_time` als `HH:MM`) |
| `untis_events` | aus WebUntis geladene Stunden pro Person |
| `untis_alerts` | schon gemeldete Stundenplan-Änderungen (`class_key`, `sig`), nach 3 Tagen gelöscht |
| `events` | Termine; `class_name` leer = ganze Schule; `kind` siehe `EVENT_KINDS`; `reminded` |
| `event_done` | „erledigt“-Haken pro Person |
| `help_rooms` | Lernhilfe: `kind` `offer`/`request`, `room_slug`, `starts_at`, `live_count`, `live_since`; ohne Termin nach 14 Tagen, mit Termin 1 Tag danach gelöscht (wenn niemand drin ist) |
| `decks`, `cards`, `card_progress` | Karteikarten, Leitner-Boxen 0–6 (Abstände 0, 1, 3, 7, 14, 30, 60 Tage), max. 500 Karten pro Stapel |
| `worksheets` | `fields` = JSON der Antwortfelder (`text`/`area`/`check`/`table`, Position in %), `published`, `show_solutions`, `due_at`, `event_id` (Abgabe-Termin) |
| `worksheet_pages` | Seitenbilder (max. 20), PDF wird mit `pdftoppm` umgewandelt |
| `worksheet_answers` | Antworten als JSON, `submitted_at`, `score`, `feedback`, `returned` |
| `board_items`, `board_replies` | Schwarzes Brett; `kind` `sell`/`free`/`search`/`ride`/`lost`/`found`; erledigte nach 30 Tagen, alle nach 180 Tagen gelöscht |
| `menus` | Speiseplan, PK (`place` `kantine`/`internat`, `day` `YYYY-MM-DD`, `meal`) |

### System

| Tabelle | Hinweise |
|---|---|
| `settings` | Schlüssel/Wert, siehe unten |
| `live_revs` | Änderungsmarker für Live-Updates (`all`, `u:<id>`) |
| `feedback` | Kategorie, Nachricht, optional Kontakt, `status` `open`/`done` |
| `courses` | die 4 Lehrgänge: `name`, `starts_on`, `ends_on` (`YYYY-MM-DD`), `sort` |
| `class_courses` | Klasse → Lehrgang (`class_name` PK, `course_id`) |
| `reports` | Meldungen: `kind` (`post`, `comment`, `board`, `material`, `msg_d`, `msg_g`), `item_id`, `reporter_id`, `reason`, `status` `open`/`done`, `handled_by`, `handled_at`; erledigte nach 180 Tagen gelöscht |
| `gradebooks` | Notenbuch: `owner_id` (Lehrkraft, bei Kontolöschung NULL), `class_name`, `subject`, `title`, `mode` `grades`/`points`, `categories` (JSON `[{k, name, w}]`), `scheme` (`87.5;75;62.5;50`), `published`, `calculator`, `archived` |
| `grade_items` | Leistung: `gradebook_id`, `category`, `title`, `day`, `max_points`, `factor` |
| `grade_entries` | Bewertung: PK (`item_id`, `user_id`), `value` (`2`, `2.5`, `14`, `+`, `o+`, `o`, `o-`, `-`, `nb`, `fehlt`), `comment`, `updated_at` |
| `sanctions` | Verwarnungen und Sperren: `user_id`, `kind` `warn`/`ban`, `reason`, `message`, `ref_kind`/`ref_id`/`ref_label`/`ref_excerpt` (Kopie des betroffenen Inhalts), `until_at`, `admin_id`, `seen_at` (Popup bestätigt); Verwarnungen nach 365 Tagen gelöscht |
| `admin_log` | Admin-Protokoll: `admin_id`, `action`, `target_id`, `detail`; nach 365 Tagen gelöscht |

`course_id` auf Inhalten (siehe [lehrgaenge.md](lehrgaenge.md)): `0` = für alle, `-1` = ohne Lehrgang, `n` = Lehrgang n.

## Einstellungen (`settings`)

| Schlüssel | Gesetzt in | Bedeutung |
|---|---|---|
| `schema_version` | Migration | aktuelle Schema-Version |
| `registration_open` | Admin → Einstellungen | `1`/`0`; die allererste Registrierung geht immer |
| `registration_code` | Admin → Einstellungen | Schul-Code bei der Registrierung (leer = keiner) |
| `announcement` | Admin → Einstellungen | Banner oben auf jeder Seite (max. 300 Zeichen); neuer Text → Push „news“ an alle |
| `courses_enabled` | Admin → Lehrgänge | `1` = Lehrgänge voneinander getrennt |
| `announcement_c<id>` | Admin → Einstellungen | Banner nur für Lehrgang `<id>` |
| `wordfilter_on`, `wordfilter` | Admin → Einstellungen | Wortfilter an/aus und Wortliste (eine pro Zeile, `*` = Präfix; leer = Standardliste) |
| `admin_2fa_required` | Admin → Einstellungen → Sicherheit | `1` = Admin-Bereich nur mit Zwei-Faktor-Anmeldung (Standard `0`) |
| `register_ms_only` | Admin → Einstellungen | `1` = neue Konten nur über Microsoft (Anmelden mit Passwort geht weiter) |
| `classes` | Admin → Einstellungen | Klassenliste (eine pro Zeile); leer = Klasse frei eintippbar |
| `android_package`, `android_sha256` | Admin → Einstellungen → Android-App | Daraus wird `web/.well-known/assetlinks.json` erzeugt |
| `untis_watch\|<md5>` | `connex-jobs.php` | Klasse wird auf Stundenplan-Änderungen beobachtet seit … |

## Dateien in `web/data/`

| Pfad | Inhalt |
|---|---|
| `connex.sqlite` (+ `-wal`, `-shm`) | Datenbank |
| `uploads/` | Lernmaterial-Dateien |
| `images/` | Fotos von Beiträgen, Lernmaterial, Schwarzem Brett, Arbeitsblatt-Seiten (`<hex>.webp` + Vorschaubild `<hex>_t.webp`) |
| `avatars/` | Profilbilder (320×320) |
| `chat/` | Chat-Fotos und Sprachnachrichten |
| `cache/` | WebUntis-Cache (darf gelöscht werden) |
| `tmp/` | Datenexporte, PDF-Umwandlung (darf gelöscht werden) |
| `live.key` | gemeinsames Geheimnis (WebSocket, Signaturen, **Verschlüsselung der 2FA-Geheimnisse**) |
| `vapid.json` | Push-Schlüssel |
| `jobs.lock` | Sperre für `connex-jobs.php` |

`DATA_DIR` in der `.env` kann den Ordner aus dem Web-Root herauslegen.

## Datenexport („Meine Daten herunterladen“)

`web/includes/export.php` findet **alle Tabellen automatisch** und exportiert jede Zeile, die über eine der Spalten
`user_id`, `sender_id`, `recipient_id`, `owner_id`, `created_by`, `requester_id`, `addressee_id`, `updated_by`, `pinned_by`
zur Person gehört, als JSON plus die hochgeladenen Dateien als ZIP. Geheimnisse (`password_hash`, Push-Schlüssel, `totp_*`, …)
werden entfernt. Neue Tabellen sind damit automatisch dabei, sofern sie eine dieser Spalten haben.
