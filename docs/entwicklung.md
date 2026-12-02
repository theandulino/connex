# Entwicklung

## Lokal starten

Voraussetzung: PHP 8.1+ mit `sqlite3` oder `pdo_sqlite` (dazu sinnvoll: `mbstring`, `gd`, `exif`, `fileinfo`, `openssl`, `sodium`, `curl`, `zip`).

```bash
./start-local.sh          # macOS / Linux, Port 8000 (oder ./start-local.sh 8080)
start-local.bat           # Windows (Doppelklick)
```

Beide Skripte legen beim ersten Start eine `.env` mit `APP_DEBUG=1` an und starten
`php -S localhost:8000 -t web router.php`. `router.php` sperrt wie nginx die Ordner `includes/` und `data/`.
Die **erste registrierte Person wird Admin**. Verlangt die Einstellung „Zwei-Faktor für den Admin-Bereich“ die
Zwei-Faktor-Anmeldung, lokal einfach mit einer Authenticator-App einrichten (standardmäßig aus).

Was lokal fehlt: WebSocket-Dienst (Seiten fragen dann alle 4 s), TURN, Hintergrund-Jobs, HTTPS (ohne HTTPS keine
Push-Benachrichtigungen und keine App-Installation, außer auf `localhost`). Den WebSocket-Dienst kann man von Hand
starten: `php bin/connex-ws.php` und `LIVE_WS=1` in die `.env`.

`.claude/launch.json` enthält dieselbe Startkonfiguration für Claude Code.

## Vom Commit bis live

