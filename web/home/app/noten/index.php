<?php
/** Notenrechner — grades and averages per subject. Everything stays in this browser (assets/js/study.js). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

require_login();
layout_start('Notenrechner', ['active' => 'apps', 'narrow' => true, 'back' => url('/home/app/'), 'live' => false]);
?>
<div class="page-head"><div><h1>Notenrechner</h1><p>Trag deine Noten ein und sieh deinen Schnitt pro Fach.</p></div></div>

<div id="grades">
    <div class="panel grade-overall" data-overall>
        <span class="muted small">Gesamtschnitt</span>
        <strong>–</strong>
        <span class="muted small">Schularbeiten zählen doppelt, Hausübungen halb.</span>
    </div>

    <div data-subjects></div>
    <div data-empty><?= empty_state('grade', 'Noch keine Fächer', 'Leg unten dein erstes Fach an, z. B. „Mathematik“.') ?></div>

    <form class="panel grade-new" data-add-subject>
        <input type="text" maxlength="50" placeholder="Neues Fach, z. B. Fachtheorie" list="subjects" aria-label="Neues Fach" required>
        <button class="btn"><?= icon('plus') ?> Fach</button>
    </form>
    <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>

    <p class="muted small" style="text-align:center"><?= icon('shield', 'inline') ?> Deine Noten bleiben nur auf diesem Gerät – sie werden nicht an CONNEX geschickt.</p>
</div>
<noscript><div class="alert">Der Notenrechner braucht JavaScript.</div></noscript>
<script src="<?= e(url('/assets/js/study.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<style>.icon.inline{display:inline;width:14px;height:14px;vertical-align:-2px}</style>
<?php layout_end();
