<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

layout_start('Datenschutz', ['back' => url('/legal/')]);
?>
<article class="text-section">
    <h1>Datenschutzerklärung</h1>
    <p class="muted small">Stand: <?= e(date('m/Y')) ?></p>

    <h2>1. Verantwortlicher</h2>
    <p>
        Verantwortlich für die Datenverarbeitung im Sinne der DSGVO ist Andreas Astner,
        Alpfahrt 63/3, 5500 Bischofshofen, Österreich, E-Mail: <a href="mailto:astner.andreas@gmx.at">astner.andreas@gmx.at</a>.
        Details siehe <a href="<?= e(url('/legal/impressum/')) ?>">Impressum</a>.
    </p>

    <h2>2. Welche Daten wir verarbeiten</h2>
    <ul>
        <li><strong>Konto:</strong> Benutzername, Anzeigename, Klasse, optional E-Mail-Adresse, Passwort (nur als sicherer Hash gespeichert), Rolle, Profiltext, Profilbild und Design-Einstellungen. Wenn du dich mit Microsoft anmeldest: die eindeutige Kennung deines Microsoft-Schulkontos und deine Schul-E-Mail-Adresse. Wenn du die Zwei-Faktor-Anmeldung einschaltest: ihr geheimer Schlüssel (verschlüsselt) und deine Wiederherstellungscodes (nur als Hash).</li>
        <li><strong>Beiträge und Austausch:</strong> Beiträge, Kommentare, Likes, Stimmen in Umfragen, Einträge am Schwarzen Brett, Freundschaften.</li>
        <li><strong>Chats:</strong> Nachrichten, Fotos und Sprachnachrichten in Einzel- und Gruppenchats, Reaktionen sowie bis wohin du einen Chat gelesen hast.</li>
        <li><strong>Schule und Lernen:</strong> Termine (Hausaufgaben, Tests usw.) und ob du sie als erledigt markiert hast, Lernmaterialien, Karteikarten, Arbeitsblätter mit deinen Antworten und Abgaben, Schulbücher der Klasse (nur Titel und Links), eigene Stundenplan-Einträge, Lernhilfe-Angebote.</li>
        <li><strong>Stundenplan aus WebUntis:</strong> die gewählte Schule und Klasse oder dein persönlicher iCal-Link sowie die daraus abgerufenen Stunden (siehe Punkt 5).</li>
        <li><strong>Nutzung:</strong> Zeitpunkt der letzten Aktivität (für die „online“-Anzeige).</li>
        <li><strong>Benachrichtigungen:</strong> die Push-Adresse deines Geräts und welche Benachrichtigungen du ausgeschaltet hast.</li>
        <li><strong>Feedback:</strong> Inhalt deiner Nachricht und optional deine Kontaktangabe.</li>
        <li><strong>Noten:</strong> Wenn eine Lehrkraft für deine Klasse ein Notenbuch in CONNEX führt: deine Bewertungen (Note, Punkte oder Mitarbeitszeichen), ihre Kommentare dazu und wann sie eingetragen wurden.</li>
        <li><strong>Verwarnungen und Sperren:</strong> Wenn die Administration dich verwarnt oder sperrt: Grund, ihre Nachricht an dich, Dauer der Sperre und – falls es um einen Inhalt geht – eine kurze Kopie davon (z. B. die betroffene Chat-Nachricht), damit du siehst, worum es geht, auch wenn der Inhalt gelöscht wurde.</li>
        <li><strong>Automatische Prüfung auf Beleidigungen:</strong> Neue Chat-Nachrichten (auch private), Beiträge, Kommentare, Einträge am Schwarzen Brett, Lernmaterial-Titel sowie Name und Profiltext werden beim Speichern automatisch mit einer Liste beleidigender Wörter verglichen. Nur wenn ein Wort zutrifft, wird genau dieser Inhalt den Admins als Meldung gezeigt; sonst sieht niemand etwas davon. Es gibt kein Profiling und keine Auswertung darüber hinaus (Art. 6 Abs. 1 lit. f DSGVO – Schutz der Schüler:innen vor Mobbing).</li>
        <li><strong>Meldungen:</strong> Wenn du einen Inhalt meldest: was du gemeldet hast, den Grund, deine Anmerkung und wann. Wer gemeldet hat, sehen nur die Admins – nicht die gemeldete Person.</li>
        <li><strong>Schutz vor Missbrauch:</strong> Um z. B. zu viele Anmeldeversuche zu bremsen, speichern wir einen gekürzten, nicht umkehrbaren Hash deiner IP-Adresse für höchstens 24 Stunden.</li>
        <li><strong>Server-Logs:</strong> Der Webserver protokolliert technisch bedingt IP-Adresse, Zeitpunkt, aufgerufene Seite und Browser-Kennung.</li>
    </ul>
    <p>
        <strong>Fotos:</strong> Beim Hochladen entfernt CONNEX die in Handyfotos gespeicherten Zusatzdaten (EXIF), insbesondere den Aufnahmeort.
    </p>

    <h2>3. Zwecke und Rechtsgrundlagen</h2>
    <p>
        Wir verarbeiten die Daten, um dir die Funktionen von CONNEX bereitzustellen (Art. 6 Abs. 1 lit. b DSGVO – Nutzungsvertrag)
        und um die Plattform sicher zu betreiben, z. B. Schutz vor Missbrauch und Angriffen (Art. 6 Abs. 1 lit. f DSGVO – berechtigtes Interesse).
        Benachrichtigungen schicken wir nur, wenn du sie auf deinem Gerät einschaltest (Art. 6 Abs. 1 lit. a DSGVO – Einwilligung, jederzeit widerrufbar).
        Eine optionale E-Mail-Adresse verwenden wir ausschließlich zum Zurücksetzen deines Passworts.
    </p>
    <p>
        Die Nutzung von CONNEX ist freiwillig. Ohne Benutzername, Anzeigename und Passwort kann aber kein Konto angelegt werden.
        Es gibt keine automatisierten Entscheidungen und kein Profiling.
    </p>

    <h2>4. Cookies und Speicher im Browser</h2>
    <p>
        CONNEX verwendet nur ein technisch notwendiges Sitzungs-Cookie (<code>connex_sid</code>), damit du angemeldet bleibst.
        Es gibt keine Tracking-, Werbe- oder Analyse-Cookies.
    </p>
    <p>
        Außerdem speichert CONNEX ein paar Dinge nur im Speicher deines Browsers: Anzeige-Einstellungen (z. B. ob die Einführung ausgeblendet ist)
        und die Noten aus dem <strong>Notenrechner</strong>. Deine Noten werden nie an CONNEX geschickt und sind nur auf diesem Gerät gespeichert.
        Die App speichert Dateien (Design, Skripte) im Browser-Cache, damit sie schneller lädt und offline startet.
    </p>

    <h2>5. Wer deine Daten sieht</h2>
    <ul>
        <li>Profil, Beiträge, Kommentare, Einträge am Schwarzen Brett, Lernmaterialien, Karteikarten der Klasse und Lernhilfe-Angebote sind für angemeldete Mitglieder sichtbar.</li>
        <li>Termine sieht deine Klasse (Termine für die ganze Schule alle). Ob du einen Termin als erledigt markiert hast, siehst nur du.</li>
        <li>Umfragen sind anonym: Angezeigt wird nur, wie viele Stimmen eine Antwort hat, nicht wer wie abgestimmt hat.</li>
        <li><strong>Chats:</strong> Einzelchats sehen nur du und die Person, mit der du schreibst. Nachrichten in Gruppen und im Klassenchat sehen alle Mitglieder der Gruppe bzw. Klasse. In die Lehrkräfte-Gruppe kommen nur Lehrkräfte und Admins.</li>
        <li><strong>Arbeitsblätter:</strong> Deine Antworten und deine Abgabe sehen die Lehrkraft, die das Arbeitsblatt erstellt hat, und Admins.</li>
        <li>Noten: Deine Bewertungen siehst nur du, die Lehrkraft, die das Notenbuch führt, und die Admins von CONNEX. Mitschüler:innen sehen sie nie. Ob du sie schon sehen kannst, entscheidet die Lehrkraft. Rechtsgrundlage ist die Leistungsbeurteilung im Unterricht (Art. 6 Abs. 1 lit. e DSGVO i. V. m. dem Schulunterrichtsgesetz). Der Notenkalkulator rechnet nur in deinem Browser und speichert nichts.</li>
        <li>Lehrgänge: Die LBS1 unterrichtet in Lehrgängen. Jede Klasse gehört zu einem Lehrgang. Sind die Lehrgänge getrennt, sehen Schüler:innen Personen, Beiträge, Kommentare, Chats, Schwarzes Brett, Lernhilfe, Lernmaterial und Schultermine nur aus ihrem eigenen Lehrgang (und von Lehrkräften). Lehrkräfte und Admins sehen alle Lehrgänge.</li>
        <li>Admins können Konten verwalten (z. B. Name, Klasse oder Rolle korrigieren) und gemeldete Inhalte entfernen, lesen aber keine privaten Chats in der Oberfläche. Wird eine Chat-Nachricht gemeldet, sehen sie nur diese eine Nachricht. Was Admins in der Verwaltung ändern (z. B. Rolle, Sperre, Löschung), wird mit Zeitpunkt in einem Protokoll festgehalten, das nur Admins sehen.</li>
        <li>Lernhilfe-Videocalls laufen direkt in CONNEX: Bild und Ton gehen verschlüsselt (WebRTC) direkt zwischen den Geräten der Teilnehmenden und werden nicht aufgezeichnet. Wenn ein Netzwerk keine direkte Verbindung erlaubt, leitet unser eigener Server die verschlüsselten Daten weiter (TURN), ohne sie lesen zu können. CONNEX speichert nur, wie viele Personen gerade im Call sind; der Raum wird 10 Sekunden nach dem Ende gelöscht.</li>
        <li>Anmeldung mit Microsoft: Wenn du „Mit Microsoft anmelden“ wählst, meldest du dich direkt bei Microsoft mit deinem Schulkonto an (Microsoft Entra ID, betrieben von Microsoft für den Schulträger). Microsoft teilt CONNEX danach nur deinen Namen, deine Schul-E-Mail-Adresse und eine eindeutige Kennung deines Kontos mit. Dein Microsoft-Passwort sieht CONNEX nie. CONNEX liest keine weiteren Daten aus deinem Microsoft-Konto (keine E-Mails, Dateien oder Kontakte). Für die Anmeldung bei Microsoft gelten die Datenschutzbestimmungen von Microsoft und deiner Schule.</li>
        <li>Schulbücher öffnen sich auf <a href="https://digi4school.at" target="_blank" rel="noopener">digi4school.at</a> (externer Dienst der österreichischen Schulbuchverlage). CONNEX speichert nur Buchtitel und Links, nie deine digi4school-Zugangsdaten. Auf digi4school gelten deren Datenschutzbestimmungen.</li>
        <li>Wenn du unter „Meine Stunden“ deine <strong>WebUntis</strong>-Klasse wählst, speichert CONNEX nur Schule und Klasse und lädt den öffentlichen Klassen-Stundenplan vom WebUntis-Server (Untis GmbH). Dabei werden keine Daten über dich an WebUntis übermittelt, und du brauchst kein WebUntis-Konto. Ändert sich eine Stunde (z. B. Entfall), kann CONNEX dich darüber benachrichtigen.</li>
        <li>Wenn du stattdessen deinen persönlichen <strong>WebUntis</strong>-iCal-Link verbindest, speichert CONNEX diesen Link und ruft darüber deinen Stundenplan vom WebUntis-Server ab (Untis GmbH). Dein WebUntis-Passwort wird nie abgefragt oder gespeichert. Du kannst die Verbindung jederzeit unter „Meine Stunden“ trennen – dann werden Link und abgerufene Stunden gelöscht.</li>
        <li><strong>Benachrichtigungen:</strong> Wenn du sie auf einem Gerät einschaltest, speichert CONNEX die vom Browser erzeugte Push-Adresse und die zugehörigen Schlüssel. Benachrichtigungen werden über den Push-Dienst deines Browser- bzw. Handy-Herstellers zugestellt (z. B. Google, Apple, Mozilla, Microsoft). Der Inhalt ist dabei Ende-zu-Ende verschlüsselt – der Push-Dienst sieht ihn nicht. Du kannst sie jederzeit unter Einstellungen → Benachrichtigungen ausschalten; dann wird die Push-Adresse gelöscht.</li>
    </ul>

    <h2>6. Dienstleister (Auftragsverarbeiter)</h2>
    <p>Für den Betrieb setzen wir diese Dienstleister ein. Sie verarbeiten die Daten nur in unserem Auftrag und nach unseren Weisungen:</p>
    <ul>
        <li><strong>Hosting:</strong> Hetzner Online GmbH, Industriestr. 25, 91710 Gunzenhausen, Deutschland. Der Server mit allen Daten von CONNEX steht in einem Rechenzentrum in Nürnberg (Deutschland).</li>
        <li><strong>Netzwerk und Schutz vor Angriffen:</strong> Cloudflare, Inc., 101 Townsend St., San Francisco, CA 94107, USA. Alle Aufrufe von CONNEX laufen verschlüsselt über das Netzwerk von Cloudflare, das die Seite vor Überlastung und Angriffen schützt. Dabei verarbeitet Cloudflare technisch bedingt deine IP-Adresse und die übertragenen Daten, speichert die Inhalte von CONNEX aber nicht dauerhaft. Cloudflare ist nach dem EU-US Data Privacy Framework zertifiziert (Art. 45 DSGVO).</li>
        <li><strong>E-Mail-Versand:</strong> SMTP2GO Ltd., Christchurch, Neuseeland. Nur wenn du „Passwort vergessen“ nutzt, übermitteln wir deine E-Mail-Adresse und den Inhalt der E-Mail (den Link zum Zurücksetzen) an SMTP2GO, damit die Nachricht zugestellt wird. Für Neuseeland hat die EU-Kommission festgestellt, dass dort ein angemessenes Datenschutzniveau besteht (Art. 45 DSGVO).</li>
    </ul>
    <p>Eine Weitergabe an sonstige Dritte oder eine Übermittlung zu Werbezwecken findet nicht statt.</p>

    <h2>7. Speicherdauer</h2>
    <ul>
        <li>Deine Daten werden gespeichert, solange dein Konto besteht. Wenn du dein Konto in den
            <a href="<?= e(url('/home/app/mylbs/settings/')) ?>">Einstellungen</a> löschst, werden dein Konto und alle damit verbundenen Inhalte
            (Beiträge, Kommentare, Nachrichten, Materialien, Stundenplan) sofort entfernt.</li>
        <li>Server-Logs werden nach 14 Tagen automatisch gelöscht.</li>
        <li>Für den Fall eines Defekts sichern wir die Daten jede Nacht (Backup). Eine Kopie der Backups liegt zusätzlich verschlüsselt übertragen auf einem eigenen Server des Verantwortlichen in Österreich. Backups werden nach 14 Tagen gelöscht – gelöschte Inhalte und Konten verschwinden also spätestens dann auch aus den Backups.</li>
        <li>Der IP-Hash zum Schutz vor Missbrauch wird nach höchstens 24 Stunden gelöscht.</li>
        <li>Hinweise auf geänderte Stunden aus WebUntis werden 3 Tage nach der Stunde gelöscht.</li>
        <li>Feedback wird gelöscht, sobald es bearbeitet ist und nicht mehr gebraucht wird.</li>
        <li>Noten bleiben gespeichert, bis die Lehrkraft das Notenbuch löscht oder dein Konto gelöscht wird. Löscht eine Lehrkraft ihr Konto, bleibt das Notenbuch erhalten und kann von einem Admin übernommen werden.</li>
        <li>Erledigte Meldungen werden nach 180 Tagen gelöscht, Einträge im Admin-Protokoll und Verwarnungen nach einem Jahr. Sperren bleiben gespeichert, solange das Konto besteht.</li>
    </ul>

    <h2>8. Deine Rechte</h2>
    <p>
        Du hast das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch.
        Eine Einwilligung (z. B. für Benachrichtigungen) kannst du jederzeit widerrufen.
        Alle deine Daten kannst du jederzeit selbst unter <a href="<?= e(url('/home/app/mylbs/settings/')) ?>#export">Einstellungen → Meine Daten</a> herunterladen.
        Wende dich dafür an die oben genannte Kontaktadresse. Du kannst dich außerdem bei der österreichischen Datenschutzbehörde
        (<a href="https://www.dsb.gv.at" target="_blank" rel="noopener">dsb.gv.at</a>) beschweren.
    </p>

    <h2>9. Minderjährige</h2>
    <p>
        CONNEX richtet sich an Schüler:innen einer Berufsschule. Wenn du jünger als 14 Jahre bist, brauchst du für die Registrierung die Zustimmung deiner Erziehungsberechtigten (§ 4 Abs. 4 DSG).
    </p>
</article>
<?php layout_end();
