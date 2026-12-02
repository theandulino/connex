<?php
/**
 * Sign in with Microsoft (see includes/microsoft.php).
 *   ?go=login[&next=…]   → off to Microsoft
 *   ?go=link&t=<csrf>    → connect the signed-in account with Microsoft
 *   ?code=…&state=…      → Microsoft sends the browser back here (redirect URI)
 * Without a linked CONNEX account the person then chooses: create a new account (with a password, so
 * username + password works too) or connect an existing one.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$self = url('/account/microsoft/');

if (!ms_enabled()) {
    flash('error', 'Die Anmeldung mit Microsoft ist auf diesem Server nicht eingerichtet.');
    redirect(url('/account/login/'));
}

/** Leaves CONNEX for Microsoft (redirect() only allows our own paths). */
function ms_go(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

/* ---------- start ---------- */
$go = (string) ($_GET['go'] ?? '');
if ($go === 'login' && !is_post()) {
    if (current_user()) {
        redirect(url('/home/'));
    }
    try {
        ms_go(ms_begin('login', input('next', '/home/')));
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect(url('/account/login/'));
    }
}
if ($go === 'link' && !is_post()) {
    $me = require_login();
    if (!hash_equals(csrf_token(), (string) ($_GET['t'] ?? ''))) {
        redirect(url('/home/app/mylbs/settings/') . '#microsoft');
    }
    ms_go(ms_begin('link', '/home/app/mylbs/settings/#microsoft'));
}

/* ---------- back from Microsoft ---------- */
if (isset($_GET['error']) && !is_post()) {
    $desc = (string) ($_GET['error_description'] ?? '');
    error_log('[CONNEX microsoft] ' . str_cut((string) $_GET['error'] . ' ' . $desc, 400));
    unset($_SESSION['ms_flow']);
    $msg = match (true) {
        $_GET['error'] === 'access_denied' && !str_contains($desc, 'AADSTS') => 'Anmeldung mit Microsoft abgebrochen.',
        str_contains($desc, 'AADSTS65001') || str_contains($desc, 'AADSTS90094') || str_contains($desc, 'consent')
            => 'Microsoft verlangt, dass die IT der Schule CONNEX einmal freigibt (Administratorzustimmung). Bitte wende dich an die Administration.',
        default => 'Microsoft hat die Anmeldung abgelehnt. Bitte versuch es noch einmal.',
    };
    flash('error', $msg);
    redirect(current_user() ? url('/home/app/mylbs/settings/') . '#microsoft' : url('/account/login/'));
}

if (isset($_GET['code'], $_GET['state']) && !is_post()) {
    try {
        $ms = ms_finish((string) $_GET['code'], (string) $_GET['state']);
    } catch (Throwable $e) {
        flash('error', $e->getMessage());
        redirect(current_user() ? url('/home/app/mylbs/settings/') . '#microsoft' : url('/account/login/'));
    }
    $owner = ms_find_user($ms['id']);

    if ($ms['mode'] === 'link') {
        $me = require_login();
        if ($owner && (int) $owner['id'] !== (int) $me['id']) {
            flash('error', 'Dieses Microsoft-Konto ist schon mit einem anderen CONNEX-Konto verbunden.');
        } else {
            q_exec('UPDATE users SET ms_id = ? WHERE id = ?', [$ms['id'], $me['id']]);
            if (($me['email'] ?? '') === '' || $me['email'] === null) {
                if (!q_val('SELECT 1 FROM users WHERE email = ? AND id != ?', [$ms['email'], $me['id']])) {
                    q_exec('UPDATE users SET email = ? WHERE id = ?', [$ms['email'], $me['id']]);
                }
            }
            flash('success', 'Dein Konto ist jetzt mit Microsoft (' . $ms['email'] . ') verbunden.');
        }
        redirect(url('/home/app/mylbs/settings/') . '#microsoft');
    }

    if ($owner) {
        ms_login($owner, $ms['next']);
    }
    // No CONNEX account for this Microsoft account yet → choose below.
    if (current_user()) {
        logout_user();
        session_start();
    }
    $_SESSION['ms_pending'] = $ms + ['t' => time()];
    redirect($self);
}

/* ---------- new or existing account ---------- */
$pending = $_SESSION['ms_pending'] ?? null;
if (!is_array($pending) || ($pending['t'] ?? 0) < time() - MS_PENDING_TTL) {
    unset($_SESSION['ms_pending']);
    if (current_user()) {
        redirect(url('/home/'));
    }
    ms_go(url('/account/login/'));
}

$isFirst = (int) q_val('SELECT COUNT(*) FROM users') === 0;
$open = setting('registration_open', '1') === '1' || $isFirst;
$classes = school_classes();
$sameEmail = q_one('SELECT * FROM users WHERE email = ?', [$pending['email']]);   // e.g. registered earlier with the school address
$errors = [];
$v = ['display_name' => $pending['name'], 'username' => ms_username_suggestion($pending['email']), 'class_name' => '', 'login' => $sameEmail['username'] ?? ''];

if (is_post() && input('do') === 'cancel') {
    unset($_SESSION['ms_pending']);
    redirect(url('/account/login/'));
}

if (is_post() && input('do') === 'create' && $open && !$sameEmail) {
    $v['display_name'] = input('display_name');
    $v['username'] = strtolower(input('username'));
    $v['class_name'] = input('class_name');
    if (!valid_username($v['username'])) {
        $errors[] = 'Der Benutzername muss 3–24 Zeichen lang sein (nur a–z, 0–9, Punkt, Bindestrich, Unterstrich).';
    } elseif (q_val('SELECT id FROM users WHERE username = ?', [$v['username']])) {
        $errors[] = 'Dieser Benutzername ist schon vergeben.';
    }
    if (str_len($v['display_name']) < 2 || str_len($v['display_name']) > 64) {
        $errors[] = 'Bitte gib deinen Namen an (2–64 Zeichen).';
    }
    $class = $classes ? picked_class($v['class_name']) : strtoupper($v['class_name']);
    if ($class === null) {
        $errors[] = 'Bitte wähle deine Klasse aus der Liste.';
    } elseif (str_len($class) > 32) {
        $errors[] = 'Die Klasse darf höchstens 32 Zeichen haben.';
    }
    $password = (string) ($_POST['password'] ?? '');
    if (strlen($password) < 8) {
        $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
    } elseif ($password !== (string) ($_POST['password2'] ?? '')) {
        $errors[] = 'Die Passwörter stimmen nicht überein.';
    }
    if (empty($_POST['terms'])) {
        $errors[] = 'Bitte akzeptiere die Nutzungsbedingungen und die Datenschutzerklärung.';
    }
    if (ms_find_user($pending['id'])) {
        $errors[] = 'Für dieses Microsoft-Konto gibt es schon ein CONNEX-Konto. Bitte melde dich noch einmal an.';
    }
    if (!$errors) {
        q_exec(
            'INSERT INTO users (username, email, password_hash, display_name, class_name, role, avatar_color, created_at, last_seen, ms_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [
                $v['username'],
                $pending['email'],
                password_hash($password, PASSWORD_DEFAULT),   // sign in with Microsoft or with username + password
                $v['display_name'],
                $class,
                $isFirst ? 'admin' : 'user',
                AVATAR_COLORS[random_int(0, count(AVATAR_COLORS) - 1)],
                time(),
                time(),
                $pending['id'],
            ]
        );
        $user = q_one('SELECT * FROM users WHERE id = ?', [db_last_id()]);
        wordfilter_check('user', (int) $user['id'], $user['display_name'] . ' ' . $user['username']);
        unset($_SESSION['ms_pending']);
        login_user($user);
        flash('success', $isFirst ? 'Konto erstellt! Als erste Person bist du Admin von CONNEX.' : 'Willkommen bei CONNEX, ' . $user['display_name'] . '!');
        redirect(url('/home/'));
    }
}

