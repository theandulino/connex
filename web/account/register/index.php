<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

if (current_user()) {
    redirect(url('/home/'));
}

$open = setting('registration_open', '1') === '1';
$needsCode = setting('registration_code') !== '';
$isFirst = (int) q_val('SELECT COUNT(*) FROM users') === 0;

// A new school's first account becomes its admin — only with the start link from the approval.
$needsInvite = $isFirst && multi_school() && school('dir') !== '';
if ($needsInvite && preg_match('/^[0-9a-f]{48}$/', (string) ($_GET['invite'] ?? ''))) {
    $_SESSION['school_invite'] = (string) $_GET['invite'];
}
$inviteOk = false;
if ($needsInvite && !empty($_SESSION['school_invite'])) {
    $row = school_by_slug(school_slug());
    $inviteOk = $row && !empty($row['invite_hash']) && (int) $row['invite_until'] >= time()
        && hash_equals((string) $row['invite_hash'], hash('sha256', (string) $_SESSION['school_invite']));
}
if ($needsInvite && !$inviteOk) {
    $isFirst = false;   // nobody becomes admin without the link
    $open = false;
}
$errors = [];
$v = ['username' => '', 'display_name' => '', 'email' => '', 'class_name' => ''];

if (is_post() && ($open || $isFirst) && rate_limited('register', 60, 3600)) {
    $errors[] = 'Von hier wurden gerade sehr viele Konten erstellt. Bitte versuch es später noch einmal.';
} elseif (is_post() && ($open || $isFirst)) {
    foreach ($v as $k => $_) {
        $v[$k] = input($k);
    }
    $v['username'] = strtolower($v['username']);
    $v['email'] = strtolower($v['email']);
    $password = (string) ($_POST['password'] ?? '');
    $password2 = (string) ($_POST['password2'] ?? '');

    if (!valid_username($v['username'])) {
        $errors[] = 'Der Benutzername muss 3–24 Zeichen lang sein (nur a–z, 0–9, Punkt, Bindestrich, Unterstrich).';
    } elseif (find_user($v['username']) || q_val('SELECT id FROM users WHERE username = ?', [$v['username']])) {
        $errors[] = 'Dieser Benutzername ist schon vergeben.';
    }
    if (str_len($v['display_name']) < 2 || str_len($v['display_name']) > 64) {
        $errors[] = 'Bitte gib deinen Namen an (2–64 Zeichen).';
    }
    if ($v['email'] !== '') {
        if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Die E-Mail-Adresse ist ungültig.';
        } elseif (q_val('SELECT id FROM users WHERE email = ?', [$v['email']])) {
            $errors[] = 'Diese E-Mail-Adresse wird schon verwendet.';
        }
    }
    if (str_len($v['class_name']) > 32) {
        $errors[] = 'Die Klasse darf höchstens 32 Zeichen haben.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    } elseif ($password !== $password2) {
        $errors[] = 'Die Passwörter stimmen nicht überein.';
    }
    if ($needsCode && !$isFirst && !hash_equals(setting('registration_code'), input('code'))) {
        $errors[] = 'Der Schul-Code ist falsch. Du bekommst ihn von deiner Lehrkraft.';
    }
    if (empty($_POST['terms'])) {
        $errors[] = 'Bitte akzeptiere die Nutzungsbedingungen und die Datenschutzerklärung.';
    }

    if (!$errors) {
        q_exec(
            'INSERT INTO users (username, email, password_hash, display_name, class_name, role, avatar_color, created_at, last_seen)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $v['username'],
                $v['email'] === '' ? null : $v['email'],
                password_hash($password, PASSWORD_DEFAULT),
                $v['display_name'],
                strtoupper($v['class_name']),
                $isFirst ? 'admin' : 'user',
                AVATAR_COLORS[random_int(0, count(AVATAR_COLORS) - 1)],
                time(),
                time(),
            ]
        );
        $user = q_one('SELECT * FROM users WHERE id = ?', [db_last_id()]);
        if ($needsInvite) {
            platform_db()->run('UPDATE schools SET invite_hash = NULL, invite_until = NULL WHERE slug = ?', [school_slug()]);
            unset($_SESSION['school_invite']);
        }
        login_user($user);
        flash('success', $isFirst
            ? 'Konto erstellt! Als erste Person bist du Admin von CONNEX' . ($needsInvite ? ' für die ' . school('name') : '') . '.'
            : 'Willkommen bei CONNEX, ' . $user['display_name'] . '!');
        redirect(url('/home/'));
    }
}

