<?php
/** Hilfe — simple step-by-step guides for everyone. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = current_user();

/** [id, icon, title, steps[], tip] */
$guides = [
    ['start', 'info', 'Was ist CONNEX?', [
        'CONNEX ist die App deiner Schule: Neuigkeiten, Chat, Lernmaterial, Stundenplan und Schulbücher an einem Ort.',
        'Unten (am Handy) bzw. oben (am Computer) findest du die 4 Hauptbereiche: <strong>Feed</strong>, <strong>Bereiche</strong> (alle Funktionen), <strong>Chat</strong> (mit deinen Freunden) und <strong>MyLBS</strong> (dein Profil).',
        'Die Navigation am Handy sieht wie Glas aus („Liquid Glass“). Lieber schlicht? <strong>MyLBS → Einstellungen → Navigation am Handy → Normal</strong>.',
        'Alles, was du postest, sehen nur angemeldete Mitglieder deiner Schule.',
    ], ''],
    ['install', 'phone', 'CONNEX als App aufs Handy holen', [
        'Am einfachsten: Öffne <a href="/install/">App installieren</a> – dort steht die Anleitung für genau dein Gerät.',
        '<strong>Android (Chrome):</strong> Öffne CONNEX, tippe oben rechts auf <strong>⋮</strong> und dann auf <strong>„App installieren“</strong> bzw. „Zum Startbildschirm hinzufügen“.',
        '<strong>iPhone/iPad (Safari):</strong> Öffne CONNEX in Safari, tippe unten auf <strong>Teilen</strong> (Quadrat mit Pfeil) und dann auf <strong>„Zum Home-Bildschirm“</strong>.',
        'Fertig! CONNEX hat jetzt ein eigenes Symbol und öffnet sich wie eine normale App – ohne Browser-Leiste.',
    ], 'Du bleibst 30 Tage angemeldet und musst dein Passwort nicht jedes Mal eingeben.'],
    ['profile', 'user', 'Profilbild und Klasse einstellen', [
        'Tippe unten auf <strong>MyLBS</strong> und dann auf <strong>Einstellungen</strong>.',
        'Bei <strong>Profilbild</strong> tippst du auf „Bild auswählen“ – du kannst ein Foto machen oder eines aus der Galerie nehmen. Es wird sofort gespeichert.',
        'Trag weiter unten deine <strong>Klasse</strong> ein (z. B. 2B) und tippe auf „Speichern“. Dann siehst du automatisch die Bücher und Materialien deiner Klasse.',
    ], 'Standortdaten aus deinem Foto werden automatisch entfernt.'],
    ['post', 'comment', 'Etwas posten (mit Fotos)', [
        'Öffne den <strong>Feed</strong> und tippe in das Feld „Teile etwas mit deiner Schule…“ (am Handy auch auf den runden <strong>+</strong>-Knopf).',
        'Schreib deinen Text. Für Fotos tippst du auf das <strong>Bild-Symbol</strong> – bis zu 4 Fotos pro Beitrag.',
        'Tippe auf <strong>„Posten“</strong>. Mit dem Herz gibst du ein „Gefällt mir“, darunter kannst du kommentieren.',
        'Eigene Beiträge löschst du mit dem <strong>Papierkorb</strong> oben rechts im Beitrag.',
    ], ''],
    ['friends', 'users', 'Freunde finden und chatten', [
        'Tippe unten auf <strong>Chat</strong> und oben rechts auf das <strong>Person-mit-Plus</strong>-Symbol („Leute finden“).',
        'Such nach Namen oder Klasse und tippe auf <strong>„Hinzufügen“</strong>.',
        'Sobald die andere Person annimmt, könnt ihr im <strong>Chat</strong> schreiben. Neue Nachrichten und Freundschaftsanfragen zeigt dir eine rote Zahl; deine Freunde findest du ganz oben im Chat.',
    ], 'Chats sind privat – nur ihr beide könnt sie lesen.'],
    ['groups', 'group', 'Klassenchat, Gruppen, Fotos und Sprachnachrichten', [
        'Hast du in den Einstellungen deine <strong>Klasse</strong> eingetragen, bist du automatisch im <strong>Klassenchat</strong> (Chat → „Klasse …“).',
        'Eigene Gruppe: <strong>Chat → Neue Gruppe</strong>, Namen eingeben, Freund:innen auswählen. Über das <strong>i</strong> oben rechts siehst du die Mitglieder, kannst Leute hinzufügen, die Gruppe stummschalten oder verlassen.',
        'Im Chat schickst du mit dem <strong>Kamera-Symbol</strong> ein Foto. Ist das Textfeld leer, wird der Senden-Knopf zum <strong>Mikrofon</strong>: antippen, sprechen, auf Senden tippen.',
        '<strong>Lange auf eine Nachricht drücken</strong> (am Computer: Doppelklick) → mit einem Emoji reagieren oder die eigene Nachricht für alle löschen.',
        'Zwei Haken <strong>✓✓</strong> heißen: gelesen (in Gruppen: von allen).',
    ], ''],
    ['termine', 'bell', 'Termine, Hausaufgaben und Erinnerungen', [
        'Öffne <strong>Bereiche → Termine</strong>. Dort stehen die Termine deiner Klasse und der ganzen Schule.',
        'Mit <strong>+</strong> trägst du Hausaufgaben, Tests, Schularbeiten oder Abgaben ein – alle in deiner Klasse sehen sie.',
        'Erledigt? Tippe auf den <strong>Kreis</strong> rechts – dann wirst du daran nicht mehr erinnert.',
        'Am Abend vorher bekommst du eine <strong>Erinnerung</strong> aufs Handy. Fällt morgen eine Stunde aus oder ändert sich der Raum, meldet CONNEX das auch (dafür im Stundenplan deine Klasse wählen).',
    ], 'Schultermine wie Elternsprechtag oder Ausflüge tragen Lehrkräfte und Admins ein.'],
    ['poll', 'chart', 'Umfrage starten', [
        'Schreib im <strong>Feed</strong> deine Frage, z. B. „Wann treffen wir uns zum Lernen?“.',
        'Tippe auf das <strong>Diagramm-Symbol</strong> neben dem Foto-Knopf und trag 2–6 Antworten ein. Wenn mehrere Antworten erlaubt sein sollen, setz das Häkchen.',
        'Nach dem Abstimmen siehst du das Ergebnis – es ändert sich live, wenn andere abstimmen. Nochmal tippen nimmt deine Stimme zurück.',
    ], ''],
    ['brett', 'pin', 'Schwarzes Brett und Fahrgemeinschaften', [
        'Öffne <strong>Bereiche → Schwarzes Brett</strong>.',
        'Unten legst du einen Eintrag an: verkaufen, verschenken, suchen, verloren, gefunden oder <strong>Fahrgemeinschaft</strong> (mit Zeit und Strecke) – gern mit Foto.',
        'Interesse? Schreib eine <strong>Antwort</strong> unter den Eintrag – die Person bekommt eine Benachrichtigung.',
        'Weg oder erledigt? Tippe in deinem Eintrag auf <strong>„Als erledigt markieren“</strong>.',
    ], ''],
    ['speiseplan', 'food', 'Speiseplan', [
        'Unter <strong>Bereiche → Speiseplan</strong> siehst du, was es in der Kantine und im Internat gibt. Das heutige Mittagessen steht auch direkt auf der Bereiche-Seite.',
        'Lehrkräfte und Admins tragen den Plan über das <strong>Stift-Symbol</strong> ein.',
    ], ''],
    ['karteikarten', 'cards', 'Karteikarten lernen', [
        'Öffne <strong>Bereiche → Karteikarten</strong> und leg einen Stapel an. Viele Karten auf einmal: eine pro Zeile, „Vorderseite ; Rückseite“ (auch aus Excel kopierbar).',
        'Tippe auf <strong>„Lernen“</strong>, dreh die Karte um und sag ehrlich: <strong>Nochmal</strong>, <strong>Schwer</strong> oder <strong>Gewusst</strong>.',
        'Was du kannst, kommt erst nach Tagen wieder; was du nicht kannst, gleich nochmal. So lernst du mit wenig Zeit am meisten.',
        'Mit „Mit meiner Klasse teilen“ können alle aus deiner Klasse deinen Stapel lernen (jede:r mit eigenem Fortschritt).',
    ], ''],
    ['bewertung', 'grade', 'Noten (Bewertungen der Lehrkräfte)', [
        '<strong>Schüler:innen:</strong> Bereiche → <strong>Meine Noten</strong> zeigt jedes Fach, in dem eine Lehrkraft ein Notenbuch führt – mit allen Einträgen, dem Zwischenstand pro Kategorie und dem Notenvorschlag.',
        'Mit dem <strong>Notenkalkulator</strong> probierst du aus, was z. B. ein Zweier beim nächsten Test bewirken würde. Gespeichert wird dabei nichts.',
        '<strong>Lehrkräfte:</strong> Notenbuch pro Klasse und Fach anlegen (Notendurchschnitt oder Punkteschema), Kategorien gewichten, Leistung anlegen und für die ganze Klasse eintragen – oder eine Person öffnen und alles auf einmal.',
        'Mitarbeit mit <strong>+ / o+ / o / o− / −</strong>, <strong>NB</strong> = nicht beurteilt (kann nachgebracht werden), <strong>FEHLT</strong> = muss nachgebracht werden. Export als Excel oder PDF.',
    ], 'Neue Bewertungen kommen als Benachrichtigung, wenn du das unter Einstellungen → Benachrichtigungen eingeschaltet hast.'],
    ['noten', 'grade', 'Notenrechner und Lern-Timer', [
        '<strong>Bereiche → Notenrechner:</strong> Fach anlegen, Noten eintragen – du siehst sofort den Schnitt. Schularbeiten zählen doppelt. Die Noten bleiben nur auf deinem Gerät.',
        '<strong>Bereiche → Lern-Timer:</strong> 25 Minuten konzentriert lernen, dann 5 Minuten Pause (nach 4 Runden eine lange Pause). Die Zeiten kannst du ändern.',
        'Im <strong>Lernhilfe-Call</strong> gibt es den Timer für alle: auf <strong>Timer</strong> tippen und starten – alle sehen dieselbe Zeit.',
    ], ''],
    ['arbeitsblaetter', 'sheet', 'Arbeitsblätter ausfüllen (und erstellen)', [
        'Öffne <strong>Bereiche → Arbeitsblätter</strong>. Blätter deiner Lehrkräfte füllst du direkt auf dem Blatt aus – es wird beim Tippen automatisch gespeichert.',
        'Fertig? Tippe auf <strong>„Abgeben“</strong>. Danach siehst du – wenn die Lehrkraft es erlaubt – was richtig war, und später die Bewertung.',
        '<strong>Für Lehrkräfte:</strong> Blatt als Foto oder PDF hochladen. CONNEX erkennt <strong>automatisch</strong> Tabellen, Kästen mit Fragen, Antwortlinien (auch gepunktete), Antwortkreise „o“ und Kästchen – schiefe Fotos werden dabei gerade gerichtet. Danach nur noch prüfen; fehlt etwas, mit Finger oder Maus ein Rechteck dorthin ziehen, wo die Antwort hinkommt. Hohe Rechtecke werden mehrzeilig, kleine Quadrate zu Kästchen zum Ankreuzen. Bei Lösungen kannst du Alternativen mit | trennen (z. B. „Volt|V“).',
        '<strong>Tabellen:</strong> Rechteck über die ganze Tabelle ziehen, als Art „Tabelle“ wählen, Zeilen und Spalten einstellen und die pinken Trennlinien auf die gedruckten Linien schieben. Überschriftenzeile bzw. Beschriftungsspalte bleiben frei; Lösungen trägst du pro Zelle ein.',
        '<strong>„Veröffentlichen“</strong> schickt das Blatt an die Klasse; die Abgabefrist erscheint automatisch in Termine. Unter <strong>„Abgaben“</strong> siehst du, wer fertig ist, mit automatischer Punktezahl.',
    ], ''],
    ['books', 'library', 'Schulbücher (digi4school) verwenden', [
        'Öffne <strong>Bereiche → Schulbücher</strong>. Bücher, die deine Lehrkraft für deine Klasse eingetragen hat, sind schon da – tippe einfach auf <strong>„Öffnen“</strong>.',
        'Beim ersten Mal meldest du dich auf der digi4school-Seite mit deinem <strong>digi4school-Konto</strong> an (nicht mit deinem CONNEX-Passwort).',
        'Eigenes Buch hinzufügen: Öffne das Buch auf digi4school, <strong>kopiere die Adresse</strong> aus der Adresszeile, tippe in CONNEX auf <strong>„Buch hinzufügen“</strong> → <strong>„Link einfügen“</strong>, gib den Titel ein und speichere.',
        'Noch kein Buch freigeschaltet? Der <strong>Code</strong> klebt hinten auf deinem gedruckten Schulbuch. Einlösen kannst du ihn auf digi4school.at.',
    ], 'CONNEX speichert nie dein digi4school-Passwort.'],
    ['materials', 'book', 'Lernmaterial teilen', [
        'Öffne <strong>Bereiche → Lernmaterial</strong> und tippe auf <strong>„Hochladen“</strong>.',
        'Mach ein Foto (z. B. vom Tafelbild) oder wähle eine Datei (PDF, Word, …).',
        'Gib einen <strong>Titel</strong> ein. Wenn du willst, wählst du ein <strong>Schulbuch</strong> und die <strong>Seite</strong> dazu.',
        'Tippe auf <strong>„Hochladen“</strong> – fertig, deine Klasse kann es jetzt sehen.',
    ], 'Lade nur eigene Sachen hoch – keine eingescannten Schulbücher.'],
    ['timetable', 'calendar', 'Stundenplan aus WebUntis', [
        'Öffne <strong>Bereiche → Stundenplan</strong>.',
        'Wähle bei „Deine Klasse“ deine Klasse aus und tippe auf <strong>„Stundenplan laden“</strong> – ganz ohne WebUntis-Login. Entfall und Vertretungen siehst du automatisch.',
        'Lieber selbst eintragen? Unter „Oder Stunden selbst eintragen“ gibst du Fach, Tag, Uhrzeit und Raum ein.',
        'Deine heutigen Stunden siehst du dann auch unter <strong>Bereiche</strong> („Als Nächstes“).',
    ], ''],
    ['password', 'key', 'Passwort vergessen?', [
        'Tippe bei der Anmeldung auf <strong>„Passwort vergessen?“</strong>.',
        'Hast du eine E-Mail-Adresse hinterlegt, bekommst du einen Link zum Zurücksetzen.',
        'Ohne E-Mail: Frag deine Lehrkraft oder eine Admin-Person – sie kann dir einen Link erstellen.',
    ], 'Tipp: Trag in den Einstellungen eine E-Mail-Adresse ein, dann geht es beim nächsten Mal schneller.'],
    ['safety', 'shield', 'Sicherheit und Privatsphäre', [
        'Teile dein Passwort mit niemandem – auch nicht mit Freund:innen.',
        'Poste keine Fotos von anderen Personen ohne deren Erlaubnis.',
        'Etwas Unangenehmes gesehen? Tippe darunter auf <strong>„melden“</strong> – bei Beiträgen, Kommentaren, am Schwarzen Brett, beim Lernmaterial und im Profil einer Person (z. B. unangebrachter Name oder Profilbild).',
        'Eine <strong>private Nachricht</strong> melden: im Chat lange auf die Nachricht drücken und <strong>⚑</strong> wählen. Nur die Admins sehen die gemeldete Nachricht – nicht deinen ganzen Chat – und niemand erfährt, wer gemeldet hat.',
        'Bei Verstößen können Admins verwarnen oder ein Konto sperren. Eine Verwarnung siehst du beim nächsten Öffnen von CONNEX – mit Grund und worum es geht; alle findest du unter <strong>MyLBS → Einstellungen</strong>.',
        'Am Schul-PC: Melde dich am Ende ab (<strong>MyLBS → Abmelden</strong>).',
    ], ''],
];

