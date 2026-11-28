<?php
require dirname(__DIR__, 5) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$withName = input('u');

/* ---------- Conversation ---------- */
if ($withName !== '') {
    $other = find_user($withName);
    if (!$other) {
        flash('error', 'Diese Person gibt es nicht.');
        redirect(url('/home/app/mylbs/friends/chat/'));
    }
    $otherId = (int) $other['id'];
    $friends = are_friends($meId, $otherId);

    // No-JS fallback for sending
    if (is_post() && $friends) {
        $body = input('body');
        if ($body !== '' && str_len($body) <= 2000) {
            q_exec('INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, ?)', [$meId, $otherId, $body, time()]);
        }
        redirect(url('/home/app/mylbs/friends/chat/', ['u' => $other['username']]));
    }

    $messages = array_reverse(q_all(
        'SELECT * FROM messages WHERE (sender_id = ? AND recipient_id = ?) OR (sender_id = ? AND recipient_id = ?) ORDER BY id DESC LIMIT 150',
        [$meId, $otherId, $otherId, $meId]
    ));
    q_exec('UPDATE messages SET read_at = ? WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL', [time(), $meId, $otherId]);
    $lastId = $messages ? (int) end($messages)['id'] : 0;
    $status = is_online($other) ? 'online' : 'zuletzt ' . time_ago((int) $other['last_seen']);

    layout_start($other['display_name'], [
        'active' => 'chat',
        'back' => url('/home/app/mylbs/friends/chat/'),
        'body_class' => 'chat-page',
        'action' => '<a class="appbar-btn" href="' . e(profile_url($other)) . '" aria-label="Profil">' . avatar($other, 'sm') . '</a>',
    ]);
    ?>
    <div class="chat">
        <div class="chat-head">
            <a href="<?= e(url('/home/app/mylbs/friends/chat/')) ?>" class="icon-btn" aria-label="Zurück"><?= icon('back') ?></a>
            <a href="<?= e(profile_url($other)) ?>"><?= avatar($other) ?></a>
            <div class="grow"><strong><?= e($other['display_name']) ?></strong><div class="sub"><?= e($status) ?></div></div>
        </div>

        <div class="chat-log" id="chat-log" data-live-skip data-with="<?= $otherId ?>"<?= $friends && live_ws_enabled() ? ' data-typing="' . e(live_typing_sig($meId, $otherId)) . '"' : '' ?> data-last="<?= $lastId ?>" data-last-day="<?= $messages ? e(date('Y-m-d', (int) end($messages)['created_at'])) : '' ?>">
            <?php if (!$messages): ?>
                <div class="day-sep">Sag hallo zu <?= e($other['display_name']) ?> 👋</div>
            <?php endif; ?>
            <?php $day = ''; foreach ($messages as $m):
                $d = date('Y-m-d', (int) $m['created_at']);
                if ($d !== $day): $day = $d; ?>
                    <div class="day-sep"><?= e(day_label((int) $m['created_at'])) ?></div>
                <?php endif; ?>
                <div class="bubble<?= (int) $m['sender_id'] === $meId ? ' mine' : '' ?>" data-mid="<?= (int) $m['id'] ?>"><?= rich_text($m['body']) ?><time><?= e(date('H:i', (int) $m['created_at'])) ?></time></div>
            <?php endforeach; ?>
        </div>

        <div class="typing" id="typing" data-live-skip aria-live="polite"></div>
        <?php if ($friends): ?>
            <form class="chat-form" id="chat-form" method="post">
                <?= csrf_field() ?>
                <textarea name="body" rows="1" maxlength="2000" placeholder="Nachricht" data-autogrow required enterkeyhint="send" aria-label="Nachricht"></textarea>
                <button class="btn" aria-label="Senden"><?= icon('send') ?></button>
            </form>
        <?php else: ?>
            <div class="chat-form" style="justify-content:center;flex-direction:column;align-items:center;gap:8px;padding:16px">
                <span class="muted small">Ihr müsst befreundet sein, um euch zu schreiben.</span>
                <a class="btn btn-sm" href="<?= e(profile_url($other)) ?>">Zum Profil</a>
            </div>
        <?php endif; ?>
    </div>
    <?php
    layout_end();
    exit;
}