layout_start('Registrieren', ['narrow' => true, 'back' => url('/account/login/')]);
?>
<div class="auth">
    <div class="panel">
        <div class="auth-head">
            <img class="app-icon" src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="CONNEX" width="64" height="64">
            <h1>Konto erstellen</h1>
            <p>Werde Teil der <?= e(school('short', school('name'))) ?>-Community</p>
        </div>

        <?php if ($needsInvite && !$inviteOk): ?>
            <div class="alert">CONNEX für die <?= e(school('name')) ?> wird gerade eingerichtet. Das erste Konto legt die Kontaktperson der Schule mit ihrem Start-Link an – danach kannst du dich hier registrieren.</div>
        <?php elseif (!$open && !$isFirst): ?>
            <div class="alert">Die Registrierung ist im Moment geschlossen. Bitte wende dich an die Administration.</div>
        <?php else: ?>
            <?php if ($isFirst): ?>
                <div class="alert alert-success">Erstes Konto: Du wirst automatisch Admin.</div>
            <?php endif; ?>
            <?php if ($errors): ?>
                <div class="alert alert-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>

            <form method="post" class="form" novalidate>
                <?= csrf_field() ?>
                <div class="field">
                    <label for="display_name">Dein Name</label>
                    <input type="text" id="display_name" name="display_name" value="<?= e($v['display_name']) ?>" maxlength="64" autocomplete="name" required>
                </div>
                <div class="field">
                    <label for="username">Benutzername</label>
                    <input type="text" id="username" name="username" value="<?= e($v['username']) ?>" maxlength="24" pattern="[a-z0-9._\-]{3,24}" autocomplete="username" autocapitalize="none" required>
                    <p class="hint">Klein geschrieben, z. B. max.muster</p>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label for="class_name">Klasse</label>
                        <input type="text" id="class_name" name="class_name" value="<?= e($v['class_name']) ?>" maxlength="32" placeholder="z. B. 1A">
                    </div>
                    <div class="field">
                        <label for="email">E-Mail <span class="muted">(optional)</span></label>
                        <input type="email" id="email" name="email" value="<?= e($v['email']) ?>" autocomplete="email">
                    </div>
                </div>
                <div class="field">
                    <label for="password">Passwort</label>
                    <input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required>
                    <p class="hint">Mindestens 8 Zeichen</p>
                </div>
                <div class="field">
                    <label for="password2">Passwort wiederholen</label>
                    <input type="password" id="password2" name="password2" minlength="8" autocomplete="new-password" required>
                </div>
                <?php if ($needsCode && !$isFirst): ?>
                    <div class="field">
                        <label for="code">Schul-Code</label>
                        <input type="text" id="code" name="code" autocomplete="off" required>
                        <p class="hint">Den Code bekommst du von deiner Lehrkraft.</p>
                    </div>
                <?php endif; ?>
                <label class="check">
                    <input type="checkbox" name="terms" value="1" required>
                    <span>Ich akzeptiere die <a class="text-link" href="<?= e(url('/legal/terms-of-service/')) ?>" target="_blank">Nutzungsbedingungen</a> und habe die <a class="text-link" href="<?= e(url('/legal/datenschutz/')) ?>" target="_blank">Datenschutzerklärung</a> gelesen.</span>
                </label>
                <button class="btn btn-block" type="submit">Registrieren</button>
            </form>
        <?php endif; ?>

        <p class="auth-foot">Schon registriert? <a href="<?= e(url('/account/login/')) ?>">Anmelden</a></p>
    </div>
</div>
<?php layout_end();
