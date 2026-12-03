# CONNEX – Dokumentation

CONNEX ist die Lern- und Community-Plattform für die **LBS1 Salzburg**, live unter
**<https://lbs1-salzburg.connex.schule>**. PHP 8.1+ ohne Framework, SQLite (MariaDB/MySQL vorbereitet),
Vanilla-JavaScript, installierbar als App (PWA, im Play Store als Trusted Web Activity).

| Dokument | Inhalt |
|---|---|
| [server.md](server.md) | **Produktionsserver**: Hetzner-VPS, Cloudflare, automatisches Deployment von `main`, Dienste, Pfade, Ports, Logs, Backups, Notfälle |
| [entwicklung.md](entwicklung.md) | Lokal starten, Arbeitsablauf bis live, Konventionen, neue Seite / neue DB-Spalte anlegen, Versionsnummer |
| [architektur.md](architektur.md) | Wie eine Anfrage abläuft, Sicherheit, Live-Updates (WebSocket), Push, Videocalls, Hintergrund-Jobs |
| [datenbank.md](datenbank.md) | Alle Tabellen, Migrationen v1–v23, Einstellungen (`settings`), Dateien in `data/` |
| [konfiguration.md](konfiguration.md) | Alle Schlüssel der `.env` |
| [funktionen.md](funktionen.md) | Alle Bereiche der App: URL, wer was darf, wichtige Regeln und Grenzen |
| [dateien.md](dateien.md) | Jede Datei im Repository mit kurzer Beschreibung |
| [lehrgaenge.md](lehrgaenge.md) | Die 4 Lehrgänge: einrichten, was getrennt ist, Technik |
| [microsoft-login.md](microsoft-login.md) | Anmeldung mit dem Microsoft-Schulkonto (@lbs1.salzburg.at) einrichten |
| [../CHANGELOG.md](../CHANGELOG.md) | Alle Versionen und was sich geändert hat |
| [play-store.md](play-store.md) | CONNEX als Android-App in den Google Play Store bringen |

## In einem Satz: wie kommt Code live?

Commit auf **`main`** pushen → der Hetzner-Server fragt **alle 10 Minuten** bei GitHub nach, sichert die
Datenbank, spielt die neue Version ein, prüft `/api/me.php` und **rollt bei einem Fehler automatisch zurück**.
Details: [server.md → Automatisches Deployment](server.md#automatisches-deployment).

## Stand dieser Doku

Geschrieben anhand des Codes auf `main` (App-Version **2.5.1**, Datenbank-Schema **v23**).
Was nur auf dem Server eingerichtet ist und nicht im Repository steht (z. B. Cloudflare-Einstellungen,
die Backup-Kopie nach Österreich, die tatsächliche `.env`), ist in [server.md](server.md) als solches markiert.
