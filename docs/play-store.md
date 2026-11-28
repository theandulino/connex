# CONNEX in den Google Play Store bringen

Schritt-für-Schritt-Anleitung. Die Play-Store-App ist eine **Trusted Web Activity**: Sie zeigt die Website
`https://lbs1-salzburg.connex.schule` im Vollbild an. Jedes Update der Website ist sofort auch in der App –
ein neues App-Paket brauchst du nur, wenn sich Name, Icon oder Farben ändern.

Alles, was du hochladen musst, liegt im Ordner [`store/`](../store):

| Datei | Wofür | Größe |
|---|---|---|
| `store/icon-512.png` | App-Symbol | 512 × 512 |
| `store/feature-graphic.png` | Grafik oben im Store-Eintrag | 1024 × 500 |
| `store/screenshots/play-1-feed.png` … `play-4-bereiche.png` | Handy-Screenshots | 1080 × 1920 |

> Die Screenshots zeigen erfundene Demo-Personen, keine echten Daten.

---

## 1. Google-Play-Entwicklerkonto anlegen

1. Öffne <https://play.google.com/console/signup> und melde dich mit deinem Google-Konto an.
2. Wähle **„Für mich selbst“** (privates Konto) – oder „Für eine Organisation“, falls die Schule bzw. deine Firma Herausgeber sein soll (braucht eine D-U-N-S-Nummer).
3. Zahle die **einmalige Gebühr von 25 US-Dollar** und bestätige deine Identität (Ausweis). Das kann ein paar Tage dauern.

⚠️ **Wichtig für neue private Konten:** Google verlangt vor der Veröffentlichung einen **geschlossenen Test**
(aktuell mindestens 12 Tester:innen über 14 Tage). Die genauen Regeln zeigt dir die Play Console an –
sie ändern sich gelegentlich. Plane das ein (siehe Schritt 8).

---

## 2. Test-Konto für Google anlegen

Google prüft jede App. Weil CONNEX eine Anmeldung braucht, brauchen die Prüfer:innen ein eigenes Konto.

1. Registriere auf <https://lbs1-salzburg.connex.schule/account/register/> ein Konto, z. B. Benutzername `google.review`, Name „Google Review“.
   Falls ein Schul-Code aktiv ist: kurz eintragen bzw. die Registrierung kurz öffnen.
2. Wähle ein **eigenes, sicheres Passwort** (nicht dein Admin-Passwort!) und notiere es – du gibst es in Schritt 7 an Google weiter.
3. Optional: Mach das Konto zur Lehrkraft (Administration → Benutzer), damit Google alle Funktionen sieht.

---

## 3. App-Paket mit PWABuilder erstellen

1. Öffne <https://www.pwabuilder.com>, gib `https://lbs1-salzburg.connex.schule` ein und klicke auf **Start**.
2. Klicke auf **„Package For Stores“** → bei **Android** auf **„Generate Package“**.
3. Trag Folgendes ein (alles andere so lassen):

| Feld | Wert |
|---|---|
| Package ID | `at.infinisync.connex` *(später **nicht** mehr änderbar!)* |
| App name | `CONNEX – LBS1 Salzburg` |
| Launcher name | `CONNEX` |
| App version / Version code | `1.0.0` / `1` |
| Host | `lbs1-salzburg.connex.schule` |
| Start URL | `/home/?source=app` |
| Theme color / Background color | `#8F0C2E` |
| Display mode | Standalone |
| Notification delegation, Location delegation, Google Play billing | aus |
| Signing key | **Create new** – Name, Firma und Ort ausfüllen |

4. Klicke auf **Download**. Du bekommst eine ZIP-Datei mit u. a.:
   - `*.aab` – das App-Paket für den Play Store
   - `signing.keystore` + `signing-key-info.txt` – **dein Signaturschlüssel samt Passwörtern**
   - `assetlinks.json` – enthält den Fingerabdruck deines Upload-Schlüssels

🔐 **Bewahre `signing.keystore` und `signing-key-info.txt` sicher auf** (Passwort-Manager + Backup, **nicht** auf GitHub hochladen).
Ohne diesen Schlüssel kannst du kein App-Update hochladen.

---

## 4. App in der Play Console anlegen und hochladen

