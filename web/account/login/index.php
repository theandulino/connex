<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$next = input('next', '/home/');
if (!is_local_path($next)) {
    $next = '/home/';
}

if (current_user()) {
    redirect($next);
}

$error = '';
$login = '';
$banned = null;
// Signed out because of a ban (current_user() noticed it): say why.
if (!empty($_SESSION['ban_notice'])) {
    $banned = q_one('SELECT * FROM users WHERE id = ? AND banned = 1', [(int) $_SESSION['ban_notice']]);
    unset($_SESSION['ban_notice']);
}

if (is_post()) {
    $login = strtolower(input('login'));
    $password = $_POST['password'] ?? '';
    $fails = $_SESSION['login_fails'] ?? ['n' => 0, 't' => 0];
    // Stored in the database: throwing away the cookie doesn't reset these.
    $accountKey = rate_key('login-user', $login);
    $ipKey = rate_key('login-ip', client_ip());

    if (($fails['n'] >= 5 && $fails['t'] > time() - 300) || rate_count($accountKey, 900) >= 8 || rate_count($ipKey, 900) >= 200) {   // a whole school shares one IP
        $error = 'Zu viele Fehlversuche. Bitte warte 15 Minuten oder setze dein Passwort zurück.';
    } else {
        $user = q_one('SELECT * FROM users WHERE username = ? OR email = ?', [$login, $login]);
        $user = $user ? ban_expire($user) : null;
        // Unknown account: check against a dummy hash anyway, so the answer takes just as long.
        $hash = $user['password_hash'] ?? password_hash('not-a-real-account', PASSWORD_DEFAULT);
        $ok = is_string($password) && password_verify($password, $hash) && $user;
        if ($ok) {
            rate_clear($accountKey);
            if ((int) $user['banned'] === 1) {
                $banned = $user;   // shown with reason below
            } else {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    q_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
                if (totp_enabled($user)) {
                    // password is right — now the code from the app (account not logged in yet)
                    session_regenerate_id(true);
                    $_SESSION['2fa_pending'] = ['id' => (int) $user['id'], 't' => time(), 'next' => $next];
                    redirect(url('/account/login/code/'));
                }
                login_user($user);
                flash('success', 'Willkommen zurück, ' . $user['display_name'] . '!');
                redirect($next);
            }
        } else {
            usleep(300000);
            $_SESSION['login_fails'] = ['n' => $fails['n'] + 1, 't' => time()];
            rate_hit($accountKey, $ipKey);
            $error = 'Benutzername oder Passwort ist falsch.';
        }
    }
}

layout_start('Anmelden', ['narrow' => true, 'back' => url('/')]);
?>
<div class="auth">
    <div class="panel">
        <div class="auth-head">
            <img class="app-icon" src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="CONNEX" width="64" height="64">
            <h1>Anmelden</h1>
            <p>Willkommen zurück bei CONNEX</p>
        </div>

        <?php if ($banned): ?><?= ban_notice_html($banned) ?><?php endif; ?>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

        <?php if (ms_enabled()): ?>
            <a class="btn btn-block ms-btn" href="<?= e(url('/account/microsoft/', ['go' => 'login', 'next' => $next])) ?>"><?= ms_logo() ?> Mit Microsoft anmelden</a>
            <p class="hint" style="text-align:center;margin-top:8px">Mit deinem Schulkonto @<?= e(implode(', @', ms_allowed_domains())) ?></p>
        <?php endif; ?>

        <?php if (ms_enabled()): ?><p class="ms-or"><span>oder mit Benutzername und Passwort</span></p><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <div class="field">
                <label for="login">Benutzername oder E-Mail</label>
                <input type="text" id="login" name="login" value="<?= e($login) ?>" autocomplete="username" autocapitalize="none" required<?= ms_enabled() ? '' : ' autofocus' ?>>
            </div>
            <div class="field">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-block<?= ms_enabled() ? ' btn-secondary' : '' ?>" type="submit">Anmelden</button>
        </form>

        <p class="auth-foot"><a href="<?= e(url('/account/forgot-password/')) ?>">Passwort vergessen?</a></p>
        <p class="auth-foot">Noch kein Konto? <a href="<?= e(url('/account/register/')) ?>">Jetzt registrieren</a></p>
    </div>
</div>
<?php layout_end();
