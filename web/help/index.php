<?php
/** Hilfe — simple step-by-step guides for everyone. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = current_user();

/** [id, icon, title, steps[], tip] */
$guides = [
    ['start', 'info', 'Was ist CONNEX?', [
        'CONNEX ist die App deiner Schule: Neuigkeiten, Chat, Lernmaterial, Stundenplan und Schulbücher an einem Ort.',
        'Unten (am Handy) bzw. oben (am Computer) findest du die 5 Hauptbereiche: <strong>Feed</strong>, <strong>Bereiche</strong>, <strong>Chat</strong>, <strong>Freunde</strong> und <strong>MyLBS</strong> (dein Profil).',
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
        'Etwas Unangenehmes gesehen? Melde es über <strong>Feedback → „Inhalt melden“</strong>. Admins kümmern sich darum.',
        'Am Schul-PC: Melde dich am Ende ab (<strong>MyLBS → Abmelden</strong>).',
    ], ''],
];

layout_start('Hilfe', ['back' => url($user ? '/home/app/' : '/'), 'narrow' => true, 'active' => $user ? 'apps' : '']);
?>
<div class="page-head keep"><div><h1>Hilfe &amp; Anleitungen</h1><p>Schritt für Schritt erklärt – tippe auf ein Thema.</p></div></div>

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