1. Play Console → **App erstellen**: Name `CONNEX – LBS1 Salzburg`, Sprache **Deutsch (Österreich)**, **App**, **Kostenlos**. Erklärungen bestätigen.
2. Links **Testen → Geschlossene Tests** → Track anlegen → **Neuen Release erstellen**.
3. Bei der Frage zur App-Signatur **„Von Google Play signieren lassen“** (Play App Signing) wählen.
4. Die **`.aab`-Datei** hochladen. Versionshinweis z. B.: `Erste Version von CONNEX.`

---

## 5. App und Website verknüpfen (damit keine Adressleiste erscheint)

Google muss sehen, dass App und Website zusammengehören. Dafür brauchst du **zwei Fingerabdrücke**:

1. **App-Signaturschlüssel von Google:** Play Console → **Testen und veröffentlichen → App-Integrität → App-Signatur** →
   „Zertifikat des App-Signaturschlüssels“ → **SHA-256-Zertifikatfingerabdruck** kopieren.
2. **Dein Upload-Schlüssel:** in der `assetlinks.json` aus dem PWABuilder-Download der Wert in `sha256_cert_fingerprints`.

Dann in CONNEX: **Bereiche → Administration → Einstellungen → Android-App (Play Store)**
- Paketname: `at.infinisync.connex`
- Beide Fingerabdrücke einfügen (einer pro Zeile) → **Speichern**.

Prüfen: <https://lbs1-salzburg.connex.schule/.well-known/assetlinks.json> muss deine beiden Fingerabdrücke zeigen.
Optional zusätzlich mit Googles Tester:
`https://digitalassetlinks.googleapis.com/v1/statements:list?source.web.site=https://lbs1-salzburg.connex.schule&relation=delegate_permission/common.handle_all_urls`

> Siehst du in der installierten App oben trotzdem eine Adressleiste, stimmt meist ein Fingerabdruck nicht.

---

## 6. Store-Eintrag ausfüllen (Hauptseite des Store-Eintrags)

**App-Name** (22/30 Zeichen):
```
CONNEX – LBS1 Salzburg
```

**Kurzbeschreibung** (79/80 Zeichen):
```
Das digitale Netzwerk der LBS1 Salzburg: Feed, Chat, Lernmaterial & Schulbücher
```

**Vollständige Beschreibung:**
```
CONNEX ist die App für die Schulgemeinschaft der Landesberufsschule 1 Salzburg – Neuigkeiten, Austausch, Lernen und Organisation an einem Ort.

📣 FEED
Teile Neuigkeiten, Fragen und Fotos mit deiner Schule. Gefällt-mir und Kommentare inklusive. Wichtige Ankündigungen der Schule siehst du ganz oben.

💬 CHAT & FREUNDE
Finde Mitschüler:innen und Lehrkräfte, schick Freundschaftsanfragen und schreib private Nachrichten.

📚 LERNMATERIAL
Unterlagen, Skripten und Fotos vom Tafelbild – geteilt von Lehrkräften und Schüler:innen, sortiert nach Fach und Klasse. Fotos lassen sich direkt mit der Kamera aufnehmen.

📖 SCHULBÜCHER (DIGI4SCHOOL)
Deine digi4school-E-Books mit einem Tipp öffnen. Lehrkräfte können Bücher für die ganze Klasse eintragen, Materialien lassen sich mit einer Buchseite verknüpfen. Die Anmeldung erfolgt direkt bei digi4school – CONNEX speichert keine Zugangsdaten.

🗓️ STUNDENPLAN
Trag deine Stunden ein und sieh immer, was als Nächstes kommt.

🎧 LERNHILFE
Biete Hilfe an oder such Unterstützung – mit eigenem Videoraum für gemeinsames Lernen.

🔒 DATENSCHUTZ
Keine Werbung, kein Tracking. Standortdaten werden aus hochgeladenen Fotos automatisch entfernt. Dein Konto samt allen Inhalten kannst du jederzeit selbst löschen.

CONNEX ist ein Schulprojekt und kein offizielles Angebot der LBS1 Salzburg.
```

