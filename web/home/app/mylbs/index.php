<?php
/** MyLBS — the personal area ("Profil" tab on mobile). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$friendCount = count(friend_ids($meId));
$requests = pending_requests_count($meId);

layout_start(school('me_label', 'Profil'), ['active' => 'me', 'narrow' => true]);
?>
<a class="panel" href="<?= e(profile_url($me)) ?>" style="display:flex;align-items:center;gap:14px">
    <?= avatar($me, 'lg') ?>
    <div style="flex:1;min-width:0">
        <h1 style="font-size:20px"><?= e($me['display_name']) ?></h1>
        <p class="muted">@<?= e($me['username']) ?><?= $me['class_name'] !== '' ? ' · ' . e($me['class_name']) : '' ?></p>
        <span class="text-link small">Profil ansehen</span>
    </div>
    <?= icon('chevron', 'chev') ?>
</a>

<div class="list">
    <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('users') ?></span>
        <div class="grow"><div class="title">Freunde</div><div class="sub"><?= $friendCount ?> Freunde<?= $requests ? " · $requests neue Anfrage" . ($requests > 1 ? 'n' : '') : '' ?></div></div>
        <?php if ($requests): ?><span class="unread"><?= $requests ?></span><?php endif; ?><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/home/app/mylbs/settings/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('settings') ?></span>
        <div class="grow"><div class="title">Einstellungen</div><div class="sub">Profil, Passwort, Benachrichtigungen</div></div><?= icon('chevron', 'chev') ?></a>
    <?php if (is_admin($me)): ?>
        <a class="list-item" href="<?= e(url('/home/app/admin/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('shield') ?></span>
            <div class="grow"><div class="title">Administration</div></div><?= icon('chevron', 'chev') ?></a>
    <?php endif; ?>
</div>

<div class="list">
    <a class="list-item web-only" href="<?= e(url('/install/')) ?>"><?= icon('phone') ?><div class="grow"><div class="title">App installieren</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/help/')) ?>"><?= icon('info') ?><div class="grow"><div class="title">Hilfe &amp; Feedback</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/')) ?>"><?= icon('scale') ?><div class="grow"><div class="title">Rechtliches</div></div><?= icon('chevron', 'chev') ?></a>
</div>

<form method="post" action="<?= e(url('/account/logout/')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-danger btn-block"><?= icon('logout') ?> Abmelden</button>
</form>
<?php layout_end();
