<?php
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();

/*
 * Android app (Play Store, Trusted Web Activity): Google checks
 * /.well-known/assetlinks.json to confirm that the app and this website belong
 * together — then the app opens without a browser address bar.
 */
const ASSETLINKS_FILE = APP_ROOT . '/.well-known/assetlinks.json';
const ANDROID_DEFAULT_PACKAGE = 'at.infinisync.connex';

/** @return string[]|string  normalised fingerprints, or an error message */
function parse_fingerprints(string $raw): array|string
{
    $out = [];
    foreach (preg_split('/[\s,;]+/', strtoupper($raw), -1, PREG_SPLIT_NO_EMPTY) as $fp) {
        $fp = str_replace('-', ':', $fp);
        if (preg_match('/^[0-9A-F]{64}$/', $fp)) {           // pasted without colons
            $fp = implode(':', str_split($fp, 2));
        }
        if (!preg_match('/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/', $fp)) {
            return 'Ungültiger Fingerabdruck: „' . str_cut($fp, 30) . '“. Erwartet werden 32 Hex-Paare wie AB:CD:EF:…';
        }
        $out[$fp] = true;
    }
    return array_keys($out);
}

function write_assetlinks(string $package, array $fingerprints): bool
{
    if (!$fingerprints) {
        return !is_file(ASSETLINKS_FILE) || @unlink(ASSETLINKS_FILE);
    }
    $json = json_encode([[
        'relation' => ['delegate_permission/common.handle_all_urls'],
        'target' => ['namespace' => 'android_app', 'package_name' => $package, 'sha256_cert_fingerprints' => $fingerprints],
    ]], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    return @file_put_contents(ASSETLINKS_FILE, $json . "\n") !== false;
}

if (is_post() && input('do') === 'android') {
    $package = input('android_package') ?: ANDROID_DEFAULT_PACKAGE;
    $fps = parse_fingerprints(input('android_sha256'));
    if (!preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/', $package)) {
        flash('error', 'Der Paketname muss wie „at.infinisync.connex“ aussehen (klein, mit Punkten).');
    } elseif (is_string($fps)) {
        flash('error', $fps);
    } elseif (!write_assetlinks($package, $fps)) {
        flash('error', 'Die Datei konnte nicht geschrieben werden. Auf dem Server einmal „sudo bash install.sh update“ ausführen (setzt die Berechtigungen).');
    } else {
        set_setting('android_package', $package);
        set_setting('android_sha256', implode("\n", $fps));
        admin_log('android', null, $package . ' · ' . count($fps) . ' Fingerabdrücke');
        flash('success', $fps ? 'Android-Verknüpfung gespeichert – ' . count($fps) . ' Fingerabdruck' . (count($fps) > 1 ? 'e' : '') . ' veröffentlicht.' : 'Android-Verknüpfung entfernt.');
    }
    redirect(url('/home/app/admin/settings/') . '#android');
}

if (is_post()) {
    $announcement = input('announcement');
    $code = input('registration_code');
    if (str_len($announcement) > 300 || str_len($code) > 64) {
        flash('error', 'Ankündigung (max. 300) oder Code (max. 64 Zeichen) zu lang.');
    } else {
        if ($announcement !== '' && $announcement !== setting('announcement')) {
            // New announcement → notify everyone who switched on notifications.
            push_queue(array_map('intval', array_column(q_all('SELECT DISTINCT user_id FROM push_subs'), 'user_id')), 'news', [
                'title' => '📣 Neuigkeit von der Schule',
                'body' => $announcement,
                'url' => url('/home/'),
                'tag' => 'news',
            ]);
        }
        set_setting('announcement', $announcement);
        set_setting('registration_open', empty($_POST['registration_open']) ? '0' : '1');
        set_setting('registration_code', $code);
        set_setting('classes', implode("\n", parse_classes(input('classes'))));
        if (ms_enabled()) {
            set_setting('register_ms_only', empty($_POST['register_ms_only']) ? '0' : '1');
        }
        admin_log('settings', null, 'Registrierung ' . (empty($_POST['registration_open']) ? 'zu' : 'offen') . ($announcement !== '' ? ' · Ankündigung: ' . str_cut($announcement, 120) : ''));
        flash('success', 'Einstellungen gespeichert.');
    }
    redirect(url('/home/app/admin/settings/'));
}

// Classes people already have, as a hint for filling in the list.
$classesInUse = parse_classes(implode("\n", array_column(q_all("SELECT DISTINCT class_name FROM users WHERE class_name != '' ORDER BY class_name"), 'class_name')));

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
    <div class="panel" id="microsoft">
        <h2>Anmeldung mit Microsoft</h2>
        <?php if (ms_enabled()): ?>
            <p class="muted small">Eingerichtet für den Mandanten <code><?= e(ms_tenant()) ?></code>, erlaubt sind nur Adressen <strong>@<?= e(implode(', @', ms_allowed_domains())) ?></strong>.</p>
            <label class="check"><input type="checkbox" name="register_ms_only" value="1" <?= setting('register_ms_only', '0') === '1' ? 'checked' : '' ?>>
                <span><strong>Neue Konten nur über Microsoft</strong><br><span class="muted small">Registrieren können sich dann nur Personen mit einer Schuladresse – über „Mit Microsoft registrieren“. Dabei legen sie auch ein Passwort fest. Anmelden geht für alle weiterhin mit Microsoft <em>oder</em> mit Benutzername und Passwort.</span></span></label>
        <?php else: ?>
            <p class="muted small">Noch nicht eingerichtet. Dafür in der <code>.env</code> auf dem Server <code>MS_CLIENT_ID</code> und <code>MS_CLIENT_SECRET</code> eintragen (Anleitung: <code>docs/microsoft-login.md</code>).</p>
        <?php endif; ?>
        <p class="hint">Redirect-URI für die App-Registrierung in Microsoft Entra: <code><?= e(ms_redirect_uri()) ?></code></p>
    </div>
    <div class="panel">
        <h2>Klassen</h2>
        <div class="field">
            <label for="classes">Klassen zur Auswahl (eine pro Zeile)</label>
            <textarea id="classes" name="classes" rows="6" placeholder="1A&#10;1B&#10;2A" style="font-family:ui-monospace,monospace"><?= e(setting('classes')) ?></textarea>
            <p class="hint">Beim Registrieren und im Profil kann man nur diese Klassen wählen (oder „Keine Klasse“, z. B. für Lehrkräfte). Leer lassen = Klasse frei eintippen.</p>
            <?php if ($classesInUse): ?><p class="hint">Bisher eingetragen: <?= e(implode(', ', array_slice($classesInUse, 0, 60))) ?></p><?php endif; ?>
        </div>
    </div>
    <button class="btn">Speichern</button>
</form>

<?php
$androidFps = setting('android_sha256');
$assetlinksLive = is_file(ASSETLINKS_FILE);
$assetlinksUrl = rtrim((string) config('APP_URL', ''), '/') . url('/.well-known/assetlinks.json');
?>
<form method="post" class="form panel" id="android" style="margin-top:16px">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="android">
    <h2>Android-App (Play Store)</h2>
    <p class="muted small">Damit die CONNEX-App aus dem Play Store <strong>ohne Browser-Adressleiste</strong> startet, muss Google sehen, dass App und Website zusammengehören. Trag dazu hier die Fingerabdrücke ein (Anleitung: <code>docs/play-store.md</code>, Schritt 5).</p>
    <div class="field">
        <label for="android_package">Paketname (Package ID)</label>
        <input type="text" id="android_package" name="android_package" value="<?= e(setting('android_package', ANDROID_DEFAULT_PACKAGE)) ?>" maxlength="150" autocomplete="off" autocapitalize="none">
        <p class="hint">Muss genau dem Namen entsprechen, den du in PWABuilder verwendet hast. Später nicht mehr änderbar.</p>
    </div>
    <div class="field">
        <label for="android_sha256">SHA-256-Fingerabdrücke (einer pro Zeile)</label>
        <textarea id="android_sha256" name="android_sha256" rows="3" placeholder="AB:CD:EF:… (Play Console → App-Integrität → App-Signaturschlüssel)" style="font-family:monospace;font-size:13px"><?= e($androidFps) ?></textarea>
        <p class="hint">Trag <strong>beide</strong> ein: den App-Signaturschlüssel aus der Play Console <em>und</em> den Upload-Schlüssel aus dem PWABuilder-Download.</p>
    </div>
    <p class="small"><?= $assetlinksLive
        ? '✓ Veröffentlicht: <a class="text-link" href="' . e($assetlinksUrl) . '" target="_blank" rel="noopener">' . e($assetlinksUrl) . '</a>'
        : '<span class="muted">Noch nicht veröffentlicht – es sind keine Fingerabdrücke gespeichert.</span>' ?></p>
    <button class="btn btn-secondary"><?= icon('check') ?> Android-Verknüpfung speichern</button>
</form>
<?php layout_end();
