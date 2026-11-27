<?php
/** MyLBS — the personal area ("Profil" tab on mobile). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$friendCount = count(friend_ids($meId));
$requests = pending_requests_count($meId);
$unread = unread_count($meId);
$lessonCount = (int) q_val('SELECT COUNT(*) FROM lessons WHERE user_id = ?', [$meId]);
$myMaterials = (int) q_val('SELECT COUNT(*) FROM materials WHERE user_id = ?', [$meId]);

layout_start('MyLBS', [
    'active' => 'me',
    'narrow' => true,
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/settings/')) . '" aria-label="Einstellungen">' . icon('settings') . '</a>',
]);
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
    <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/chat/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('chat') ?></span>
        <div class="grow"><div class="title">Chats</div><div class="sub"><?= $unread ? "$unread ungelesen" : 'Alles gelesen' ?></div></div>
        <?php if ($unread): ?><span class="unread"><?= $unread ?></span><?php endif; ?><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/home/app/mylbs/mylessons/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('calendar') ?></span>
        <div class="grow"><div class="title">Meine Stunden</div><div class="sub"><?= $lessonCount ?> Einträge im Stundenplan</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/home/app/books/')) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('library') ?></span>
        <div class="grow"><div class="title">Schulbücher</div><div class="sub">digi4school-Bücherregal</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/home/app/assets/', ['mine' => 1])) ?>"><span class="tile-icon" style="margin:0;width:36px;height:36px"><?= icon('book') ?></span>
        <div class="grow"><div class="title">Meine Materialien</div><div class="sub"><?= $myMaterials ?> hochgeladen</div></div><?= icon('chevron', 'chev') ?></a>
</div>

<div class="list">
    <a class="list-item" href="<?= e(url('/home/app/mylbs/settings/')) ?>"><?= icon('settings') ?><div class="grow"><div class="title">Einstellungen</div></div><?= icon('chevron', 'chev') ?></a>
    <?php if (is_admin($me)): ?>
        <a class="list-item" href="<?= e(url('/home/app/admin/')) ?>"><?= icon('shield') ?><div class="grow"><div class="title">Administration</div></div><?= icon('chevron', 'chev') ?></a>
    <?php endif; ?>
    <a class="list-item web-only" href="<?= e(url('/install/')) ?>"><?= icon('phone') ?><div class="grow"><div class="title">App installieren</div><div class="sub">CONNEX aufs Handy holen</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/help/')) ?>"><?= icon('info') ?><div class="grow"><div class="title">Hilfe &amp; Anleitungen</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/account/feedback/')) ?>"><?= icon('feedback') ?><div class="grow"><div class="title">Feedback</div></div><?= icon('chevron', 'chev') ?></a>
    <a class="list-item" href="<?= e(url('/legal/')) ?>"><?= icon('scale') ?><div class="grow"><div class="title">Rechtliches</div></div><?= icon('chevron', 'chev') ?></a>
</div>

<form method="post" action="<?= e(url('/account/logout/')) ?>">
    <?= csrf_field() ?>
    <button class="btn btn-danger btn-block"><?= icon('logout') ?> Abmelden</button>
</form>
<?php layout_end();
