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
        <span class="placeholder">[Adresse]</span>, E-Mail: <span class="placeholder">[kontakt@example.at]</span>.
        Details siehe <a href="<?= e(url('/legal/impressum/')) ?>">Impressum</a>.
    </p>

    <h2>2. Welche Daten wir verarbeiten</h2>
    <ul>
        <li><strong>Konto:</strong> Benutzername, Anzeigename, Klasse, optional E-Mail-Adresse, Passwort (nur als sicherer Hash gespeichert), Rolle, Profiltext, Design-Einstellungen.</li>
        <li><strong>Inhalte:</strong> Beiträge, Kommentare, Likes, Chat-Nachrichten, Freundschaften, Stundenplan-Einträge, Lernhilfe-Angebote und hochgeladene Lernmaterialien.</li>
        <li><strong>Nutzung:</strong> Zeitpunkt der letzten Aktivität (für die „online“-Anzeige).</li>
        <li><strong>Feedback:</strong> Inhalt deiner Nachricht und optional deine Kontaktangabe.</li>
        <li><strong>Server-Logs:</strong> Der Webserver kann technisch bedingt IP-Adresse, Zeitpunkt und aufgerufene Seite protokollieren. <span class="placeholder"></span></li>
    </ul>

    <h2>3. Zwecke und Rechtsgrundlagen</h2>
    <p>
        Wir verarbeiten die Daten, um dir die Funktionen von CONNEX bereitzustellen (Art. 6 Abs. 1 lit. b DSGVO – Nutzungsvertrag)
        und um die Plattform sicher zu betreiben, z. B. Schutz vor Missbrauch (Art. 6 Abs. 1 lit. f DSGVO – berechtigtes Interesse).
        Eine optionale E-Mail-Adresse verwenden wir ausschließlich zum Zurücksetzen deines Passworts.
    </p>

    <h2>4. Cookies</h2>
    <p>
        CONNEX verwendet nur ein technisch notwendiges Sitzungs-Cookie (<code>connex_sid</code>), damit du angemeldet bleibst.
        Es gibt keine Tracking-, Werbe- oder Analyse-Cookies. Die App speichert Dateien (Design, Skripte) im Browser-Cache, damit sie schneller lädt und offline startet.
    </p>

    <h2>5. Wer deine Daten sieht</h2>
    <ul>
        <li>Profil, Beiträge, Kommentare, Lernmaterialien und Lernhilfe-Angebote sind für angemeldete Mitglieder sichtbar.</li>
        <li>Chat-Nachrichten sehen nur du und die Person, mit der du schreibst.</li>
        <li>Admins können Konten verwalten und gemeldete Inhalte entfernen, lesen aber keine privaten Chats in der Oberfläche.</li>
        <li>Lernhilfe-Videocalls laufen direkt in CONNEX: Bild und Ton gehen verschlüsselt (WebRTC) direkt zwischen den Geräten der Teilnehmenden und werden nicht aufgezeichnet. Wenn ein Netzwerk keine direkte Verbindung erlaubt, leitet unser eigener Server die verschlüsselten Daten weiter (TURN), ohne sie lesen zu können. CONNEX speichert nur, wie viele Personen gerade im Call sind; der Raum wird 10 Sekunden nach dem Ende gelöscht.</li>
        <li>Schulbücher öffnen sich auf <a href="https://digi4school.at" target="_blank" rel="noopener">digi4school.at</a> (externer Dienst der österreichischen Schulbuchverlage). CONNEX speichert nur Buchtitel und Links, nie deine digi4school-Zugangsdaten. Auf digi4school gelten deren Datenschutzbestimmungen.</li>
        <li>Wenn du unter „Meine Stunden“ deine <strong>WebUntis</strong>-Klasse wählst, speichert CONNEX nur Schule und Klasse und lädt den öffentlichen Klassen-Stundenplan vom WebUntis-Server (Untis GmbH). Dabei werden keine Daten über dich an WebUntis übermittelt, und du brauchst kein WebUntis-Konto.</li>
        <li>Wenn du stattdessen deinen persönlichen <strong>WebUntis</strong>-iCal-Link verbindest, speichert CONNEX diesen Link und ruft darüber deinen Stundenplan vom WebUntis-Server ab (Untis GmbH). Dein WebUntis-Passwort wird nie abgefragt oder gespeichert. Du kannst die Verbindung jederzeit unter „Meine Stunden“ trennen – dann werden Link und abgerufene Stunden gelöscht.</li>
        <li><strong>Benachrichtigungen:</strong> Wenn du sie auf einem Gerät einschaltest, speichert CONNEX die vom Browser erzeugte Push-Adresse und die zugehörigen Schlüssel. Benachrichtigungen werden über den Push-Dienst deines Browser- bzw. Handy-Herstellers zugestellt (z. B. Google, Apple, Mozilla, Microsoft). Der Inhalt ist dabei Ende-zu-Ende verschlüsselt – der Push-Dienst sieht ihn nicht. Du kannst sie jederzeit unter Einstellungen → Benachrichtigungen ausschalten; dann wird die Push-Adresse gelöscht.</li>
        <li>Hosting: <span class="placeholder">InfiniSync Webhosting</span> (Auftragsverarbeiter).</li>
    </ul>
    <p>Eine Weitergabe an sonstige Dritte oder eine Übermittlung zu Werbezwecken findet nicht statt.</p>

    <h2>6. Speicherdauer</h2>
    <p>
        Deine Daten werden gespeichert, solange dein Konto besteht. Wenn du dein Konto in den
        <a href="<?= e(url('/home/app/mylbs/settings/')) ?>">Einstellungen</a> löschst, werden dein Konto und alle damit verbundenen Inhalte
        (Beiträge, Kommentare, Nachrichten, Materialien, Stundenplan) sofort entfernt.
    </p>

    <h2>7. Deine Rechte</h2>
    <p>
        Du hast das Recht auf Auskunft, Berichtigung, Löschung, Einschränkung der Verarbeitung, Datenübertragbarkeit und Widerspruch.
        Wende dich dafür an die oben genannte Kontaktadresse. Du kannst dich außerdem bei der österreichischen Datenschutzbehörde
        (<a href="https://www.dsb.gv.at" target="_blank" rel="noopener">dsb.gv.at</a>) beschweren.
    </p>

    <h2>8. Minderjährige</h2>
    <p>
        CONNEX richtet sich an Schüler:innen einer Berufsschule. Wenn du jünger als 14 Jahre bist, brauchst du für die Registrierung die Zustimmung deiner Erziehungsberechtigten (§ 4 Abs. 4 DSG).
    </p>
</article>
<?php layout_end();
