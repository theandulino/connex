<?php
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$errors = [];

if (is_post()) {
    $do = input('do');

    if ($do === 'avatar') {
        $stored = store_image($_FILES['avatar'] ?? [], AVATAR_DIR, 320, true);
        if (is_string($stored)) {
            $errors[] = $stored;
        } else {
            delete_image_file(AVATAR_DIR, $me['avatar']);
            q_exec('UPDATE users SET avatar = ? WHERE id = ?', [$stored['stored'], $meId]);
            flash('success', 'Profilbild aktualisiert.');
            redirect(url('/home/app/mylbs/settings/'));
        }
    }

    if ($do === 'avatar_remove') {
        delete_image_file(AVATAR_DIR, $me['avatar']);
        q_exec('UPDATE users SET avatar = NULL WHERE id = ?', [$meId]);
        flash('success', 'Profilbild entfernt.');
        redirect(url('/home/app/mylbs/settings/'));
    }

    if ($do === 'profile') {
        $name = input('display_name');
        // With a class list from the admin, only those classes can be chosen; otherwise free text.
        $class = school_classes() ? picked_class(input('class_name'), (string) $me['class_name']) : strtoupper(input('class_name'));
        $bio = input('bio');
        $email = strtolower(input('email'));
        $color = input('avatar_color');
        $theme = input('theme');
        $navStyle = input('nav_style') === 'normal' ? 'normal' : 'glass';

        if (str_len($name) < 2 || str_len($name) > 64) {
            $errors[] = 'Der Name muss 2–64 Zeichen lang sein.';
        }
        if ($class !== null && ($courseErr = course_class_change_error($me, $class))) {
            $errors[] = $courseErr;   // Lehrgänge: switching into another one only through an admin
        }
        if ($class === null) {
            $errors[] = 'Bitte wähle deine Klasse aus der Liste.';
        } elseif (str_len($class) > 32) {
            $errors[] = 'Die Klasse darf höchstens 32 Zeichen haben.';
        }
        if (str_len($bio) > 300) {
            $errors[] = 'Der Profiltext darf höchstens 300 Zeichen haben.';
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die E-Mail-Adresse ist ungültig.';
        } elseif ($email !== '' && q_val('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $meId])) {
            $errors[] = 'Diese E-Mail-Adresse wird schon verwendet.';
        }
        if (!in_array($color, AVATAR_COLORS, true)) {
            $color = $me['avatar_color'];
        }
        if (!in_array($theme, ['system', 'light', 'dark'], true)) {
            $theme = 'system';
        }
        if (!$errors) {
            q_exec(
                'UPDATE users SET display_name = ?, class_name = ?, bio = ?, email = ?, avatar_color = ?, theme = ?, nav_style = ? WHERE id = ?',
                [$name, $class, $bio, $email === '' ? null : $email, $color, $theme, $navStyle, $meId]
            );
            if ($name !== $me['display_name'] || $bio !== (string) $me['bio']) {
                wordfilter_check('user', $meId, $name . ' ' . $bio);
            }
            flash('success', 'Gespeichert.');
            redirect(url('/home/app/mylbs/settings/'));
        }
    }

    if ($do === 'push_prefs') {
        $on = array_intersect(array_keys(PUSH_TYPES), (array) ($_POST['push'] ?? []));
        $off = array_values(array_diff(array_keys(PUSH_TYPES), $on));
        q_exec('UPDATE users SET push_off = ? WHERE id = ?', [implode(',', $off), $meId]);
        flash('success', 'Benachrichtigungen gespeichert.');
        redirect(url('/home/app/mylbs/settings/') . '#push');
    }

    if ($do === 'password') {
        $current = (string) ($_POST['current'] ?? '');
        $new = (string) ($_POST['new'] ?? '');
        if (!password_verify($current, $me['password_hash'])) {
            $errors[] = 'Dein aktuelles Passwort ist falsch.';
        } elseif (strlen($new) < 8) {
            $errors[] = 'Das neue Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif ($new !== (string) ($_POST['new2'] ?? '')) {
            $errors[] = 'Die neuen Passwörter stimmen nicht überein.';
        } else {
            q_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $meId]);
            session_regenerate_id(true);
            flash('success', 'Passwort geändert.');
            redirect(url('/home/app/mylbs/settings/'));
        }
    }

    if ($do === 'ms_unlink' && !empty($me['ms_id'])) {
        q_exec('UPDATE users SET ms_id = NULL WHERE id = ?', [$meId]);
        flash('success', 'Die Verbindung zu Microsoft ist getrennt. Melde dich ab jetzt mit Benutzername und Passwort an.');
        redirect(url('/home/app/mylbs/settings/') . '#microsoft');
    }
    /* ---------- two-factor login ---------- */
    $tfa = url('/home/app/mylbs/settings/') . '#zwei-faktor';
    if ($do === '2fa_start' && !totp_enabled($me)) {
        $_SESSION['2fa_setup'] = totp_new_secret();
        redirect($tfa);
    }
    if ($do === '2fa_cancel') {
        unset($_SESSION['2fa_setup']);
        redirect($tfa);
    }
    if ($do === '2fa_confirm' && !totp_enabled($me) && !empty($_SESSION['2fa_setup'])) {
        $step = totp_check($_SESSION['2fa_setup'], input('code'));
        if ($step === null) {
            flash('error', 'Der Code stimmt nicht. Nimm den aktuellen 6-stelligen Code aus der App (er wechselt alle 30 Sekunden).');
            redirect($tfa);
        }
        [$codes, $hashes] = totp_recovery_new();
        q_exec('UPDATE users SET totp_secret = ?, totp_recovery = ?, totp_last = ? WHERE id = ?', [totp_seal($_SESSION['2fa_setup']), $hashes, $step, $meId]);
        unset($_SESSION['2fa_setup']);
        $_SESSION['2fa_codes'] = $codes;
        flash('success', 'Zwei-Faktor-Anmeldung ist eingeschaltet. Bitte heb jetzt deine Wiederherstellungscodes auf.');
        redirect($tfa);
    }
    $codeOk = function () use ($me): bool {
        $secret = totp_open($me['totp_secret'] ?? null);
        $step = $secret !== null ? totp_check($secret, input('code'), $me['totp_last'] !== null ? (int) $me['totp_last'] : null) : null;
        if ($step !== null) {
            q_exec('UPDATE users SET totp_last = ? WHERE id = ?', [$step, $me['id']]);
        }
        return $step !== null;
    };
    if ($do === '2fa_codes' && totp_enabled($me)) {
        if (rate_limited('2fa-settings', 10, 900) || !$codeOk()) {
            flash('error', 'Der Code aus der App stimmt nicht.');
            redirect($tfa);
        }
        [$codes, $hashes] = totp_recovery_new();
        q_exec('UPDATE users SET totp_recovery = ? WHERE id = ?', [$hashes, $meId]);
        $_SESSION['2fa_codes'] = $codes;
        flash('success', 'Neue Wiederherstellungscodes erzeugt – die alten gelten nicht mehr.');
        redirect($tfa);
    }
    if ($do === '2fa_off' && totp_enabled($me)) {
        if (rate_limited('2fa-settings', 10, 900) || !password_verify((string) ($_POST['password'] ?? ''), $me['password_hash']) || !$codeOk()) {
            flash('error', 'Passwort oder Code stimmt nicht – die Zwei-Faktor-Anmeldung bleibt eingeschaltet.');
            redirect($tfa);
        }
        q_exec('UPDATE users SET totp_secret = NULL, totp_recovery = NULL, totp_last = NULL WHERE id = ?', [$meId]);
        flash('success', 'Zwei-Faktor-Anmeldung ausgeschaltet.' . (is_admin($me) ? ' Für den Admin-Bereich wirst du sie wieder brauchen.' : ''));
        redirect($tfa);
    }

    if ($do === 'export') {
        if (rate_limited('export', 5, 3600)) {
            flash('error', 'Du hast deine Daten gerade schon mehrmals heruntergeladen. Bitte versuch es in einer Stunde wieder.');
            redirect(url('/home/app/mylbs/settings/') . '#export');
        }
        try {
            $zipFile = user_data_export($me);
        } catch (Throwable $e) {
            error_log('[CONNEX export] ' . $e->getMessage());
            flash('error', 'Der Download konnte nicht erstellt werden. Bitte versuch es später noch einmal.');
            redirect(url('/home/app/mylbs/settings/') . '#export');
        }
        while (ob_get_level()) {
            ob_end_clean();
        }
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="connex-daten-' . $me['username'] . '-' . date('Y-m-d') . '.zip"');
        header('Content-Length: ' . filesize($zipFile));
        header('Cache-Control: no-store');
        readfile($zipFile);
        @unlink($zipFile);
        exit;
    }

    if ($do === 'delete') {
        if (!password_verify((string) ($_POST['confirm_password'] ?? ''), $me['password_hash'])) {
            $errors[] = 'Zum Löschen musst du dein Passwort korrekt eingeben.';
        } elseif (is_admin($me) && (int) q_val("SELECT COUNT(*) FROM users WHERE role = 'admin'") <= 1) {
            $errors[] = 'Du bist die einzige Admin-Person. Ernenne zuerst jemand anderen zum Admin.';
        } else {
            delete_user_files($meId);
            q_exec('DELETE FROM users WHERE id = ?', [$meId]); // cascades to posts, messages, …
            logout_user();
            session_start();
            flash('success', 'Dein Konto und alle deine Daten wurden gelöscht.');
            redirect(url('/'));
        }
    }
    $me = current_user();
}