if (is_post() && input('do') === 'link') {
    $login = $sameEmail ? (string) $sameEmail['username'] : strtolower(input('login'));
    $v['login'] = $login;
    $accountKey = rate_key('login-user', $login);
    $ipKey = rate_key('login-ip', client_ip());
    if (rate_count($accountKey, 900) >= 8 || rate_count($ipKey, 900) >= 200) {
        $errors[] = 'Zu viele Fehlversuche. Bitte warte 15 Minuten oder setze das Passwort zurück.';
    } else {
        $user = q_one('SELECT * FROM users WHERE username = ? OR email = ?', [$login, $login]);
        $hash = $user['password_hash'] ?? password_hash('not-a-real-account', PASSWORD_DEFAULT);
        $password = $_POST['password'] ?? '';
        if (!$user || !is_string($password) || !password_verify($password, $hash)) {
            usleep(300000);
            rate_hit($accountKey, $ipKey);
            $errors[] = 'Benutzername oder Passwort ist falsch.';
        } elseif (!empty($user['ms_id']) && $user['ms_id'] !== $pending['id']) {
            $errors[] = 'Dieses CONNEX-Konto ist schon mit einem anderen Microsoft-Konto verbunden.';
        } elseif (ms_find_user($pending['id'])) {
            $errors[] = 'Für dieses Microsoft-Konto gibt es schon ein CONNEX-Konto. Bitte melde dich noch einmal an.';
        } else {
            rate_clear($accountKey);
            q_exec('UPDATE users SET ms_id = ? WHERE id = ?', [$pending['id'], $user['id']]);
            if (($user['email'] ?? '') === '' && !q_val('SELECT 1 FROM users WHERE email = ? AND id != ?', [$pending['email'], $user['id']])) {
                q_exec('UPDATE users SET email = ? WHERE id = ?', [$pending['email'], $user['id']]);
            }
            ms_login(q_one('SELECT * FROM users WHERE id = ?', [$user['id']]), (string) $pending['next']);
        }
    }
}