**Grafiken:** App-Symbol `store/icon-512.png`, Feature-Grafik `store/feature-graphic.png`,
Handy-Screenshots `store/screenshots/play-1-feed.png` bis `play-4-bereiche.png` (in dieser Reihenfolge).

**Store-Einstellungen:** Kategorie **Bildung**, Tags z. B. *Bildung, Soziale Netzwerke, Produktivität*.
Kontakt-E-Mail: `info@infinisync.at`, Website: `https://lbs1-salzburg.connex.schule`.

---

## 7. App-Inhalte (Richtlinien-Formulare)

Play Console → **Richtlinie → App-Inhalte**. So kannst du antworten:

| Formular | Antwort |
|---|---|
| **Datenschutzerklärung** | `https://lbs1-salzburg.connex.schule/legal/datenschutz/` |
| **Werbung** | Nein, die App enthält keine Werbung |
| **App-Zugriff** | „Alle oder einige Funktionen sind eingeschränkt“ → Anleitung: *„Auf der Startseite ‚Anmelden‘ tippen und mit folgendem Konto anmelden.“* + Benutzername und Passwort aus Schritt 2 |
| **Einstufung des Inhalts** | Kategorie *Soziale Netzwerke / Kommunikation*. Nutzer:innen können miteinander kommunizieren und Inhalte teilen: **Ja**. Standort teilen: **Nein**. Käufe: **Nein**. Gewalt, Sexualität, Glücksspiel usw.: **Nein**. |
| **Zielgruppe** | 13–15, 16–17 und 18+ (Lehrlinge). **Nicht** unter 13 wählen – sonst gelten die strengeren Familien-Richtlinien. |
| **Nachrichten-App / Regierungs-App / Finanzfunktionen / Gesundheit** | Nein |

### Datensicherheit (Data safety)

| Frage | Antwort |
|---|---|
| Werden Nutzerdaten erhoben oder geteilt? | **Ja, erhoben** – **nicht** mit Dritten geteilt |
| Verschlüsselung bei der Übertragung | **Ja** (HTTPS) |
| Können Nutzer:innen die Löschung beantragen? | **Ja** – in der App unter MyLBS → Einstellungen → Konto löschen |
| **Personenbezogene Daten** | Name (erforderlich), E-Mail-Adresse (optional), Nutzer-IDs (erforderlich) |
| **Fotos und Videos** | Fotos (optional) |
| **Nachrichten** | Sonstige In-App-Nachrichten (optional) |
| **Dateien und Dokumente** | optional (Lernmaterial) |
| **App-Aktivität** | Sonstige nutzergenerierte Inhalte (Beiträge, Kommentare – optional) |
| Zweck jeweils | **App-Funktionen**, bei Name/E-Mail/IDs zusätzlich **Kontoverwaltung** |
| Standort, Kontakte, Finanzdaten, Gesundheit, Geräte-IDs | **Nein** |

Nach der Einstufung des Inhalts bekommst du eine **IARC-Zertifikats-ID**. Schick sie mir (oder trag sie in
`web/manifest.webmanifest` als `"iarc_rating_id": "…"` ein) – dann ist auch PWABuilder bei 46/46.

---

## 8. Geschlossener Test

1. **Testen → Geschlossene Tests → Tester:innen**: eine E-Mail-Liste anlegen (z. B. deine Klasse) oder eine Google Group verwenden.
2. Den **Opt-in-Link** an die Tester:innen schicken. Sie müssen sich darüber anmelden und die App installieren.
3. Die geforderte Dauer abwarten (siehe Play Console), Feedback sammeln.

---

## 9. Veröffentlichen

1. **Produktion → Zugriff beantragen** (bei neuen privaten Konten nach dem geschlossenen Test).
2. Release aus dem Test in die Produktion übernehmen → **Zur Überprüfung senden**.
3. Die Prüfung dauert meist ein paar Tage. Danach ist CONNEX im Play Store. 🎉

---

## Später: Updates

- **Website-Änderungen** (neue Funktionen, Texte, Design): automatisch auch in der App – nichts zu tun.
- **Neues App-Paket nötig** nur bei neuem Namen, Icon oder geänderten Farben: in PWABuilder **„Use existing key“** wählen,
  `signing.keystore` hochladen, **Version code um 1 erhöhen** und die neue `.aab` hochladen.
