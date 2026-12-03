# Funktionen

Alle Bereiche mit URL, Rechten und den wichtigsten Regeln. „Lehrkraft“ heißt immer: Lehrkraft **oder** Admin.
Die Anleitungen für Nutzer:innen stehen in der App unter **Hilfe** (`/help/`).

## Navigation

| Tab | URL | |
|---|---|---|
| Feed | `/home/` | Startseite nach dem Login |
| Bereiche | `/home/app/` | Kacheln zu allen Bereichen, „Jetzt / Als Nächstes“ aus dem Stundenplan, nächste Termine, neues Lernmaterial |
| Chat | `/home/app/mylbs/friends/chat/` | Chats und Freunde |
| MyLBS | `/home/app/mylbs/` | Profil, Einstellungen, Stundenplan |

Öffentlich (ohne Login): `/` (Startseite mit Anmeldeformular), `/account/…`, `/legal/…`, `/help/`, `/install/`.

## Konto

| Funktion | URL | Regeln |
|---|---|---|
| Registrieren | `/account/register/` | Benutzername 3–24 (a–z 0–9 . _ -), Name 2–64, E-Mail optional, Passwort ≥ 8, Klasse aus der Admin-Liste (oder frei, wenn keine Liste), Schul-Code falls gesetzt, AGB/Datenschutz bestätigen. Kann vom Admin geschlossen werden. **Erstes Konto = Admin** |
| Anmelden | `/account/login/` | mit Benutzername oder E-Mail; Sperren siehe [architektur.md](architektur.md#sicherheit); `?next=` für die Rückkehr |
| Mit Microsoft anmelden | `/account/microsoft/` | nur Schulkonten @lbs1.salzburg.at; zusätzlich zu Benutzername + Passwort; erstes Mal: neues Konto (mit Passwort) erstellen oder vorhandenes verbinden. Admin-Schalter „Neue Konten nur über Microsoft“. Siehe [microsoft-login.md](microsoft-login.md) |
| Zweiter Schritt | `/account/login/code/` | 6-stelliger Code oder Wiederherstellungscode, 10 min Zeit |
| Passwort vergessen | `/account/forgot-password/` | Link per E-Mail (nur mit hinterlegter E-Mail), 1 h gültig; ohne E-Mail erzeugt ein Admin den Link |
| Abmelden | `/account/logout/` | nur POST |
| Feedback | `/account/feedback/` | Idee, Fehler, Inhalt melden, Sonstiges; auch ohne Login; 30 pro Stunde pro IP |
| `/account/` | | alte Seite, leitet zu MyLBS weiter |

## MyLBS

| Funktion | URL | |
|---|---|---|
| Übersicht | `/home/app/mylbs/` | |
| Profil ansehen | `/home/app/mylbs/profile/?u=<benutzername>` | Beiträge der Person, Freundschaftsstatus |
| Einstellungen | `/home/app/mylbs/settings/` | Profilbild, Name, Klasse, Profiltext (300), E-Mail, Farbe, Design (System/Hell/Dunkel), Navigationsstil (Liquid Glass/normal), Push-Benachrichtigungen pro Typ, Passwort ändern, **Microsoft-Konto** verbinden/trennen (`#microsoft`), **Zwei-Faktor** (`#zwei-faktor`), **Meine Daten herunterladen** (`#export`, ZIP), **Konto löschen** (löscht alles sofort) |
| Meine Stunden | `/home/app/mylbs/mylessons/` | WebUntis verbinden (Klasse oder iCal-Link), synchronisieren, trennen, oder selbst eintragen. Handy: ein Tag mit Zeitachse, wischen; Desktop: Wochenspalten. Antippen zeigt Raum, Lehrkraft, Schulbuch, Termine des Tages, Lernmaterial des Fachs. **Ab 17:00** öffnet der nächste Schultag (Freitagabend/Wochenende: Montag, ggf. nächste Woche); Feed und Bereiche zeigen dann ebenfalls diesen Tag (`schedule_focus_day()`, `SCHEDULE_NEXT_DAY_FROM` in `untis.php`) |

## Feed

`/home/` – Beiträge mit Text (max. 2000), bis zu 4 Fotos und optional einer **Umfrage** (2–6 Antworten, Einfach- oder Mehrfachwahl, anonym).
Likes, Kommentare (max. 500) mit **Antworten** (eine Ebene). Beitrag/Kommentar löschen: Verfasser:in oder Admin.
Höchstens ein Beitrag pro 10 Sekunden. Einzelner Beitrag: `/home/?post=<id>`.
Push an die Verfasser:in bei Kommentar/Like, bei einer Antwort an die beantwortete Person.

Teilen aus anderen Apps (`/share/`) füllt nur das Eingabefeld vor – gepostet wird erst nach Tippen auf „Posten“.

## Chat und Freunde

| Funktion | URL |
|---|---|
| Freunde, offene Anfragen | `/home/app/mylbs/friends/` |
| Personen suchen, Anfrage senden | `/home/app/mylbs/friends/add/` |
| Freundschaft beenden / Anfrage ablehnen oder zurückziehen | `/home/app/mylbs/friends/remove/?u=<name>` |
| Chatliste | `/home/app/mylbs/friends/chat/` |
| Einzelchat | `…/chat/?u=<benutzername>` (nur mit Freund:innen) |
| Gruppe | `…/chat/?g=<id>`, Infos `&info=1`, neue Gruppe `?new=1` |

- **Klassengruppe**: automatisch für jede Klasse, Mitgliedschaft folgt der Klasse im Profil. Kann nicht verlassen werden.
- **Lehrkräfte-Gruppe**: automatisch für alle Lehrkräfte und Admins.
- **Eigene Gruppen**: bis 60 Mitglieder; Gruppen-Admins können umbenennen, Freund:innen hinzufügen, entfernen, zu Admins machen.
  Verlässt der letzte Admin die Gruppe, wird automatisch jemand anderes Admin. Jede Person kann eine Gruppe stummschalten.
- Nachrichten: Text (max. 2000), Fotos, Sprachnachrichten (max. 3 Minuten / 3 MB), Reaktionen, Antworten (Zitat),
  „Gesendet ✓ / Gelesen ✓✓“, „schreibt …“ (über WebSocket).
- Eigene Nachrichten löschen; Admins dürfen jede Nachricht löschen, die sie sehen („Von einem Admin gelöscht“).
- **Anpinnen** (eine Nachricht pro Gruppe): Klassen- und Lehrkräfte-Gruppe → Lehrkräfte; eigene Gruppen → Gruppen-Admins.
- Höchstens 15 Nachrichten pro 10 Sekunden.

## Bereiche

| Bereich | URL | Wer was darf | Besonderheiten |
|---|---|---|---|
| Stundenplan | `/home/app/mylbs/mylessons/` | jede:r für sich | siehe MyLBS |
| Termine | `/home/app/termine/` | Klassentermine (Hausaufgabe, Test, Schularbeit, Abgabe, Sonstiges): alle in der Klasse. Schultermine (Elternsprechtag, Ausflug, Lehrgang, Schulfrei): Lehrkräfte. Lehrkräfte sehen und bearbeiten jede Klasse | „erledigt“-Haken pro Person; neuer Termin → Push an die Betroffenen; Erinnerung am Vorabend per Push |
| Speiseplan | `/home/app/speiseplan/` | Lehrkräfte bearbeiten | Kantine (Mittag, Vegetarisch, Jause) und Internat (Frühstück, Mittag, Abend) pro Woche; am Wochenende zeigt die Kantine schon die nächste Woche |
| Schwarzes Brett | `/home/app/brett/` | alle; löschen: Ersteller:in oder Admin | Verkaufe, Verschenke, Suche, Fahrgemeinschaft (mit Datum statt Preis), Verloren, Gefunden; mit Foto und Antworten; erledigte verschwinden nach 30 Tagen, alle nach 6 Monaten |
| Lernmaterial | `/home/app/assets/` | alle laden hoch; löschen: Ersteller:in oder Admin | Datei (max. 10 MB: PDF, Office, OpenDocument, TXT/MD/CSV, Bilder, ZIP) und/oder bis 10 Fotos (Kamera); Fach, Klasse, Schulbuch + Seite; Download-Zähler. Nach Klasse: `/assets/lesson-material/class/?c=1A` |
| Schulbücher | `/home/app/books/` | alle: eigene Bücher; Lehrkräfte: Bücher für eine Klasse und digi4school-Einladungslink der Klasse | nur Links auf `*.digi4school.at`, keine Zugangsdaten, generierte Cover |
| Lernhilfe | `/home/app/lernhilfe/` | alle; löschen: Ersteller:in oder Admin | „Ich biete Hilfe“ / „Ich suche Hilfe“, optional mit Zeitpunkt; eigener Videocall unter `/home/app/lernhilfe/call/?id=…` (max. 6 Personen, Bildschirm teilen) |
| Arbeitsblätter | `/home/app/arbeitsblaetter/` | Lehrkräfte erstellen; Schüler:innen der Klasse füllen aus | Fotos oder PDF (max. 20 Seiten), Felder: Text, Textbereich, Ankreuzfeld, Tabelle; Lösungen + Punkte → automatische Kontrolle; Abgabe, Bewertung, Rückmeldung; Abgabedatum erscheint als Termin der Klasse. Editor `?id=…&edit=1`, Abgaben `?id=…&results=1` |
| Karteikarten | `/home/app/karteikarten/` | eigene Stapel; mit der Klasse teilen; Kopie anlegen | Leitner-System, Lernen unter `?deck=…&learn=1`, Fortschritt pro Person |
| Noten | `/home/app/bewertung/` | Lehrkräfte führen Notenbücher; Schüler:innen sehen ihre eigenen | siehe unten |
| Notenrechner | `/home/app/noten/` | jede:r | **nur im Browser** (`localStorage`), nie auf dem Server |
| Lern-Timer | `/home/app/timer/` | jede:r | Pomodoro: Fokus, kurze Pause, lange Pause nach 4 Runden |
| Administration | `/home/app/admin/` | Admins | siehe unten |

## Administration

Zugang nur für Admins. Optional (Einstellungen → Sicherheit): nur mit eingeschalteter Zwei-Faktor-Anmeldung (sonst Weiterleitung zur Einrichtung) – standardmäßig aus.

| Seite | URL | Inhalt |
|---|---|---|
| Übersicht | `/home/app/admin/` | Zahlen (Mitglieder, aktiv, Beiträge, Nachrichten, Materialien, Lernräume, offene Meldungen, offenes Feedback), Version, PHP, Datenbank, Speicherplatz |
| Benutzer & Moderation | `/home/app/admin/overview/` | Tabs **Benutzer** (suchen, nach Lehrgang filtern, Name/Benutzername/E-Mail/Klasse ändern, Rolle, sperren, löschen, Passwort-Link erzeugen, 2FA zurücksetzen, Microsoft-Verbindung trennen; **mehrere auswählen** → Rolle, Klasse/Lehrgang, sperren, entsperren, löschen), **Meldungen** (gemeldete Inhalte entfernen oder ignorieren), **Feedback** (erledigt/offen, löschen), **Beiträge**, **Protokoll** (wer hat wann was geändert, 1 Jahr) |
| Lehrgänge | `/home/app/admin/lehrgaenge/` | Termine der 4 Lehrgänge, Klassen zuordnen, Trennung an/aus, bestehende Inhalte zuordnen – siehe [lehrgaenge.md](lehrgaenge.md) |
| Statistik & Export | `/home/app/admin/statistik/` | Schüler:innen, aktive und neue pro Lehrgang und Klasse, Inhalte der letzten 30 Tage; **Benutzerliste als CSV** (Excel, `;`) |
| Einstellungen | `/home/app/admin/settings/` | Ankündigung (Banner + Push an alle, zusätzlich je ein Banner pro Lehrgang nur für dessen Schüler:innen), **Wortfilter** (an/aus, Wortliste), Registrierung offen/zu, Schul-Code, **Anmeldung mit Microsoft** (Status, Redirect-URI, „Neue Konten nur über Microsoft“), Klassenliste, **Android-App** (Paketname + SHA-256-Fingerabdrücke → `/.well-known/assetlinks.json`) |

Admins können sich selbst nicht sperren, löschen oder die Rolle ändern (auch nicht über die Mehrfachauswahl).

## Melden

An Beiträgen, Kommentaren, Brett-Einträgen, Lernmaterial, Profilen („melden“) und Chat-Nachrichten – auch privaten (lange drücken → ⚑) – können alle
Mitglieder Inhalte melden: Grund + optionale Anmerkung, `/account/report/`. Die Meldung sehen nur Admins (mit Melder:in),
die gemeldete Person erfährt es nicht. Mehrere Meldungen zum selben Inhalt werden zusammen angezeigt und erledigt.
Bei Chat-Nachrichten sieht der Admin nur die gemeldete Nachricht, nicht den Chat. Erledigte Meldungen werden nach 180 Tagen gelöscht.

## Noten (Notenverwaltung nach Easymark)

`/home/app/bewertung/`, Logik in `web/includes/grades.php`.

| | Lehrkraft | Schüler:in |
|---|---|---|
| Start | eigene Notenbücher, offene Aufgaben („3/10 Einträge“), neues Notenbuch (Klasse, Fach, Notendurchschnitt oder Punkteschema) | alle Fächer der eigenen Klasse mit Notenvorschlag; offene Aufgaben = eigene FEHLT-Einträge |
| `?gb=ID` | Übersicht Schüler:innen × Leistungen mit Stand und Note; neue Leistung (Kategorie, Bezeichnung, Datum, max. Punkte, Gewichtung) | eigene Einträge pro Kategorie mit Kommentaren, Zwischenstand, Notenkalkulator |
| `&item=ID` | **Listenbewertung**: eine Leistung für die ganze Klasse | – |
| `&student=ID` | **Einzelbewertung**: alle Leistungen einer Person | – |
| `&settings=1` | Fach, Zusatz, Modus, sichtbar für Schüler:innen, Notenkalkulator an/aus, Kategorien + Gewichte (max. 8), Notenspiegel, archivieren, löschen | – |
| `&export=csv` / `&print=1` | Excel-Liste / Druckansicht (als PDF speichern) | – |

**Werte:** Note 1–5 (auch 2,5) bzw. Punkte 0 … max; Mitarbeit `+ o+ o o− −` = 1/2/3/4/5 bzw. 100/75/50/25/0 % der Punkte;
`NB` zählt nicht; `FEHLT` zählt als 5 bzw. 0 Punkte. **Rechnung:** pro Kategorie Durchschnitt (gewichtet mit dem Faktor
der Leistung), dann gewichteter Durchschnitt der Kategorien (Kategorien ohne Bewertung fallen weg); Punkteschema → Prozent →
Notenspiegel (Standard 87,5 / 75 / 62,5 / 50 %). Der Notenkalkulator in `app.js` rechnet genauso.

**Wer sieht was:** die Lehrkraft, die das Notenbuch führt, und Admins (die ein Notenbuch auch übernehmen können, z. B. wenn
die Lehrkraft ihr Konto gelöscht hat); Schüler:innen nur ihre eigenen Werte und nur, wenn „sichtbar“ an ist.
Neue oder geänderte Bewertungen → Push-Typ „Neue Bewertungen“.

## Wortfilter

Neue Chat-Nachrichten (auch private), Beiträge, Kommentare, Brett-Einträge, Lernmaterial und Name/Profiltext werden mit
einer Wortliste verglichen (`wordfilter_match()` in `web/includes/moderation.php`). Trifft etwas zu, entsteht eine
**Meldung ohne Melder:in** („automatisch erkannt“) und die Admins bekommen einen Push. Nichts wird blockiert.
Erkannt wird ohne Groß/klein und Umlaute, auch getarnt („4rschl0ch“, „a r s c h l o c h“, „arschloooch“).
Liste und Schalter: Administration → Einstellungen → Wortfilter (`*` am Ende = auch längere Wörter).

## Benachrichtigungen für Admins

Push-Typ „Nur Admins“ (in den eigenen Einstellungen abschaltbar): neue Meldung, automatische Meldung, Update zurückgerollt,
Backup fehlgeschlagen. Bei Update/Backup zusätzlich eine **E-Mail** an jede:n Admin mit E-Mail-Adresse (`bin/connex-notify.php`).

## Verwarnen und Sperren

Admins öffnen eine Person (Benutzer → Glocke, oder aus einer Meldung „⚠️ Verwarnen“ / „⛔ Sperren“) und wählen:

| | |
|---|---|
| Art | **Verwarnen** (Person sieht es als Fenster beim nächsten Öffnen der App, bestätigt mit „Verstanden“) oder **Sperren** (sofort abgemeldet; beim Anmelden sieht sie Grund und Ende) |
| Grund | Chat-Nachricht, Beitrag/Kommentar, Inhalt (Brett, Material), Benutzername/Name, Profilbild/-text, Beleidigung/Mobbing, fremde Fotos/Daten, Spam, Sonstiges (`SANCTION_REASONS`) |
| Dauer | nur Sperre: 1, 3, 7, 30 Tage oder dauerhaft – befristete Sperren enden automatisch beim nächsten Anmeldeversuch |
| Nachricht | optionaler Text an die Person |
| Betroffener Inhalt | kommt aus der Meldung; Beschreibung („Deine Nachricht im Chat mit Anna am …“) und Ausschnitt werden mitgespeichert, damit die Person sie sieht, auch wenn der Inhalt gelöscht wird; Häkchen „gleichzeitig entfernen“ |

Verlauf: im Admin-Bearbeiten-Fenster der Person (alle Verwarnungen und Sperren, gelesen/ungelesen) und für die Person selbst
unter MyLBS → Einstellungen → Verwarnungen. Entsperren: Häkchen-Symbol in der Benutzerliste. Alles steht im Admin-Protokoll.

## Lehrgänge

Siehe [lehrgaenge.md](lehrgaenge.md): Mit eingeschalteter Trennung sehen Schüler:innen nur Personen und Inhalte ihres Lehrgangs.

## App (PWA)

- Installierbar über `/install/` (Anleitung je nach Gerät, ein Tipp wo der Browser es erlaubt). Nur mit HTTPS.
- Offline: zuletzt geöffnete Seiten und `offline.html`.
- Manifest-Extras: Shortcuts (Neuer Beitrag, Chats, Lernmaterial, Schulbücher), Teilen-Ziel `/share/`,
  „Öffnen mit“ für Dateien, Links `web+connex:profile/anna` usw. über `/open/`, Windows-Widget (`/widgets/news-data.php`, nur öffentliche Daten: die Ankündigung).
- Play Store: Trusted Web Activity, siehe [play-store.md](play-store.md).

## Rechtliches

`/legal/` mit Impressum, Datenschutzerklärung, Nutzungsbedingungen und Verantwortliche. Bei neuen Funktionen, die
personenbezogene Daten speichern oder an Dritte schicken, **die Datenschutzerklärung anpassen**
(`web/legal/datenschutz/index.php`) – sie zählt derzeit Hetzner, Cloudflare und SMTP2GO als Dienstleister auf und beschreibt die Anmeldung mit Microsoft.
