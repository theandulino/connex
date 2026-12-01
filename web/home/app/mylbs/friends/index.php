<?php
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];

// Accept a request
if (is_post() && input('do') === 'accept') {
    $requester = (int) q_val("SELECT requester_id FROM friendships WHERE id = ? AND addressee_id = ? AND status = 'pending'", [input_int('id'), $meId]);
    if ($requester && !users_meet_ids($meId, $requester)) {
        redirect(url('/home/app/mylbs/friends/'));   // other Lehrgang
    }
    $changed = q_exec(
        "UPDATE friendships SET status = 'accepted' WHERE id = ? AND addressee_id = ? AND status = 'pending'",
        [input_int('id'), $meId]
    );
    live_scope([$meId, $requester]);
    if ($changed) {
        flash('success', 'Ihr seid jetzt befreundet! 🎉');
        push_queue([$requester], 'friends', [
            'title' => $me['display_name'] . ' hat deine Anfrage angenommen',
            'body' => 'Ihr seid jetzt befreundet – schreib gleich eine Nachricht! 🎉',
            'url' => url('/home/app/mylbs/friends/chat/', ['u' => $me['username']]),
            'tag' => 'friend-' . $meId,
        ]);
    }
    redirect(input('back', '/home/app/mylbs/friends/'));
}

[$cw, $cp] = course_people_filter('u');   // Lehrgänge: only people of the own Lehrgang (+ teachers)
$friends = q_all(
    "SELECT u.*, f.id AS fid FROM friendships f
     JOIN users u ON u.id = CASE WHEN f.requester_id = ? THEN f.addressee_id ELSE f.requester_id END
     WHERE f.status = 'accepted' AND (f.requester_id = ? OR f.addressee_id = ?) AND u.banned = 0 AND $cw
     ORDER BY u.last_seen DESC",
    array_merge([$meId, $meId, $meId], $cp)
);
$incoming = q_all(
    "SELECT u.*, f.id AS fid, f.created_at AS req_at FROM friendships f JOIN users u ON u.id = f.requester_id
     WHERE f.addressee_id = ? AND f.status = 'pending' AND u.banned = 0 AND $cw ORDER BY f.id DESC",
    array_merge([$meId], $cp)
);
$outgoing = q_all(
    "SELECT u.*, f.id AS fid FROM friendships f JOIN users u ON u.id = f.addressee_id
     WHERE f.requester_id = ? AND f.status = 'pending' AND u.banned = 0 AND $cw ORDER BY f.id DESC",
    array_merge([$meId], $cp)
);

layout_start('Freunde', [
    'active' => 'friends',
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '" aria-label="Freunde hinzufügen">' . icon('user-plus') . '</a>',
    'narrow' => true,
]);
?>
<div class="page-head">
    <div><h1>Freunde</h1><p><?= count($friends) ?> Freund<?= count($friends) === 1 ? '' : 'e' ?></p></div>
    <a class="btn hide-mobile" href="<?= e(url('/home/app/mylbs/friends/add/')) ?>"><?= icon('user-plus') ?> Hinzufügen</a>
</div>

<a class="search-bar show-mobile" href="<?= e(url('/home/app/mylbs/friends/add/')) ?>" style="display:block">
    <input type="search" placeholder="Mitschüler:innen suchen…" readonly tabindex="-1" style="pointer-events:none">
</a>

<?php if ($incoming): ?>
    <div class="list">
        <div class="list-head">Anfragen (<?= count($incoming) ?>)</div>
        <?php foreach ($incoming as $u): ?>
            <div class="list-item">
                <a href="<?= e(profile_url($u)) ?>"><?= avatar($u) ?></a>
                <a class="grow" href="<?= e(profile_url($u)) ?>">
                    <div class="title"><?= e($u['display_name']) ?> <?= role_badge($u) ?></div>
                    <div class="sub">@<?= e($u['username']) ?> · <?= e(time_ago((int) $u['req_at'])) ?></div>
                </a>
                <div class="actions">
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="accept"><input type="hidden" name="id" value="<?= (int) $u['fid'] ?>">
                        <button class="btn btn-sm" aria-label="Annehmen"><?= icon('check') ?><span class="hide-mobile">Annehmen</span></button></form>
                    <form method="post" action="<?= e(url('/home/app/mylbs/friends/remove/')) ?>"><?= csrf_field() ?><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                        <button class="btn btn-sm btn-secondary" aria-label="Ablehnen"><?= icon('x') ?></button></form>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($friends): ?>
    <div class="list">
        <div class="list-head">Deine Freunde</div>
        <?php foreach ($friends as $u): ?>
            <div class="list-item">
                <a href="<?= e(profile_url($u)) ?>"><?= avatar($u) ?></a>
                <a class="grow" href="<?= e(profile_url($u)) ?>">
                    <div class="title"><?= e($u['display_name']) ?> <?= role_badge($u) ?></div>
                    <div class="sub"><?= is_online($u) ? 'online' : 'zuletzt ' . e(time_ago((int) $u['last_seen'])) ?><?= $u['class_name'] !== '' ? ' · ' . e($u['class_name']) : '' ?></div>
                </a>
                <a class="icon-btn" href="<?= e(url('/home/app/mylbs/friends/chat/', ['u' => $u['username']])) ?>" aria-label="Chat mit <?= e($u['display_name']) ?>" style="color:var(--brand)"><?= icon('chat') ?></a>
            </div>
        <?php endforeach; ?>
    </div>
<?php elseif (!$incoming): ?>
    <?= empty_state('users', 'Noch keine Freunde', 'Finde deine Mitschüler:innen und schick ihnen eine Anfrage.', '<a class="btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '">Leute finden</a>') ?>
<?php endif; ?>

<?php if ($outgoing): ?>
    <div class="list">
        <div class="list-head">Gesendet</div>
        <?php foreach ($outgoing as $u): ?>
            <div class="list-item">
                <a href="<?= e(profile_url($u)) ?>"><?= avatar($u) ?></a>
                <a class="grow" href="<?= e(profile_url($u)) ?>"><div class="title"><?= e($u['display_name']) ?></div><div class="sub">Wartet auf Bestätigung</div></a>
                <form method="post" action="<?= e(url('/home/app/mylbs/friends/remove/')) ?>"><?= csrf_field() ?><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                    <button class="btn btn-sm btn-secondary">Zurückziehen</button></form>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_end();