$tfaSetup = !totp_enabled($me) ? ($_SESSION['2fa_setup'] ?? null) : null;
$tfaCodes = $_SESSION['2fa_codes'] ?? null;   // shown exactly once
unset($_SESSION['2fa_codes']);

// no background refresh while the QR code or the recovery codes are on screen
layout_start('Einstellungen', ['active' => 'me', 'back' => url('/home/app/mylbs/'), 'narrow' => true, 'live' => !$tfaSetup && !$tfaCodes]);
?>
<div class="page-head"><div><h1>Einstellungen</h1></div></div>

<?php if ($errors): ?><div class="alert alert-error"><?= e($errors[0]) ?></div><?php endif; ?>

<div class="panel">
    <h2>Profilbild</h2>
    <div class="avatar-editor">
        <?= avatar($me, 'xl') ?>
        <div class="avatar-editor-actions">
            <form method="post" enctype="multipart/form-data" class="inline-form" id="avatar-form">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="avatar">
                <label class="btn">
                    <?= icon('upload') ?> <?= empty($me['avatar']) ? 'Bild auswählen' : 'Bild ändern' ?>
                    <input type="file" name="avatar" accept="image/jpeg,image/png,image/webp,image/gif" data-autosubmit data-resize="1200" class="visually-hidden">
                </label>
                <noscript><button class="btn btn-secondary">Hochladen</button></noscript>
            </form>
            <?php if (!empty($me['avatar'])): ?>
                <form method="post" class="inline-form" data-confirm="Profilbild entfernen?">
                    <?= csrf_field() ?><input type="hidden" name="do" value="avatar_remove">
                    <button class="btn btn-secondary">Entfernen</button>
                </form>
            <?php endif; ?>
            <p class="muted small">JPG, PNG oder WebP. Wird quadratisch zugeschnitten; Standort- und Kameradaten werden entfernt.</p>
        </div>
    </div>