1. Auf einem Branch arbeiten, lokal testen.
2. Merge/Push auf **`main`** → nach spätestens ~11 Minuten live auf `lbs1-salzburg.connex.schule`
   (siehe [server.md → Automatisches Deployment](server.md#automatisches-deployment)).
3. Im Update-Log prüfen, ob es geklappt hat; bei Fehlschlag rollt der Server selbst zurück.

**Automatische Prüfung:** Jeder Pull Request (und jeder Push auf `main`) läuft durch `.github/workflows/check.yml`
mit PHP 8.1 und 8.3: `tests/smoke.sh` prüft die Syntax aller Dateien, startet CONNEX mit leerer Datenbank, legt
Admin, Lehrkraft und Schüler:innen in zwei Lehrgängen an, öffnet **jede Seite** als Gast, Schüler:in, Lehrkraft und Admin
und testet Lehrgang-Trennung, Klassenwechsel, Melden, Wortfilter und Verwarnung. Jeder PHP-Fehler oder jede Warnung lässt
die Prüfung scheitern. **Erst mergen, wenn sie grün ist.**

Lokal genauso:

```bash
bash tests/smoke.sh
```

Neue Seite → in `tests/smoke.sh` in die Liste `PAGES` eintragen. Neue Regel (z. B. wer was sehen darf) → einen `expect`-Test dazuschreiben.

Zusätzlich die geänderten Seiten im Browser durchklicken (Handy-Ansicht nicht vergessen).

## Versionsnummer

Bei einem Release an diesen Stellen erhöhen (alle auf dieselbe Nummer):

| Stelle | Wofür |
|---|---|
| `web/includes/bootstrap.php` → `APP_VERSION` | Cache-Busting `?v=` für `home.css`/`app.js` auf allen PHP-Seiten, Anzeige im Admin-Bereich |
| `web/sw.js` → `VERSION` und die `?v=` in `PRECACHE` | neuer Service-Worker-Cache (alte werden gelöscht); die vorab gespeicherten Dateien müssen genau so heißen wie in den Seiten |
| `web/offline.html` → `?v=` | statische Offline-Seite, die `home.css` lädt (die Startseite `web/index.php` nimmt `APP_VERSION` automatisch) |

Prüfen: `grep -rn '?v=' web/sw.js web/offline.html` und `grep APP_VERSION web/includes/bootstrap.php`.

Und einen Eintrag ganz oben in **`CHANGELOG.md`** schreiben (`## 2.3.0 – TT.MM.JJJJ`, darunter Stichpunkte).
Die Datei erscheint automatisch in der App unter Hilfe → **Was ist neu** (`/help/neu/`), deshalb in verständlicher
Sprache für Schüler:innen und Lehrkräfte schreiben; nur `**fett**`, `` `code` ``, Listen mit `- ` (eine Ebene eingerückt) und Absätze.

Nummerierung: neue Funktion → mittlere Zahl (2.2.0 → 2.3.0), nur Fehlerbehebung/Kleinigkeit → letzte Zahl (2.2.0 → 2.2.1),
großer Umbau → erste Zahl.

## Konventionen im Code

- **Kein Framework, kein Composer.** Jede Seite ist ein `index.php` in ihrem Ordner (saubere URLs wie `/home/app/termine/`).
- Jede Seite beginnt mit `require …/includes/bootstrap.php;` und dann `require_login()` / `require_admin()`.
- Datenbank nur über `q_all`, `q_one`, `q_val`, `q_exec` mit `?`-Platzhaltern, Transaktionen mit `db_tx()`.
  SQL muss in SQLite **und** MySQL laufen (z. B. `like_pattern()` für LIKE).
- Ausgabe immer mit `e()` escapen, Nutzertext mit `rich_text()` (Zeilenumbrüche + klickbare Links).
- Eingaben mit `input()` / `input_int()` lesen (trimmt, repariert kaputtes UTF-8).
- Formulare: `csrf_field()` einfügen – **jeder POST ohne gültiges Token wird abgelehnt** (in `bootstrap.php`).
  JavaScript schickt das Token im Header `X-CSRF-Token` (aus `body[data-csrf]`).
- Aktionen per POST mit Feld `do` (`<input type="hidden" name="do" value="delete">`), danach `flash()` + `redirect()` (Post/Redirect/Get).
- `redirect()` erlaubt nur lokale Pfade (Schutz vor Open-Redirect).
- Inline-`<script>` nur mit `nonce="<?= e(csp_nonce()) ?>"` – die Content-Security-Policy blockiert alles andere.
  Besser: Code in `web/assets/js/app.js`.
- **Alles funktioniert auch ohne JavaScript** (Progressive Enhancement); JS verbessert nur.
- Texte für Nutzer:innen auf **Deutsch** (österreichisch, gendern mit Doppelpunkt: „Schüler:innen“), Kommentare im Code auf Englisch.
- Uploads nie direkt aus `web/` ausliefern: Dateien liegen in `data/` und gehen über `/api/` mit Rechteprüfung.
- Bilder immer über `store_image()` (dreht, verkleinert, entfernt EXIF/GPS).

## Neue Seite anlegen

```php
<?php
/** Kurze Beschreibung der Seite. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';   // Tiefe an den Ordner anpassen

$me = require_login();

if (is_post()) {
    live_topic('meinthema');          // nur Seiten mit diesem Thema laden live neu
    if (input('do') === 'add') {
        // … prüfen, speichern …
        flash('success', 'Gespeichert.');
    }
    redirect(url('/home/app/meinbereich/'));
}

layout_start('Mein Bereich', ['active' => 'apps', 'back' => url('/home/app/'), 'topics' => ['meinthema']]);
?>
<div class="page-head"><div><h1>Mein Bereich</h1></div></div>
<!-- Inhalt -->
<?php layout_end();
```

Dann eine Kachel in `web/home/app/index.php` (`$sections`) eintragen und ggf. eine Anleitung in `web/help/index.php`.

## Neue Tabelle oder Spalte

In `web/includes/db.php` → `migrate()` einen neuen Block `if ($version < 20) { … }` anhängen
(Muster: siehe v17–v19) und am Ende `schema_version` auf 20 setzen. Regeln:

- Typen über `$pk`, `$int`, `$ts`, `$tail` (laufen in SQLite und MySQL).
- `ALTER TABLE … ADD COLUMN` in `try { } catch (Throwable) { }` – darf mehrfach laufen.
- **Nur hinzufügen, nie löschen/umbenennen**: Bei einem Auto-Update-Rollback läuft der alte Code mit der neuen Struktur.
- Gehört die Spalte zu einer Person, prüfen, ob `web/includes/export.php` sie exportieren (`EXPORT_USER_COLUMNS`)
  oder verstecken (`EXPORT_HIDDEN_COLUMNS`) soll.
- Die Datenschutzerklärung (`web/legal/datenschutz/`) und [datenbank.md](datenbank.md) ergänzen.

## Live-Updates in eigenen Funktionen

Nach jedem POST meldet CONNEX automatisch „es hat sich etwas geändert“ an alle offenen Seiten. Steuern mit:

| Funktion | Wirkung |
|---|---|
| `live_topic('feed')` | nur Seiten, die dieses Thema zeigen (`layout_start(…, ['topics' => ['feed']])`), laden neu |
| `live_scope([$a, $b])` | nur diese Personen (private Dinge wie Chats) |
| `live_patch([...])` | kleine Änderung, die der Browser selbst einbaut (z. B. Like-Zähler), kein Neuladen |
| `live_extra($uid, [...])` | Zusatzdaten über den WebSocket an eine Person |
| `push_queue($ids, 'typ', [...])` | Push-Benachrichtigung, wird nach der Antwort verschickt; Typ muss in `PUSH_TYPES` stehen |

Mehr dazu in [architektur.md](architektur.md#live-updates).