/* ---------- Conversation list ---------- */
$last = q_all(
    'SELECT m.* FROM messages m WHERE m.id IN (
        SELECT MAX(id) FROM messages WHERE sender_id = ? OR recipient_id = ?
        GROUP BY CASE WHEN sender_id = ? THEN recipient_id ELSE sender_id END
     )',
    [$meId, $meId, $meId]
);
$lastBy = [];
foreach ($last as $m) {
    $other = (int) $m['sender_id'] === $meId ? (int) $m['recipient_id'] : (int) $m['sender_id'];
    $lastBy[$other] = $m;
}
$unreadBy = [];
foreach (q_all('SELECT sender_id, COUNT(*) AS n FROM messages WHERE recipient_id = ? AND read_at IS NULL GROUP BY sender_id', [$meId]) as $r) {
    $unreadBy[(int) $r['sender_id']] = (int) $r['n'];
}

$ids = array_unique(array_merge(friend_ids($meId), array_keys($lastBy)));
$people = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $people = q_all("SELECT * FROM users WHERE banned = 0 AND id IN ($in)", array_values($ids));
}
usort($people, function ($a, $b) use ($lastBy) {
    $ta = (int) ($lastBy[(int) $a['id']]['id'] ?? 0);
    $tb = (int) ($lastBy[(int) $b['id']]['id'] ?? 0);
    return $tb <=> $ta ?: strcasecmp($a['display_name'], $b['display_name']);
});

$requests = pending_requests_count($meId);
layout_start('Chats', [
    'active' => 'chat',
    'narrow' => true,
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '" aria-label="Leute finden">' . icon('user-plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Chats</h1><p>Private Nachrichten mit deinen Freund:innen</p></div></div>

<div class="list">
    <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/')) ?>">
        <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('users') ?></span>
        <div class="grow"><div class="title">Freunde</div><div class="sub"><?= $requests ? $requests . ' neue Anfrage' . ($requests > 1 ? 'n' : '') : 'Freunde ansehen und neue finden' ?></div></div>
        <?php if ($requests): ?><span class="unread"><?= $requests ?></span><?php endif; ?><?= icon('chevron', 'chev') ?>
    </a>
</div>

<?php if (!$people): ?>
    <?= empty_state('chat', 'Noch keine Chats', 'Füge Freund:innen hinzu, um ihnen zu schreiben.', '<a class="btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '">Leute finden</a>') ?>
<?php else: ?>
    <div class="list">
        <?php foreach ($people as $u):
            $m = $lastBy[(int) $u['id']] ?? null;
            $n = $unreadBy[(int) $u['id']] ?? 0; ?>
            <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/chat/', ['u' => $u['username']])) ?>">
                <?= avatar($u) ?>
                <div class="grow">
                    <div class="title"><?= e($u['display_name']) ?></div>
                    <div class="sub"<?= $n ? ' style="color:var(--text);font-weight:600"' : '' ?>>
                        <?php if ($m): ?><?= (int) $m['sender_id'] === $meId ? 'Du: ' : '' ?><?= e(str_cut(str_replace("\n", ' ', $m['body']), 60)) ?>
                        <?php else: ?>Schreib die erste Nachricht<?php endif; ?>
                    </div>
                </div>
                <div class="meta">
                    <?php if ($m): ?><div><?= e(date('Y-m-d') === date('Y-m-d', (int) $m['created_at']) ? date('H:i', (int) $m['created_at']) : day_label((int) $m['created_at'])) ?></div><?php endif; ?>
                    <?php if ($n): ?><span class="unread"><?= $n ?></span><?php endif; ?>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_end();
