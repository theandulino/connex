<?php
/** Second login step: the code from the authenticator app (or a recovery code). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

if (current_user()) {
    redirect(url('/home/'));
}
$pending = $_SESSION['2fa_pending'] ?? null;
$user = is_array($pending) && ($pending['t'] ?? 0) > time() - 600 ? q_one('SELECT * FROM users WHERE id = ? AND banned = 0', [(int) $pending['id']]) : null;
if (!$user || !totp_enabled($user)) {
    unset($_SESSION['2fa_pending']);
    flash('error', 'Bitte melde dich noch einmal an.');
    redirect(url('/account/login/'));
}

$recovery = input('recovery') === '1';
$error = '';
if (is_post()) {
    $key = rate_key('login-2fa', (string) $user['id']);
    if (rate_count($key, 900) >= 8) {
        unset($_SESSION['2fa_pending']);
        flash('error', 'Zu viele falsche Codes. Bitte warte 15 Minuten und melde dich dann neu an.');
        redirect(url('/account/login/'));
    }
    $code = input('code');
    $ok = false;
    if ($recovery) {
        $ok = totp_use_recovery($user, $code);
    } else {
        $secret = totp_open($user['totp_secret']);
        $step = $secret !== null ? totp_check($secret, $code, $user['totp_last'] !== null ? (int) $user['totp_last'] : null) : null;
        if ($step !== null) {
            q_exec('UPDATE users SET totp_last = ? WHERE id = ?', [$step, $user['id']]);
            $ok = true;
        }
    }
    if ($ok) {
        rate_clear($key);
        $next = (string) ($pending['next'] ?? '/home/');
        unset($_SESSION['2fa_pending']);
        login_user($user);
        $left = $recovery ? totp_recovery_left(q_one('SELECT totp_recovery FROM users WHERE id = ?', [$user['id']])) : -1;
        flash($left >= 0 && $left <= 2 ? 'error' : 'success', $left >= 0
            ? 'Angemeldet mit einem Wiederherstellungscode – noch ' . $left . ' übrig.' . ($left <= 2 ? ' Erzeuge in den Einstellungen neue Codes.' : '')
            : 'Willkommen zurück, ' . $user['display_name'] . '!');
        redirect(is_local_path($next) ? $next : '/home/');
    }
    rate_hit($key);
    usleep(300000);
    $error = $recovery ? 'Dieser Wiederherstellungscode stimmt nicht oder wurde schon benutzt.' : 'Der Code stimmt nicht. Nimm den aktuellen aus deiner Authenticator-App.';
}

layout_start('Anmelden – Code', ['narrow' => true, 'back' => url('/account/login/')]);
?>
<div class="auth">
    <div class="panel">
        <div class="auth-head">
            <img class="app-icon" src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="CONNEX" width="64" height="64">
            <h1>Bestätigungscode</h1>
            <p><?= $recovery ? 'Gib einen deiner Wiederherstellungscodes ein.' : 'Öffne deine Authenticator-App und gib den 6-stelligen Code für CONNEX ein.' ?></p>
        </div>
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <?php if ($recovery): ?><input type="hidden" name="recovery" value="1"><?php endif; ?>
            <div class="field">
                <label for="code"><?= $recovery ? 'Wiederherstellungscode' : 'Code' ?> für @<?= e($user['username']) ?></label>
                <?php if ($recovery): ?>
                    <input type="text" id="code" name="code" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="abcd-efgh" required autofocus>
                <?php else: ?>
                    <input type="text" id="code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123 456" required autofocus class="code-input">
                <?php endif; ?>
            </div>
            <button class="btn btn-block" type="submit">Bestätigen</button>
        </form>
        <p class="auth-foot">
            <?php if ($recovery): ?>
                <a href="<?= e(url('/account/login/code/')) ?>">Code aus der App verwenden</a>
            <?php else: ?>
                Kein Zugriff auf die App? <a href="<?= e(url('/account/login/code/', ['recovery' => 1])) ?>">Wiederherstellungscode verwenden</a>
            <?php endif; ?>
        </p>
    </div>
</div>
<?php layout_end();
