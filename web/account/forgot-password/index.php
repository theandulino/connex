<?php
/**
 * Password reset.
 *  1. User enters username/e-mail → a one-time link (valid 1 h) is e-mailed if mail() is configured.
 *  2. Without e-mail, an admin can create the same link under Admin → Übersicht.
 *  3. ?token=… lets the user choose a new password.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

function reset_row(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return null;
    }
    return q_one(
        'SELECT r.*, u.username FROM password_resets r JOIN users u ON u.id = r.user_id
         WHERE r.token_hash = ? AND r.used = 0 AND r.expires_at > ?',
        [hash('sha256', $token), time()]
    );
}

$token = input('token');
$sent = false;
$errors = [];

if ($token !== '') {
    $reset = reset_row($token);

    if ($reset && is_post()) {
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            $errors[] = 'Das Passwort muss mindestens 8 Zeichen lang sein.';
        } elseif ($password !== (string) ($_POST['password2'] ?? '')) {
            $errors[] = 'Die Passwörter stimmen nicht überein.';
        } else {
            q_exec('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);
            q_exec('UPDATE password_resets SET used = 1 WHERE user_id = ?', [$reset['user_id']]);
            flash('success', 'Passwort geändert. Du kannst dich jetzt anmelden.');
            redirect(url('/account/login/'));
        }
    }

    layout_start('Neues Passwort', ['narrow' => true, 'back' => url('/account/login/')]);
    ?>
    <div class="auth"><div class="panel">
        <div class="auth-head"><div class="app-icon"><?= icon('key') ?></div><h1>Neues Passwort</h1></div>
        <?php if (!$reset): ?>
            <div class="alert alert-error">Dieser Link ist ungültig oder abgelaufen.</div>
            <a class="btn btn-block" href="<?= e(url('/account/forgot-password/')) ?>">Neuen Link anfordern</a>
        <?php else: ?>
            <p class="muted" style="margin-bottom:14px">Für <strong>@<?= e($reset['username']) ?></strong></p>
            <?php if ($errors): ?><div class="alert alert-error"><?= e($errors[0]) ?></div><?php endif; ?>
            <form method="post" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <div class="field"><label for="password">Neues Passwort</label><input type="password" id="password" name="password" minlength="8" autocomplete="new-password" required autofocus></div>
                <div class="field"><label for="password2">Wiederholen</label><input type="password" id="password2" name="password2" minlength="8" autocomplete="new-password" required></div>
                <button class="btn btn-block">Passwort speichern</button>
            </form>
        <?php endif; ?>
    </div></div>
    <?php
    layout_end();
    exit;
}

if (is_post() && rate_limited('reset', 20, 3600)) {
    $sent = true;   // same answer as always — but no more e-mails for a while
} elseif (is_post()) {
    $login = strtolower(input('login'));
    $user = q_one('SELECT * FROM users WHERE (username = ? OR email = ?) AND banned = 0', [$login, $login]);
    if ($user && !empty($user['email'])) {
        $link = create_reset_link((int) $user['id']);
        $from = config('MAIL_FROM', 'noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $text = "Hallo {$user['display_name']},\n\nüber diesen Link kannst du ein neues Passwort für CONNEX festlegen (gültig für 1 Stunde):\n\n$link\n\nFalls du das nicht warst, ignoriere diese E-Mail einfach.\n\nDein CONNEX-Team";
        @mail($user['email'], 'CONNEX: Passwort zurücksetzen', $text, "From: CONNEX <$from>\r\nContent-Type: text/plain; charset=UTF-8");
    }
    $sent = true; // same answer either way — don't reveal which accounts exist
}

layout_start('Passwort vergessen', ['narrow' => true, 'back' => url('/account/login/')]);
?>
<div class="auth"><div class="panel">
    <div class="auth-head"><div class="app-icon"><?= icon('key') ?></div><h1>Passwort vergessen?</h1><p>Kein Problem – wir helfen dir.</p></div>
    <?php if ($sent): ?>
        <div class="alert alert-success">Falls ein Konto mit hinterlegter E-Mail existiert, haben wir dir einen Link geschickt. Schau auch im Spam-Ordner nach.</div>
        <p class="muted small">Keine E-Mail hinterlegt? Dann kann dir eine Admin-Person oder deine Lehrkraft einen Link zum Zurücksetzen erstellen.</p>
    <?php else: ?>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <div class="field"><label for="login">Benutzername oder E-Mail</label><input type="text" id="login" name="login" autocapitalize="none" required autofocus></div>
            <button class="btn btn-block">Link anfordern</button>
        </form>
    <?php endif; ?>
    <p class="auth-foot"><a href="<?= e(url('/account/login/')) ?>">Zurück zur Anmeldung</a></p>
</div></div>
<?php layout_end();
