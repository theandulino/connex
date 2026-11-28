<?php
/** "App installieren" — one-tap install where the browser allows it, clear steps everywhere else. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = current_user();
$host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? 'connex'))[0]);

$platforms = [
    'android' => ['Android (Chrome)', [
        'Öffne <strong>' . e($host) . '</strong> in <strong>Chrome</strong>.',
        'Tippe oben rechts auf die <strong>drei Punkte ⋮</strong>.',
        'Tippe auf <strong>„App installieren“</strong> (manchmal heißt es <strong>„Zum Startbildschirm hinzufügen“</strong>).',
        'Wähle <strong>„Installieren“</strong> – <strong>nicht</strong> „Verknüpfung erstellen“. Nur dann öffnet sich CONNEX ohne Adressleiste und erscheint bei deinen Apps.',
    ]],
    'ios' => ['iPhone / iPad', [
        'Öffne <strong>' . e($host) . '</strong> in <strong>Safari</strong>.',
        'Tippe unten auf <strong>Teilen</strong> – das Quadrat mit dem Pfeil nach oben <span aria-hidden="true">⬆️</span>.',
        'Scrolle nach unten und tippe auf <strong>„Zum Home-Bildschirm“</strong>.',
        'Siehst du den Schalter <strong>„Als Web-App öffnen“</strong>, lass ihn <strong>eingeschaltet</strong> – sonst öffnet sich CONNEX in Safari mit Adressleiste.',
        'Tippe oben rechts auf <strong>„Hinzufügen“</strong>. Fertig – CONNEX ist jetzt auf deinem Home-Bildschirm.',
    ]],
    'samsung' => ['Samsung Internet', [
        'Öffne <strong>' . e($host) . '</strong> in <strong>Samsung Internet</strong>.',
        'Tippe unten auf das <strong>Menü ☰</strong>.',
        'Tippe auf <strong>„Seite hinzufügen zu“</strong> → <strong>„Startbildschirm“</strong>.',
        'Bestätige mit <strong>„Hinzufügen“</strong>.',
    ]],
    'desktop' => ['Computer (Chrome / Edge)', [
        'Öffne <strong>' . e($host) . '</strong> in <strong>Chrome</strong> oder <strong>Edge</strong>.',
        'Klicke rechts in der <strong>Adressleiste</strong> auf das Symbol <strong>„App installieren“</strong> (Bildschirm mit Pfeil).',
        'Kein Symbol? Menü <strong>⋮</strong> bzw. <strong>…</strong> → <strong>„Streamen, speichern und teilen“</strong> / <strong>„Apps“</strong> → <strong>„CONNEX installieren“</strong>.',
        'Klicke auf <strong>„Installieren“</strong>. CONNEX öffnet sich dann in einem eigenen Fenster.',
    ]],
];

layout_start('App installieren', [
    'back' => url($user ? '/home/app/mylbs/' : '/'),
    'narrow' => true,
    'active' => $user ? 'me' : '',
    'description' => 'So installierst du CONNEX als App auf deinem Handy oder Computer.',
]);
?>
<div class="page-head keep"><div><h1>CONNEX als App</h1><p>Eigenes Symbol, Vollbild, startet blitzschnell – ganz ohne App Store.</p></div></div>

<section class="panel install-hero" data-install-state>
    <img src="<?= e(url('/assets/icons/icon-192.png')) ?>" alt="" width="72" height="72">
    <div class="grow">
        <div data-state="installed" hidden>
            <h2>✓ Du nutzt CONNEX schon als App</h2>
            <p class="muted small">Alles erledigt. Du findest CONNEX bei deinen Apps bzw. auf dem Home-Bildschirm.</p>
        </div>
        <div data-state="prompt" hidden>
            <h2>Bereit zum Installieren</h2>
            <p class="muted small">Ein Tipp genügt – dein Browser fragt noch einmal nach.</p>
            <button class="btn" data-install style="margin-top:10px"><?= icon('download') ?> Jetzt installieren</button>
        </div>
        <div data-state="manual">
            <h2>So geht's in 1 Minute</h2>
            <p class="muted small">Folge den Schritten für dein Gerät. Wir haben es schon für dich ausgewählt.</p>
        </div>
    </div>
</section>

<div class="segmented install-tabs" role="tablist" aria-label="Gerät wählen">
    <?php foreach ($platforms as $key => [$label]): ?>
        <label><input type="radio" name="platform" value="<?= e($key) ?>" <?= $key === 'android' ? 'checked' : '' ?>><span><?= e($label) ?></span></label>
    <?php endforeach; ?>
</div>

<?php foreach ($platforms as $key => [$label, $steps]): ?>
    <section class="panel install-steps" data-platform="<?= e($key) ?>" <?= $key === 'android' ? '' : 'hidden' ?>>
        <h2><?= e($label) ?></h2>
        <ol class="steps">
            <?php foreach ($steps as $s): ?><li><?= $s /* trusted static HTML */ ?></li><?php endforeach; ?>
        </ol>
    </section>
<?php endforeach; ?>

<div class="panel">
    <h2>Klappt nicht?</h2>
    <ul class="faq">
        <li><strong>Adressleiste oben sichtbar?</strong> Dann wurde nur ein Lesezeichen gespeichert. Symbol vom Startbildschirm entfernen und CONNEX nach der Anleitung oben neu installieren (bei Android „Installieren“ wählen, nicht „Verknüpfung“).</li>
        <li><strong>Kein „Installieren“-Knopf?</strong> Das ist normal, wenn die Frage einmal weggeklickt wurde – der Browser fragt dann monatelang nicht mehr. Nimm einfach den Weg über das Menü (Schritte oben).</li>
        <li><strong>iPhone:</strong> Es funktioniert in <strong>Safari</strong> am zuverlässigsten. Öffnest du CONNEX aus Instagram, WhatsApp &amp; Co., tippe zuerst auf „In Safari öffnen“.</li>
        <li><strong>Android:</strong> Öffne CONNEX in <strong>Chrome</strong> (nicht in einer App wie WhatsApp oder Instagram).</li>
        <li><strong>Schon installiert?</strong> Dann steht im Menü „App öffnen“ statt „Installieren“.</li>
    </ul>
    <p class="small" style="margin-top:12px"><a class="text-link" href="<?= e(url('/help/')) ?>">Weitere Hilfe</a> · <a class="text-link" href="<?= e(url('/account/feedback/')) ?>">Problem melden</a></p>
</div>
<?php layout_end();
