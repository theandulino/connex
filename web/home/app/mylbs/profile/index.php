<?php
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$user = input('u') !== '' ? find_user(input('u')) : $me;

if (!$user || !users_meet($me, $user)) {   // other Lehrgang: not visible
    http_response_code(404);
    layout_start('Profil', ['active' => 'me', 'back' => url('/home/')]);
    echo empty_state('user', 'Profil nicht gefunden', 'Diese Person gibt es nicht (mehr).', '<a class="btn" href="' . e(url('/home/')) . '">Zum Feed</a>');
    layout_end();
    exit;
}

$uid = (int) $user['id'];
$isMe = $uid === (int) $me['id'];
$state = friend_state($uid);
$friendCount = count(friend_ids($uid));
$postCount = (int) q_val('SELECT COUNT(*) FROM posts WHERE user_id = ?', [$uid]);
$materialCount = (int) q_val('SELECT COUNT(*) FROM materials WHERE user_id = ?', [$uid]);
$posts = fetch_posts('p.user_id = ?', [$uid], 20);
$back = '/home/app/mylbs/profile/?u=' . rawurlencode($user['username']);

layout_start($isMe ? 'Mein Profil' : $user['display_name'], [
    'active' => $isMe ? 'me' : 'friends',
    'back' => url($isMe ? '/home/app/mylbs/' : '/home/'),
    'narrow' => true,
    'action' => $isMe ? '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/settings/')) . '" aria-label="Profil bearbeiten">' . icon('edit') . '</a>' : '',
]);
?>
<div class="panel profile-card">
    <?= avatar($user, 'xl') ?>
    <h1><?= e($user['display_name']) ?></h1>
    <p class="handle">@<?= e($user['username']) ?><?= $user['class_name'] !== '' ? ' · Klasse ' . e($user['class_name']) : '' ?></p>
    <?php if ($user['role'] !== 'user'): ?><p style="margin-top:6px"><?= role_badge($user) ?></p><?php endif; ?>
    <?php if (!empty($user['bio'])): ?><p class="bio"><?= rich_text($user['bio']) ?></p><?php endif; ?>

    <div class="profile-stats">
        <div><strong><?= $postCount ?></strong><span>Beiträge</span></div>
        <div><strong><?= $friendCount ?></strong><span>Freunde</span></div>
        <div><strong><?= $materialCount ?></strong><span>Materialien</span></div>
    </div>

    <div class="profile-actions">
        <?php if ($isMe): ?>
            <a class="btn" href="<?= e(url('/home/app/mylbs/settings/')) ?>"><?= icon('edit') ?> Profil bearbeiten</a>
        <?php elseif ($state === 'friends'): ?>
            <a class="btn" href="<?= e(url('/home/app/mylbs/friends/chat/', ['u' => $user['username']])) ?>"><?= icon('chat') ?> Nachricht</a>
            <a class="btn btn-secondary" href="<?= e(url('/home/app/mylbs/friends/remove/', ['u' => $user['username']])) ?>"><?= icon('check') ?> Befreundet</a>
        <?php elseif ($state === 'outgoing'): ?>
            <form method="post" action="<?= e(url('/home/app/mylbs/friends/remove/')) ?>"><?= csrf_field() ?><input type="hidden" name="user" value="<?= $uid ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                <button class="btn btn-secondary">Anfrage zurückziehen</button></form>
        <?php else: ?>
            <form method="post" action="<?= e(url('/home/app/mylbs/friends/add/')) ?>"><?= csrf_field() ?><input type="hidden" name="user" value="<?= $uid ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                <button class="btn"><?= icon($state === 'incoming' ? 'check' : 'user-plus') ?> <?= $state === 'incoming' ? 'Anfrage annehmen' : 'Freund hinzufügen' ?></button></form>
        <?php endif; ?>
    </div>
    <p class="muted small" style="margin-top:14px"><?= is_online($user) ? '🟢 online' : 'zuletzt aktiv ' . e(time_ago((int) $user['last_seen'])) ?> · dabei seit <?= e(date('m/Y', (int) $user['created_at'])) ?></p>
    <?php if (!$isMe): ?><p class="small" style="margin-top:6px"><?= report_link_html('user', $uid, profile_url($user)) ?> <span class="muted">(z. B. unangebrachter Name oder Profilbild)</span></p><?php endif; ?>
</div>

<h2 class="section-title">Beiträge</h2>
<?php if (!$posts): ?>
    <?= empty_state('comment', $isMe ? 'Du hast noch nichts gepostet' : 'Noch keine Beiträge', '', $isMe ? '<a class="btn" href="' . e(url('/home/')) . '#composer">Ersten Beitrag schreiben</a>' : '') ?>
<?php endif; ?>
<?php foreach ($posts as $p) {
    echo render_post($p, false, $back);
} ?>
<?php layout_end();
