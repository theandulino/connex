<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$next = input('next', '/home/');
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '/home/';
}

if (current_user()) {
    redirect($next);
}

$error = '';
$login = '';

if (is_post()) {
    $login = strtolower(input('login'));
    $password = $_POST['password'] ?? '';
    $fails = $_SESSION['login_fails'] ?? ['n' => 0, 't' => 0];

    if ($fails['n'] >= 5 && $fails['t'] > time() - 300) {
        $error = 'Zu viele Fehlversuche. Bitte warte 5 Minuten.';
    } else {
        $user = q_one('SELECT * FROM users WHERE username = ? OR email = ?', [$login, $login]);
        if ($user && is_string($password) && password_verify($password, $user['password_hash'])) {
            if ((int) $user['banned'] === 1) {
                $error = 'Dieses Konto wurde gesperrt. Wende dich an die Administration.';
            } else {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    q_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
                }
                login_user($user);
                flash('success', 'Willkommen zurück, ' . $user['display_name'] . '!');
                redirect($next);
            }
        } else {
            usleep(300000);
            $_SESSION['login_fails'] = ['n' => $fails['n'] + 1, 't' => time()];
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

        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>

        <form method="post" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="next" value="<?= e($next) ?>">
            <div class="field">
                <label for="login">Benutzername oder E-Mail</label>
                <input type="text" id="login" name="login" value="<?= e($login) ?>" autocomplete="username" autocapitalize="none" required autofocus>
            </div>
            <div class="field">
                <label for="password">Passwort</label>
                <input type="password" id="password" name="password" autocomplete="current-password" required>
            </div>
            <button class="btn btn-block" type="submit">Anmelden</button>
        </form>

        <p class="auth-foot"><a href="<?= e(url('/account/forgot-password/')) ?>">Passwort vergessen?</a></p>
        <p class="auth-foot">Noch kein Konto? <a href="<?= e(url('/account/register/')) ?>">Jetzt registrieren</a></p>
    </div>
</div>
<?php layout_end();