</div>

<div class="panel">
    <h2>Profil</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="profile">
        <div class="field">
            <span class="label">Farbe (wenn kein Profilbild gesetzt ist)</span>
            <div class="color-picker">
                <?php foreach (AVATAR_COLORS as $c): ?>
                    <label><input type="radio" name="avatar_color" value="<?= e($c) ?>" <?= $me['avatar_color'] === $c ? 'checked' : '' ?>><span style="background:<?= e($c) ?>"></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="form-row">
            <div class="field"><label for="display_name">Name</label><input type="text" id="display_name" name="display_name" value="<?= e($me['display_name']) ?>" maxlength="64" required></div>
            <div class="field"><label for="class_name">Klasse</label><?php if (school_classes()): ?><?= class_select('class_name', $me['class_name'] !== '' ? $me['class_name'] : CLASS_NONE, 'class_name') ?><?php else: ?><input type="text" id="class_name" name="class_name" value="<?= e($me['class_name']) ?>" maxlength="32"><?php endif; ?><?php if (courses_enabled() && !is_teacher($me) && user_course($me) !== COURSE_NONE): ?><p class="hint">Du bist im <?= e(course_name(user_course($me))) ?> – wechseln kannst du nur in eine Klasse dieses Lehrgangs.</p><?php endif; ?></div>
        </div>
        <div class="field"><label for="bio">Über mich</label><textarea id="bio" name="bio" maxlength="300" rows="3" data-counter="#bio-count"><?= e((string) $me['bio']) ?></textarea><p class="hint" id="bio-count"></p></div>
        <div class="field"><label for="email">E-Mail <span class="muted">(für „Passwort vergessen“)</span></label><input type="email" id="email" name="email" value="<?= e((string) $me['email']) ?>" autocomplete="email"></div>
        <div class="field">
            <span class="label">Design</span>
            <div class="segmented">
                <?php foreach (['system' => 'Automatisch', 'light' => 'Hell', 'dark' => 'Dunkel'] as $k => $label): ?>
                    <label><input type="radio" name="theme" value="<?= $k ?>" <?= $me['theme'] === $k ? 'checked' : '' ?>><span><?= $label ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field">
            <span class="label">Navigation am Handy</span>
            <div class="segmented">
                <?php foreach (['glass' => 'Liquid Glass', 'normal' => 'Normal'] as $k => $label): ?>
                    <label><input type="radio" name="nav_style" value="<?= $k ?>" <?= ($me['nav_style'] ?? 'glass') === $k ? 'checked' : '' ?>><span><?= $label ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <p class="muted small">Benutzername: @<?= e($me['username']) ?> (kann nicht geändert werden)</p>
        <button class="btn">Speichern</button>
    </form>
