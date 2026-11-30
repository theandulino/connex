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

layout_start('Einstellungen', ['active' => 'me', 'back' => url('/home/app/mylbs/'), 'narrow' => true]);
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
            <div class="field"><label for="class_name">Klasse</label><?php if (school_classes()): ?><?= class_select('class_name', $me['class_name'] !== '' ? $me['class_name'] : CLASS_NONE, 'class_name') ?><?php else: ?><input type="text" id="class_name" name="class_name" value="<?= e($me['class_name']) ?>" maxlength="32"><?php endif; ?></div>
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
            <?php foreach (PUSH_TYPES as $type => $label): ?>
                <label class="check"><input type="checkbox" name="push[]" value="<?= e($type) ?>" <?= in_array($type, $off, true) ? '' : 'checked' ?>> <?= e($label) ?></label>
            <?php endforeach; ?>
        </fieldset>
        <button class="btn btn-secondary btn-sm">Speichern</button>
    </form>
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
