# Changelog

Alle Versionen von CONNEX. Die neueste steht oben. In der App: **Hilfe → Was ist neu** (`/help/neu/`).
Die Versionsnummer steht in `web/includes/bootstrap.php` (`APP_VERSION`) und `web/sw.js` – siehe [docs/entwicklung.md](docs/entwicklung.md#versionsnummer).

## 2.5.1 – 03.12.2026

- **Stundenplan springt ab 17:00 auf den nächsten Tag:** „Meine Stunden“ öffnet dann schon den nächsten Schultag
  (Freitagabend und am Wochenende den Montag, auch wenn das schon die nächste Woche ist). Die Stundenliste im Feed
  heißt dann „Morgen“ bzw. „Montag“, und in den Bereichen steht die erste Stunde des nächsten Tages.

## 2.5.0 – 03.12.2026

- **Noten** (nach dem Vorbild von Easymark): Lehrkräfte führen pro Klasse und Fach ein Notenbuch –
  als Notendurchschnitt (1–5) oder Punkteschema mit eigenem Notenspiegel, mit gewichteten Kategorien
  (z. B. Tests 50 %, Mitarbeit 30 %, Hausübungen 20 %) und Gewichtung pro Leistung.
  - Listenbewertung (eine Leistung für die ganze Klasse) und Einzelbewertung (alle Leistungen einer Person) mit Kommentaren.
  - Mitarbeit mit **+ / o+ / o / o− / −**, **NB** = nicht beurteilt (kann nachgebracht werden), **FEHLT** = muss nachgebracht werden.
  - Übersicht der offenen Aufgaben, Export als Excel und als Druckansicht/PDF.
- **Meine Noten** für Schüler:innen: alle Einträge, Zwischenstand pro Kategorie, Notenvorschlag und der
  **Notenkalkulator** („Was wäre, wenn …?“). Neue Bewertungen kommen als Benachrichtigung.
- Datenbank v23.

## 2.4.1 – 02.12.2026

- Die Zwei-Faktor-Anmeldung ist für den Admin-Bereich nicht mehr Pflicht. Wer will, schaltet die Pflicht unter
  Administration → Einstellungen → Sicherheit wieder ein. 2FA selbst bleibt für alle freiwillig nutzbar.

## 2.4.0 – 02.12.2026

- **Anmelden direkt auf der Startseite:** statt „App installieren / So geht's“ steht dort jetzt das Login
  (mit Microsoft, wenn eingerichtet).
- **Wortfilter:** Beleidigungen in Chats (auch privaten), Beiträgen, Kommentaren, am Brett, im Lernmaterial und in Namen
  werden automatisch den Admins gemeldet – auch getarnt wie „4rschl0ch“. Die Wortliste ist in den Einstellungen änderbar.
- **Ankündigung pro Lehrgang:** zusätzlich zum Banner für alle ein eigenes Banner (mit Benachrichtigung) nur für einen Lehrgang.
- **Benachrichtigungen für Admins:** Push bei neuen Meldungen; Push und E-Mail, wenn ein Update zurückgerollt wurde oder das Backup fehlschlägt.
- **Lehrgänge:** Schüler:innen können ihre Klasse nur noch innerhalb ihres Lehrgangs wechseln – in einen anderen Lehrgang nur über die Administration.
- **Automatische Prüfung:** Jeder Pull Request wird auf GitHub getestet (alle Seiten als Gast, Schüler:in, Lehrkraft und Admin), bevor er live geht.

## 2.3.0 – 01.12.2026

- **Verwarnen und Sperren mit Grund:** Admins können verwarnen oder sperren – mit Grund (z. B. unangebrachte Chat-Nachricht,
  Beitrag, Benutzername, Profilbild, Mobbing, Spam) und einer Nachricht. Sperren gehen für 1, 3, 7 oder 30 Tage oder dauerhaft
  und enden automatisch.
- **Hinweis beim Öffnen der App:** Wer verwarnt wurde, sieht beim nächsten Öffnen ein Fenster mit Grund, Nachricht und
  worum es geht – z. B. welche Nachricht in welchem Chat. Alle Verwarnungen stehen unter MyLBS → Einstellungen.
- Gesperrte Personen sehen beim Anmelden, warum und bis wann sie gesperrt sind.
- **Profil melden:** unangebrachte Namen, Benutzernamen oder Profilbilder können gemeldet werden.
- Aus einer Meldung direkt verwarnen oder sperren – der gemeldete Inhalt wird dabei angezeigt und kann gleich entfernt werden.
- Private Nachrichten melden: im Chat lange auf die Nachricht drücken → ⚑ (jetzt auch in der Hilfe erklärt).
- Datenbank v22.

## 2.2.1 – 01.12.2026

- **Was ist neu:** Dieser Changelog ist jetzt auch in der App zu sehen (Hilfe → Was ist neu, Administration → Übersicht).

## 2.2.0 – 01.12.2026

- **Lehrgänge:** Die 4 Lehrgänge der LBS1 mit Terminen; jede Klasse gehört zu einem Lehrgang (Administration → Lehrgänge).
  Mit eingeschalteter Trennung sehen Schüler:innen nur ihren eigenen Lehrgang: Feed, Personen, Freundschaften, Chats,
  Schwarzes Brett, Lernhilfe, Lernmaterial und Schultermine. Lehrkräfte und Admins sehen alles und wählen beim Posten,
  für welchen Lehrgang etwas ist.
- **Melden:** Beiträge, Kommentare, Brett-Einträge, Lernmaterial und Chat-Nachrichten können den Admins gemeldet werden.
- **Administration:**
  - mehrere Personen auf einmal ändern (Rolle, Klasse, sperren, entsperren, löschen) und nach Lehrgang filtern
  - Meldungen prüfen und Inhalte entfernen
  - Protokoll aller Admin-Aktionen
  - Statistik pro Lehrgang und Klasse, Benutzerliste als CSV (Excel)
- Datenbank v21.

## 2.1.0 – 01.12.2026

- **Anmelden mit Microsoft:** mit dem Schulkonto @lbs1.salzburg.at, zusätzlich zu Benutzername und Passwort
  (die für alle bleiben). Beim ersten Mal ein neues Konto erstellen oder ein bestehendes verbinden.
- Admin-Schalter „Neue Konten nur über Microsoft“: Registrieren nur noch mit Schuladresse.
- Microsoft-Konto in den Einstellungen verbinden oder trennen.
- Datenbank v20.

## 2.0.4 – 30.11.2026

- Handy: großer Seitentitel wieder im Inhalt, kleiner in der App-Leiste nach dem Scrollen.
- Dokumentation für Server, Entwicklung, Datenbank und alle Funktionen (`docs/`).
- Aufgeräumt: Versionsangaben der Offline-Seite, neue Adresse des GitHub-Repositorys, `JITSI_URL` entfernt.

## 2.0.3 – 30.11.2026

- **Zwei-Faktor-Anmeldung** mit jeder Authenticator-App, 8 Wiederherstellungscodes; für den Admin-Bereich Pflicht.
  Admins können die 2FA anderer zurücksetzen (Handy verloren). Datenbank v19.

## 2.0.2 – 30.11.2026

- **Meine Daten herunterladen:** alle eigenen Daten und Dateien als ZIP (Einstellungen).
- **Jetzt / Als Nächstes:** die laufende und die nächste Stunde auf der Startseite.
- Aus einer Stunde direkt einen Termin eintragen.
- **Angepinnte Nachrichten** in Gruppenchats. Datenbank v18.

## 2.0.1 – 30.11.2026

Sprung auf 2.0 – zusammen mit den Zwischenversionen 1.15.3 bis 1.15.9 vom selben Tag:

- **Antworten** auf Chat-Nachrichten (mit Zitat) und auf Kommentare im Feed. Datenbank v17.
- Admins können jede Chat-Nachricht löschen; langes Drücken funktioniert auch auf Fotos.
- Foto-Ansicht mit Zoom und Wisch-Animation.
- Stundenplan am Handy: ein Tag auf einer Zeitachse mit Tagesleiste; Stunde antippen für Details.
- Klassen aus einer Liste, die der Admin festlegt; Admins können Name, Benutzername, E-Mail und Klasse ändern.
- Lehrkräfte-Gruppenchat nur für Lehrkräfte und Admins.
- Handy-Tastatur verkleinert die Seite, die App-Leiste bleibt; Android-Browser: Nachrichtenfeld nicht mehr hinter der Navigationsleiste.
- **Backups** jede Nacht mit allen hochgeladenen Dateien und Schlüsseln, mit Prüfen und Wiederherstellen, 14 Tage; Kopie auf einem eigenen Server in Österreich.
- Bereit für den Umzug auf MariaDB/MySQL.
- Rechtliche Seiten mit Kontaktdaten und allen Dienstleistern (Hetzner, Cloudflare, SMTP2GO).

## 1.14 / 1.15 – 28.11.2026

- **Arbeitsblätter:** Lehrkräfte laden Fotos oder PDFs hoch und setzen Antwortfelder (Text, mehrzeilig, Ankreuzen,
  Tabellen) – auch automatisch erkannt, schiefe Fotos werden gerade gerichtet. Schüler:innen füllen am Blatt aus und
  geben ab, mit automatischer Auswertung, Note und Rückmeldung. Datenbank v16.
- Passwortfelder mit Auge zum Anzeigen; E-Mails über SMTP2GO; neue Adresse lbs1-salzburg.connex.schule.

## 1.13 – 28.11.2026

- **Karteikarten** mit Wiederholung im richtigen Abstand, mit der Klasse teilen. Datenbank v15.
- **Notenrechner** (bleibt im Browser) und **Lern-Timer** (Pomodoro, auch gemeinsam im Call).

## 1.12 – 28.11.2026

- **Umfragen** in Beiträgen, **Schwarzes Brett** (Verkaufen, Verschenken, Suchen, Fundsachen, Fahrgemeinschaften)
  und **Speiseplan** für Kantine und Internat. Datenbank v14.

## 1.11 – 28.11.2026

- **Termine:** Schultermine und Klassentermine (Hausaufgaben, Tests, Schularbeiten), abhaken, Erinnerung am Vorabend.
- Push bei Stundenplan-Änderungen aus WebUntis (Entfall, Vertretung, Raumänderung).
- **Gruppenchats:** automatischer Klassenchat, eigene Gruppen; Fotos, Sprachnachrichten, Reaktionen, Lesebestätigung.
- Datenbank v12/v13.

## 1.10 – 28.11.2026

- **Liquid-Glass-Navigation** am Handy (umschaltbar auf normal) und neue Animationen. Datenbank v11.
- Videocalls: Kamera am Handy funktioniert wieder.

## 1.9 – 28.11.2026

- **Eigene Videocalls** für die Lernhilfe (bis 6 Personen, Bildschirm teilen), laufende Calls im Feed,
  TURN-Relay auch für strenge Schulnetze. Datenbank v9.
- Calls am Handy im WhatsApp-Stil, zuverlässiger Verbindungsaufbau.
- Ausgelegt für 300+ gleichzeitige Schüler:innen.
- **Sicherheitsprüfung:** Schutz vor Open Redirect und Passwort-Raten (in der Datenbank), Content-Security-Policy, HSTS. Datenbank v10.
- Einfachere Menüs: 4 Tabs.

## 1.8 – 28.11.2026

- **Push-Benachrichtigungen** für Nachrichten, Freundschaftsanfragen, Kommentare, Likes und Ankündigungen, pro Gerät und Art einstellbar. Datenbank v8.

## 1.6 / 1.7 – 28.11.2026

- **Live-Updates:** Seiten aktualisieren sich von selbst; mit WebSocket kommen Chat-Nachrichten sofort an. Datenbank v7.

## 1.4 / 1.5 – 27.11.2026

- **Stundenplan aus WebUntis:** öffentlicher Klassenstundenplan (Schule + Klasse wählen, ohne Login) oder persönlicher iCal-Link. Datenbank v5/v6.

## 1.3 – 27.11.2026

- **App installieren:** Anleitung für jedes Gerät, Installieren mit einem Tipp, öffnet ohne Adressleiste.
- Vollständiges App-Manifest (Teilen an CONNEX, Dateien öffnen, Windows-Widget).
- Vorbereitung für den Google Play Store; echtes CONNEX-Logo überall.
- Server-Installer mit automatischen Updates von GitHub und Rollback.

## 1.2 – 27.11.2026

- **Schulbücher** (digi4school) für sich und die Klasse; Lernmaterial und Stunden mit Buch und Seite verknüpfen. Datenbank v4.
- Hilfe-Seite mit Anleitungen und „Erste Schritte“.

## 1.1 – 27.11.2026

- **Die Plattform:** Feed mit Fotos, Likes und Kommentaren, Freunde und Chat, Profile mit Profilbild,
  Lernmaterial, Stundenplan, Lernhilfe, Feedback, Administration, rechtliche Seiten, installierbar als App,
  Installer für den Server. Datenbank v1–v3.

## 1.0 – 26.11.2026

- Erste Version: statische Startseite.