</div>

<div class="panel">
    <h2>Passwort ändern</h2>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="password">
        <div class="field"><label for="current">Aktuelles Passwort</label><input type="password" id="current" name="current" autocomplete="current-password" required></div>
        <div class="form-row">
            <div class="field"><label for="new">Neues Passwort</label><input type="password" id="new" name="new" minlength="8" autocomplete="new-password" required></div>
            <div class="field"><label for="new2">Wiederholen</label><input type="password" id="new2" name="new2" minlength="8" autocomplete="new-password" required></div>
        </div>
        <button class="btn btn-secondary">Passwort ändern</button>
    </form>
</div>

<div class="panel" id="push">
    <h2>Benachrichtigungen</h2>
    <div class="push-box" data-push data-live-skip data-key="<?= e(push_public_key()) ?>">
        <p class="push-status" data-push-status>Prüfe dieses Gerät …</p>
        <div class="push-actions">
            <button type="button" class="btn" data-push-on hidden><?= icon('bell') ?> Auf diesem Gerät einschalten</button>
            <button type="button" class="btn btn-ghost btn-sm" data-push-off hidden>Auf diesem Gerät ausschalten</button>
        </div>
    </div>
    <?php $devices = (int) q_val('SELECT COUNT(*) FROM push_subs WHERE user_id = ?', [$meId]); ?>
    <p class="muted small" style="margin:10px 0 14px"><?= $devices ? 'Eingeschaltet auf ' . $devices . ' Gerät' . ($devices > 1 ? 'en' : '') . '.' : 'Noch auf keinem Gerät eingeschaltet.' ?> Auf dem iPhone geht das, sobald CONNEX installiert ist (Teilen → „Zum Home-Bildschirm“).</p>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="push_prefs">
        <?php $off = explode(',', (string) ($me['push_off'] ?? '')); ?>
        <fieldset class="push-types">
            <legend class="small muted">Benachrichtige mich bei …</legend>
            <?php foreach (PUSH_TYPES as $type => $label): if ($type === 'admin' && !is_admin($me)) { continue; } ?>
                <label class="check"><input type="checkbox" name="push[]" value="<?= e($type) ?>" <?= in_array($type, $off, true) ? '' : 'checked' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <button class="btn btn-secondary btn-sm">Speichern</button>
    </form>
