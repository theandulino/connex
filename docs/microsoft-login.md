# Anmeldung mit Microsoft (Schulkonto)

CONNEX kann sich mit den Microsoft-365-Schulkonten verbinden. Hineinkommen nur Konten, die

1. im Microsoft-Mandanten `MS_TENANT` liegen (Standard `lbs1.salzburg.at`) **und**
2. eine E-Mail-Adresse mit einer Domain aus `MS_ALLOWED_DOMAINS` haben (Standard `lbs1.salzburg.at`).

Beides wird geprüft, weil `lbs1.salzburg.at` im gemeinsamen Mandanten **„Land Salzburg Schulen“**
(ID `4b415934-ec2e-4acb-b722-593e0d7c9468`) liegt, in dem auch andere Schulen sind.

## Was Microsoft an CONNEX schickt

Nur Name, Schul-E-Mail und eine eindeutige Kennung des Kontos (Scopes `openid profile email`).
CONNEX sieht nie das Microsoft-Passwort und liest nichts aus Outlook, OneDrive oder Teams.
Verknüpft wird über `users.ms_id` = `<Mandanten-ID>:<Objekt-ID>` – nie über Name oder E-Mail allein.

## Einrichten

### 1. App in Microsoft Entra registrieren

Am besten macht das die **IT des Landes / der Schule** im Mandanten „Land Salzburg Schulen“.
Alternativ in einem eigenen Microsoft-Entra-Mandanten als **mehrinstanzenfähige** App – dann muss die Schul-IT
die App trotzdem einmal freigeben (siehe Schritt 3).

1. <https://entra.microsoft.com> → **Identität → Anwendungen → App-Registrierungen → Neue Registrierung**
2. Name: `CONNEX – LBS1 Salzburg`
3. Unterstützte Kontotypen:
   - im Schul-Mandanten: **„Nur Konten in diesem Organisationsverzeichnis“**
   - in einem eigenen Mandanten: **„Konten in einem beliebigen Organisationsverzeichnis“**
4. Umleitungs-URI: Plattform **Web**, `https://lbs1-salzburg.connex.schule/account/microsoft/`
   (steht auch unter Administration → Einstellungen → Anmeldung mit Microsoft)
5. **Registrieren** → die **Anwendungs-ID (Client-ID)** notieren.
6. **Zertifikate & Geheimnisse → Neuer geheimer Clientschlüssel** → Ablauf z. B. 24 Monate → den **Wert** sofort kopieren
   (wird nur einmal angezeigt). ⚠️ Ablaufdatum notieren – danach funktioniert die Anmeldung nicht mehr, bis ein neuer Schlüssel in der `.env` steht.
7. **API-Berechtigungen**: `openid`, `profile`, `email` (Microsoft Graph, delegiert) – `User.Read` ist meist schon drin und schadet nicht.
8. Optional unter **Tokenkonfiguration → Optionalen Anspruch hinzufügen → ID → `email`**. Ohne das nimmt CONNEX den Anmeldenamen (UPN), der bei Schulkonten die E-Mail-Adresse ist.

### 2. Auf dem Server eintragen

In `/var/www/connex/.env`:

```env
MS_CLIENT_ID=<Anwendungs-ID>
MS_CLIENT_SECRET=<Wert des geheimen Clientschlüssels>
MS_TENANT=lbs1.salzburg.at
MS_ALLOWED_DOMAINS=lbs1.salzburg.at
```

Haben Schüler:innen eine andere Domain als Lehrkräfte (z. B. `schueler.lbs1.salzburg.at`), beide eintragen:
`MS_ALLOWED_DOMAINS=lbs1.salzburg.at,schueler.lbs1.salzburg.at`.

Die `.env` wird bei jeder Anfrage gelesen – kein Neustart nötig. Danach erscheint auf der Anmeldeseite
**„Mit Microsoft anmelden“**.

### 3. Freigabe durch die Schul-IT (Administratorzustimmung)

