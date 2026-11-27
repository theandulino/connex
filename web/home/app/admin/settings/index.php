<?php
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();

if (is_post()) {
    $announcement = input('announcement');
    $code = input('registration_code');
    if (str_len($announcement) > 300 || str_len($code) > 64) {
        flash('error', 'Ankündigung (max. 300) oder Code (max. 64 Zeichen) zu lang.');
    } else {
        set_setting('announcement', $announcement);
        set_setting('registration_open', empty($_POST['registration_open']) ? '0' : '1');
        set_setting('registration_code', $code);
        flash('success', 'Einstellungen gespeichert.');
    }
    redirect(url('/home/app/admin/settings/'));
}

layout_start('Einstellungen', ['active' => 'apps', 'back' => url('/home/app/admin/'), 'narrow' => true]);
?>
<div class="page-head"><div><h1>Plattform-Einstellungen</h1></div></div>
<form method="post" class="form">
    <?= csrf_field() ?>
    <div class="panel">
        <h2>Ankündigung</h2>
        <div class="field">
            <label for="announcement">Banner für alle Seiten</label>
            <textarea id="announcement" name="announcement" maxlength="300" rows="2" placeholder="z. B. Morgen kein Unterricht wegen Konferenz"><?= e(setting('announcement')) ?></textarea>
            <p class="hint">Leer lassen, um das Banner auszublenden. Links werden automatisch klickbar.</p>
        </div>
    </div>
    <div class="panel">
        <h2>Registrierung</h2>
        <div class="form">
            <label class="check"><input type="checkbox" name="registration_open" value="1" <?= setting('registration_open', '1') === '1' ? 'checked' : '' ?>>
                <span><strong>Neue Registrierungen erlauben</strong><br><span class="muted small">Wenn aus, können sich keine neuen Personen anmelden.</span></span></label>
            <div class="field">
                <label for="registration_code">Schul-Code</label>
                <input type="text" id="registration_code" name="registration_code" value="<?= e(setting('registration_code')) ?>" maxlength="64" autocomplete="off" placeholder="leer = kein Code nötig">
                <p class="hint">Nur wer diesen Code kennt, kann sich registrieren – z. B. im Unterricht verteilen.</p>
            </div>
        </div>
    </div>
    <button class="btn">Speichern</button>
</form>
<?php layout_end();
