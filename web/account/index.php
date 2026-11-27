<?php
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = require_login();

layout_start('Mein Konto', ['narrow' => true, 'active' => 'me', 'back' => url('/home/app/mylbs/')]);
?>
<div class="panel profile-card">
    <?= avatar($user, 'xl') ?>
    <h1><?= e($user['display_name']) ?></h1>
    <p class="handle">@<?= e($user['username']) ?><?= $user['class_name'] !== '' ? ' · ' . e($user['class_name']) : '' ?></p>
    <p style="margin-top:8px"><?= role_badge($user) ?></p>
    <p class="muted small" style="margin-top:8px">Mitglied seit <?= e(date('d.m.Y', (int) $user['created_at'])) ?></p>
</div>

<div class="list">
    <a class="list-item" href="<?= e(profile_url($user)) ?>"><?= icon('user') ?><div class="grow"><div class="title">Mein Profil ansehen</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/home/app/mylbs/settings/')) ?>"><?= icon('settings') ?><div class="grow"><div class="title">Einstellungen</div><div class="sub">Profil, Passwort, Design</div></div><?= icon('chevron', 'chev') ?></a>
    <?php if (is_admin($user)): ?>
        <a class="list-item" href="<?= e(url('/home/app/admin/')) ?>"><?= icon('shield') ?><div class="grow"><div class="title">Administration</div></div><?= icon('chevron', 'chev') ?></a>
    <?php endif; ?>
    <a class="list-item" href="<?= e(url('/help/')) ?>"><?= icon('info') ?><div class="grow"><div class="title">Hilfe &amp; Anleitungen</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/account/feedback/')) ?>"><?= icon('feedback') ?><div class="grow"><div class="title">Feedback geben</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/')) ?>"><?= icon('scale') ?><div class="grow"><div class="title">Rechtliches</div><div class="sub">Impressum, Datenschutz, Nutzungsbedingungen</div></div><?= icon('chevron', 'chev') ?></a>
</div>

<form method="post" action="<?= e(url('/account/logout/')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-danger btn-block"><?= icon('logout') ?> Abmelden</button>
</form>
<p class="muted small" style="text-align:center;margin-top:16px">CONNEX v<?= e(APP_VERSION) ?></p>
<?php layout_end();
