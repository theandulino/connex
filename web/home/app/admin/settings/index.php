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

// Several schools: the Android link file is shared, only the platform's admins change it.
$androidAllowed = !multi_school() || platform_admin();

if (is_post() && input('do') === 'school' && multi_school()) {
    $f = [];
    foreach (['name' => 120, 'short' => 32, 'city' => 80, 'me_label' => 20, 'untis_server' => 120, 'untis_school' => 120, 'untis_name' => 160] as $k => $max) {
        $f[$k] = str_cut(input($k), $max);
    }
    $f['untis_server'] = strtolower(preg_replace('~^https?://|/.*$~i', '', $f['untis_server']));
    if (str_len($f['name']) < 3) {
        flash('error', 'Bitte gib den Namen der Schule an.');
    } elseif ($f['untis_server'] !== '' && !preg_match('/^[a-z0-9-]+\.webuntis\.com$/', $f['untis_server'])) {
        flash('error', 'Der WebUntis-Server sieht so aus: schule.webuntis.com');
    } else {
        platform_db()->run(
            'UPDATE schools SET name = ?, short = ?, city = ?, me_label = ?, untis_server = ?, untis_school = ?, untis_name = ? WHERE slug = ?',
            [$f['name'], $f['short'] !== '' ? $f['short'] : $f['name'], $f['city'], $f['me_label'], $f['untis_server'], $f['untis_school'], $f['untis_name'], school_slug()]
        );
        flash('success', 'Angaben zur Schule gespeichert.');
    }
    redirect(url('/home/app/admin/settings/') . '#schule');
}

if (is_post() && input('do') === 'android' && $androidAllowed) {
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

<?php if (multi_school()): ?>
<form method="post" class="form panel" id="schule" style="margin-top:16px">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="school">
    <h2>Schule</h2>
    <p class="muted small">So heißt eure Schule in CONNEX. Adresse: <strong><?= e(school_slug() . '.' . platform_domain()) ?></strong></p>
    <div class="field">
        <label for="s_name">Name</label>
        <input type="text" id="s_name" name="name" value="<?= e(school('name')) ?>" maxlength="120" required>
    </div>
    <div class="form-row">
        <div class="field"><label for="s_short">Kurzform</label><input type="text" id="s_short" name="short" value="<?= e(school('short')) ?>" maxlength="32"></div>
        <div class="field"><label for="s_city">Ort</label><input type="text" id="s_city" name="city" value="<?= e(school('city')) ?>" maxlength="80"></div>
    </div>
    <div class="field">
        <label for="s_me">Name des Profil-Bereichs</label>
        <input type="text" id="s_me" name="me_label" value="<?= e(school('me_label')) ?>" maxlength="20" placeholder="Profil">
        <p class="hint">Steht in der Navigation, z. B. „Profil“ oder „MyLBS“.</p>
    </div>
    <h3 style="margin-top:14px">WebUntis (Stundenplan)</h3>
    <div class="form-row">
        <div class="field"><label for="s_us">Server</label><input type="text" id="s_us" name="untis_server" value="<?= e(school('untis_server')) ?>" maxlength="120" placeholder="schule.webuntis.com" autocapitalize="none"></div>
        <div class="field"><label for="s_usc">Schulname in WebUntis</label><input type="text" id="s_usc" name="untis_school" value="<?= e(school('untis_school')) ?>" maxlength="120" autocapitalize="none"></div>
    </div>
    <div class="field">
        <label for="s_un">Anzeigename</label>
        <input type="text" id="s_un" name="untis_name" value="<?= e(school('untis_name')) ?>" maxlength="160">
        <p class="hint">„Schulname in WebUntis“ steht im WebUntis-Link eurer Schule nach „school=“. Alles leer lassen, wenn jede:r die Schule selbst sucht. Passwörter werden nie gespeichert.</p>
    </div>
    <button class="btn btn-secondary"><?= icon('check') ?> Schule speichern</button>
</form>
<?php endif; ?>

<?php if ($androidAllowed):
$androidFps = setting('android_sha256');
$assetlinksLive = is_file(ASSETLINKS_FILE);
$assetlinksUrl = app_origin() . url('/.well-known/assetlinks.json');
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
<?php endif; ?>
<?php layout_end();
