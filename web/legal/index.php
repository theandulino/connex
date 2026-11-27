<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

layout_start('Rechtliches', ['narrow' => true, 'back' => url(current_user() ? '/account/' : '/')]);
?>
<div class="page-head"><div><h1>Rechtliches</h1><p>Alle rechtlichen Informationen zu CONNEX.</p></div></div>
<div class="list">
    <a class="list-item" href="<?= e(url('/legal/impressum/')) ?>"><?= icon('info') ?><div class="grow"><div class="title">Impressum</div><div class="sub">Angaben gemäß § 5 ECG und § 25 MedienG</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/datenschutz/')) ?>"><?= icon('shield') ?><div class="grow"><div class="title">Datenschutzerklärung</div><div class="sub">Welche Daten wir speichern und warum</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/terms-of-service/')) ?>"><?= icon('file') ?><div class="grow"><div class="title">Nutzungsbedingungen</div><div class="sub">Regeln für ein gutes Miteinander</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/verantwortliche/')) ?>"><?= icon('users') ?><div class="grow"><div class="title">Verantwortliche</div><div class="sub">Wer hinter CONNEX steht</div></div><?= icon('chevron', 'chev') ?></a>
</div>
<?php layout_end();