layout_start('Hilfe', ['back' => url($user ? '/home/app/' : '/'), 'narrow' => true, 'active' => $user ? 'apps' : '']);
?>
<div class="page-head keep"><div><h1>Hilfe &amp; Anleitungen</h1><p>Schritt für Schritt erklärt – tippe auf ein Thema.</p></div></div>

<a class="panel" href="<?= e(url('/help/neu/')) ?>" style="display:flex;gap:12px;align-items:center">
    <span class="tile-icon" style="margin:0"><?= icon('info') ?></span>
    <span style="flex:1"><strong>Was ist neu?</strong><br><span class="muted small">Alle Neuerungen von CONNEX – aktuell v<?= e(APP_VERSION) ?></span></span>
    <?= icon('chevron', 'chev') ?>
</a>

<div class="help-index chips">
    <?php foreach ($guides as [$id, $ic, $title]): ?>
        <a class="chip" href="#<?= e($id) ?>"><?= e($title) ?></a>
    <?php endforeach; ?>
</div>

<?php foreach ($guides as $i => [$id, $ic, $title, $steps, $tip]): ?>
    <details class="panel guide" id="<?= e($id) ?>" <?= $i === 0 ? 'open' : '' ?>>
        <summary><span class="tile-icon"><?= icon($ic) ?></span><span><?= e($title) ?></span><?= icon('chevron', 'chev') ?></summary>
        <ol class="steps">
            <?php foreach ($steps as $s): ?><li><?= $s /* trusted static HTML */ ?></li><?php endforeach; ?>
        </ol>
        <?php if ($tip !== ''): ?><p class="guide-tip">💡 <?= e($tip) ?></p><?php endif; ?>
    </details>
<?php endforeach; ?>

<div class="panel" style="text-align:center">
    <h2>Noch Fragen?</h2>
    <p class="muted" style="margin-bottom:12px">Schreib uns – wir helfen gern.</p>
    <a class="btn" href="<?= e(url('/account/feedback/')) ?>"><?= icon('feedback') ?> Frage stellen</a>
</div>
<script nonce="<?= e(csp_nonce()) ?>">
  // Open the guide that was linked to (e.g. /help/#books)
  const open = () => { const d = location.hash && document.querySelector(location.hash); if (d && d.tagName === 'DETAILS') { d.open = true; d.scrollIntoView({ block: 'start' }); } };
  addEventListener('hashchange', open); open();
</script>
<?php layout_end();