</div>


<?php $mySanctions = q_all("SELECT * FROM sanctions WHERE user_id = ? AND kind = 'warn' ORDER BY id DESC LIMIT 20", [$meId]); ?>
<?php if ($mySanctions): ?>
<div class="panel sanction-history" id="verwarnungen">
    <h2>Verwarnungen</h2>
    <p class="muted small">Hinweise der Administration an dich. Sie werden nach einem Jahr gelöscht.</p>
    <?php foreach ($mySanctions as $s): ?>
        <div class="sanction-item">
            <strong><?= e(SANCTION_REASONS[$s['reason']] ?? SANCTION_REASONS['other']) ?></strong><span class="muted small"> · <?= e(date('d.m.Y', (int) $s['created_at'])) ?></span>
            <?php if ($s['ref_label'] !== ''): ?><div class="small"><?= e($s['ref_label']) ?></div><?php endif; ?>
            <?php if ($s['ref_excerpt'] !== ''): ?><blockquote class="report-quote"><?= e($s['ref_excerpt']) ?></blockquote><?php endif; ?>
            <?php if ($s['message'] !== ''): ?><p class="small"><?= e($s['message']) ?></p><?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (ms_enabled()): ?>
<div class="panel" id="microsoft">
    <h2>Microsoft-Konto <?= !empty($me['ms_id']) ? '<span class="badge badge-ok">Verbunden</span>' : '' ?></h2>
    <?php if (!empty($me['ms_id'])): ?>
        <p class="muted small">Du kannst dich mit deinem Microsoft-Schulkonto anmelden – oder wie bisher mit Benutzername und Passwort.</p>
        <form method="post" data-confirm="Verbindung zu Microsoft trennen? Danach meldest du dich nur noch mit Benutzername und Passwort an.">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="ms_unlink">
            <button class="btn btn-ghost btn-sm">Verbindung trennen</button>
        </form>
    <?php else: ?>
        <p class="muted small">Verbinde dein Konto mit deinem Schulkonto @<?= e(implode(', @', ms_allowed_domains())) ?> – dann meldest du dich mit einem Tipp über Microsoft an.</p>
        <a class="btn btn-sm ms-btn" href="<?= e(url('/account/microsoft/', ['go' => 'link', 't' => csrf_token()])) ?>"><?= ms_logo() ?> Mit Microsoft verbinden</a>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="panel" id="zwei-faktor">
    <h2>Zwei-Faktor-Anmeldung <?= totp_enabled($me) ? '<span class="badge badge-ok">Eingeschaltet</span>' : '' ?></h2>
    <?php if ($tfaCodes): ?>
        <div class="alert alert-success tfa-codes">
            <strong>Deine Wiederherstellungscodes</strong> – schreib sie auf oder mach ein Foto und heb sie gut auf.
            Ist dein Handy weg, meldest du dich mit einem davon an. Jeder Code funktioniert einmal. Sie werden nur jetzt angezeigt.
            <ul><?php foreach ($tfaCodes as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (totp_enabled($me)): ?>
        <p class="muted small">Beim Anmelden fragt CONNEX nach dem Passwort und einem Code aus deiner Authenticator-App. Noch <?= totp_recovery_left($me) ?> Wiederherstellungscodes übrig.</p>
        <details class="tfa-more">
            <summary>Neue Wiederherstellungscodes oder ausschalten</summary>
            <form method="post" class="form" style="margin-top:12px">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="2fa_codes">
                <div class="field"><label for="tfa-code1">Code aus der App</label><input type="text" id="tfa-code1" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" required class="code-input"></div>
                <button class="btn btn-secondary btn-sm">Neue Wiederherstellungscodes erzeugen</button>
            </form>
            <form method="post" class="form" style="margin-top:16px" data-confirm="Zwei-Faktor-Anmeldung wirklich ausschalten?">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="2fa_off">
                <div class="form-row">
                    <div class="field"><label for="tfa-pw">Passwort</label><input type="password" id="tfa-pw" name="password" autocomplete="current-password" required></div>
                    <div class="field"><label for="tfa-code2">Code aus der App</label><input type="text" id="tfa-code2" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" required class="code-input"></div>
                </div>
                <button class="btn btn-ghost btn-sm" style="color:var(--danger)">Ausschalten</button>
            </form>
        </details>
    <?php elseif ($tfaSetup): ?>
        <ol class="tfa-steps">
            <li><strong>Authenticator-App öffnen</strong> – z. B. Google Authenticator, Microsoft Authenticator oder Aegis (kostenlos im App Store / Play Store).</li>
            <li><strong>QR-Code scannen</strong> – in der App auf „+“ bzw. „Konto hinzufügen“.
                <div class="tfa-qr"><?= qr_svg(totp_uri($me, $tfaSetup)) ?></div>
                <p class="small">Auf diesem Handy? <a class="text-link" href="<?= e(totp_uri($me, $tfaSetup)) ?>">In der App öffnen</a> · oder den Schlüssel von Hand eingeben:<br><code class="tfa-secret"><?= e(trim(chunk_split($tfaSetup, 4, ' '))) ?></code></p>
            </li>
            <li><strong>Code eingeben</strong>, den die App jetzt für CONNEX anzeigt:
                <form method="post" class="form tfa-confirm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="2fa_confirm">
                    <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" placeholder="123 456" required autofocus class="code-input" aria-label="Code aus der App">
                    <button class="btn">Einschalten</button>
                </form>
            </li>
        </ol>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="2fa_cancel"><button class="btn btn-ghost btn-sm">Abbrechen</button></form>
    <?php else: ?>
        <p class="muted small" style="margin-bottom:12px">Schützt dein Konto zusätzlich: Beim Anmelden brauchst du außer dem Passwort einen Code aus einer App auf deinem Handy. Wer nur dein Passwort kennt, kommt nicht hinein.<?= is_admin($me) ? ' <strong>Für Admins ist sie Pflicht</strong> – ohne sie öffnet sich der Admin-Bereich nicht.' : '' ?></p>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="2fa_start"><button class="btn btn-sm"><?= icon('shield') ?> Einrichten</button></form>
    <?php endif; ?>
</div>

<div class="panel" id="export">
    <h2>Meine Daten</h2>
    <p class="muted small" style="margin-bottom:12px">Lade alles herunter, was CONNEX über dich gespeichert hat: Konto, Beiträge, Kommentare, Nachrichten, Termine, Stundenplan, Lernmaterial und deine hochgeladenen Fotos und Dateien – als ZIP-Datei.</p>
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="export">
        <button class="btn btn-secondary btn-sm"><?= icon('download') ?> Meine Daten herunterladen</button>
    </form>
</div>

<div class="panel">
    <h2 style="color:var(--danger)">Konto löschen</h2>
    <p class="muted small" style="margin-bottom:12px">Löscht dein Konto mit allen Beiträgen, Kommentaren, Nachrichten, Materialien und deinem Stundenplan. Das kann nicht rückgängig gemacht werden.</p>
    <form method="post" class="form" data-confirm="Konto und alle Daten endgültig löschen?">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="delete">
        <div class="field"><label for="confirm_password">Passwort zur Bestätigung</label><input type="password" id="confirm_password" name="confirm_password" autocomplete="current-password" required></div>
        <button class="btn btn-danger">Konto endgültig löschen</button>
    </form>
</div>
<p class="muted small" style="text-align:center;margin:8px 0 16px">CONNEX Version <?= e(APP_VERSION) ?></p>
<?php layout_end();