Viele Schul-Mandanten erlauben es Schüler:innen nicht, einer fremden App selbst zuzustimmen. Dann zeigt Microsoft
„Administratorgenehmigung erforderlich“ und CONNEX meldet „Microsoft verlangt, dass die IT der Schule CONNEX einmal freigibt“.
Die IT erteilt die Zustimmung einmal für alle:

```
https://login.microsoftonline.com/lbs1.salzburg.at/adminconsent?client_id=<Anwendungs-ID>
```

(oder in Entra: **Unternehmensanwendungen → CONNEX → Berechtigungen → Administratorzustimmung erteilen**).

### 4. Testen und umschalten

1. Ausprobieren: Abmelden → **Mit Microsoft anmelden**.
2. Wer schon ein CONNEX-Konto hat, verbindet es beim ersten Mal mit seinem Passwort (oder vorher unter MyLBS → Einstellungen → Microsoft-Konto).
3. Wenn alles läuft: **Administration → Einstellungen → „Nur noch mit Microsoft anmelden“**.

## Abläufe

| Situation | Was passiert |
|---|---|
| Microsoft-Konto schon mit CONNEX verbunden | direkt angemeldet (bei eingeschalteter 2FA noch der Code) |
| Noch nicht verbunden, es gibt ein CONNEX-Konto mit derselben E-Mail | einmal das Passwort dieses Kontos eingeben → verbunden („Passwort vergessen“ schickt den Link an die Schuladresse) |
| Noch nicht verbunden, keine passende E-Mail | **neues Konto** (Name, Benutzername, Klasse) oder **vorhandenes Konto verbinden** (Benutzername + Passwort) |
| Registrierung in den Einstellungen geschlossen | nur „vorhandenes Konto verbinden“ |
| Angemeldet, MyLBS → Einstellungen → „Mit Microsoft verbinden“ | verbindet das aktuelle Konto |
| Falsches Konto verbunden | Admin → Benutzer → bearbeiten → Microsoft-Verbindung „Trennen“ |

Neue Konten über Microsoft bekommen ein zufälliges Passwort, das niemand kennt. Der Schul-Code gilt bei Microsoft-Konten
nicht – die Schul-Domain ersetzt ihn.

### „Nur noch mit Microsoft anmelden“

- Schüler:innen und Lehrkräfte können sich nicht mehr mit Passwort anmelden, neue Konten entstehen nur über Microsoft.
- **Admins können sich weiter mit Passwort + Zwei-Faktor anmelden** („Anmeldung mit Passwort (nur Admins)“ auf der Anmeldeseite),
  damit niemand ausgesperrt ist, wenn Microsoft ausfällt oder der Clientschlüssel abläuft.
- Verbindungen können dann nur Admins trennen.

## Technik

- Datei: `web/includes/microsoft.php`, Seite: `web/account/microsoft/index.php`, Datenbank: `users.ms_id` (Migration v20), Einstellung `login_ms_only`.
- OpenID Connect, Authorization-Code-Flow mit **PKCE**, `state` und `nonce` in der Session, Rücksprung per GET (`response_mode=query`),
  damit das `SameSite=Lax`-Sitzungscookie mitkommt.
- Das ID-Token kommt direkt vom Token-Endpunkt (TLS + Clientschlüssel); laut OpenID Connect Core 3.1.3.7 ersetzt das die
  Signaturprüfung. Geprüft werden `iss`, `tid` (= Mandant), `aud` (= Client-ID), `nonce`, `exp`/`nbf`, `oid`, dann die E-Mail-Domain.
- Die Mandanten-ID wird aus `https://login.microsoftonline.com/<MS_TENANT>/v2.0/.well-known/openid-configuration` gelesen und einen Tag in `data/cache/` gespeichert.
- Fehler von Microsoft landen im PHP-Fehlerlog mit `[CONNEX microsoft]` (z. B. `AADSTS65001` = Zustimmung fehlt, `AADSTS7000215` = Clientschlüssel falsch/abgelaufen, `AADSTS50011` = Umleitungs-URI stimmt nicht).