layout_start('Mit Microsoft anmelden', ['narrow' => true, 'back' => url('/account/login/'), 'live' => false]);
?>
<div class="auth">
    <div class="panel">
        <div class="auth-head">
            <img class="app-icon" src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="CONNEX" width="64" height="64">
            <h1>Fast geschafft</h1>
            <p>Angemeldet bei Microsoft als <strong><?= e($pending['email']) ?></strong></p>
        </div>

        <?php if ($errors): ?>
            <div class="alert alert-error"><ul><?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?></ul></div>
        <?php endif; ?>

        <?php if ($sameEmail): ?>
            <p>Es gibt schon ein CONNEX-Konto mit dieser Adresse: <strong>@<?= e($sameEmail['username']) ?></strong>.
                Gib einmal dessen Passwort ein – danach kannst du dich mit Microsoft oder wie bisher mit Passwort anmelden.</p>
            <form method="post" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="link">
                <div class="field">
                    <label for="ms-pw">Passwort von @<?= e($sameEmail['username']) ?></label>
                    <input type="password" id="ms-pw" name="password" autocomplete="current-password" required autofocus>
                </div>
                <button class="btn btn-block">Konto verbinden</button>
            </form>
            <p class="auth-foot"><a href="<?= e(url('/account/forgot-password/')) ?>">Passwort vergessen?</a> Der Link kommt an <?= e($pending['email']) ?>.</p>
        <?php else: ?>
            <?php if ($open): ?>
                <h2 style="font-size:18px;margin:4px 0 10px">Neues Konto erstellen</h2>
                <?php if ($isFirst): ?><div class="alert alert-success">Erstes Konto: Du wirst automatisch Admin.</div><?php endif; ?>
                <form method="post" class="form" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="create">
                    <div class="field">
                        <label for="display_name">Dein Name</label>
                        <input type="text" id="display_name" name="display_name" value="<?= e($v['display_name']) ?>" maxlength="64" autocomplete="name" required>
                    </div>
                    <div class="form-row">
                        <div class="field">
                            <label for="username">Benutzername</label>
                            <input type="text" id="username" name="username" value="<?= e($v['username']) ?>" maxlength="24" pattern="[a-z0-9._\-]{3,24}" autocapitalize="none" required>
                        </div>
                        <div class="field">
                            <label for="class_name">Klasse</label>
                            <?php if ($classes): ?>
                                <?= class_select('class_name', $v['class_name'], 'class_name') ?>
                            <?php else: ?>
                                <input type="text" id="class_name" name="class_name" value="<?= e($v['class_name']) ?>" maxlength="32" placeholder="z. B. 1A">
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="field">
                            <label for="ms-new-pw">Passwort</label>
                            <input type="password" id="ms-new-pw" name="password" minlength="8" autocomplete="new-password" required>
                        </div>
                        <div class="field">
                            <label for="ms-new-pw2">Passwort wiederholen</label>
                            <input type="password" id="ms-new-pw2" name="password2" minlength="8" autocomplete="new-password" required>
                        </div>
                    </div>
                    <p class="hint">Damit kannst du dich auch ohne Microsoft mit Benutzername und Passwort anmelden. Mindestens 8 Zeichen.</p>
                    <label class="check">
                        <input type="checkbox" name="terms" value="1" required>
                        <span>Ich akzeptiere die <a class="text-link" href="<?= e(url('/legal/terms-of-service/')) ?>" target="_blank">Nutzungsbedingungen</a> und habe die <a class="text-link" href="<?= e(url('/legal/datenschutz/')) ?>" target="_blank">Datenschutzerklärung</a> gelesen.</span>
                    </label>
                    <button class="btn btn-block">Konto erstellen</button>
                </form>
            <?php else: ?>
                <div class="alert">Neue Konten können gerade nicht erstellt werden. Hast du schon ein Konto, verbinde es unten.</div>
            <?php endif; ?>

            <details style="margin-top:18px"<?= $errors && input('do') === 'link' ? ' open' : '' ?>>
                <summary><strong>Ich habe schon ein CONNEX-Konto</strong></summary>
                <p class="muted small" style="margin:8px 0">Einmal mit Benutzername und Passwort bestätigen – danach geht beides: Microsoft oder Passwort.</p>
                <form method="post" class="form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="link">
                    <div class="field">
                        <label for="ms-login">Benutzername oder E-Mail</label>
                        <input type="text" id="ms-login" name="login" value="<?= e($v['login']) ?>" autocomplete="username" autocapitalize="none" required>
                    </div>
                    <div class="field">
                        <label for="ms-pw2">Passwort</label>
                        <input type="password" id="ms-pw2" name="password" autocomplete="current-password" required>
                    </div>
                    <button class="btn btn-secondary btn-block">Konto verbinden</button>
                </form>
            </details>
        <?php endif; ?>

        <form method="post" class="auth-foot">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="cancel">
            <button class="btn btn-ghost btn-sm">Abbrechen</button>
        </form>
    </div>
</div>
<?php layout_end();
