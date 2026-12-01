<?php
require dirname(__DIR__, 5) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];

if (is_post()) {
    $target = q_one('SELECT * FROM users WHERE id = ? AND banned = 0', [input_int('user')]);
    $back = input('back', '/home/app/mylbs/friends/add/');
    if (!$target || (int) $target['id'] === $meId || !users_meet($me, $target)) {
        redirect($back);
    }
    $state = friend_state((int) $target['id']);
    live_scope([$meId, (int) $target['id']]);
    if ($state === 'incoming') {
        q_exec("UPDATE friendships SET status = 'accepted' WHERE requester_id = ? AND addressee_id = ?", [$target['id'], $meId]);
        flash('success', 'Du und ' . $target['display_name'] . ' seid jetzt befreundet! 🎉');
        push_queue([(int) $target['id']], 'friends', [
            'title' => $me['display_name'] . ' hat deine Anfrage angenommen',
            'body' => 'Ihr seid jetzt befreundet – schreib gleich eine Nachricht! 🎉',
            'url' => url('/home/app/mylbs/friends/chat/', ['u' => $me['username']]),
            'tag' => 'friend-' . $meId,
        ]);
    } elseif ($state === 'none') {
        $sentToday = (int) q_val('SELECT COUNT(*) FROM friendships WHERE requester_id = ? AND created_at > ?', [$meId, time() - 86400]);
        if ($sentToday >= 50) {
            flash('error', 'Du hast heute schon sehr viele Anfragen gesendet.');
        } else {
            q_exec('INSERT INTO friendships (requester_id, addressee_id, status, created_at) VALUES (?, ?, ?, ?)', [$meId, $target['id'], 'pending', time()]);
            flash('success', 'Anfrage an ' . $target['display_name'] . ' gesendet.');
            push_queue([(int) $target['id']], 'friends', [
                'title' => 'Neue Freundschaftsanfrage',
                'body' => $me['display_name'] . ($me['class_name'] !== '' ? ' (' . $me['class_name'] . ')' : '') . ' möchte mit dir befreundet sein.',
                'url' => url('/home/app/mylbs/friends/'),
                'tag' => 'friend-' . $meId,
                'badge' => unread_count((int) $target['id']) + pending_requests_count((int) $target['id']),
            ]);
        }
    }
    redirect($back);
}

$q = input('q');
$like = like_pattern($q);
[$cw, $cp] = course_people_filter('u');   // Lehrgänge: only people of the own Lehrgang (+ teachers)

if ($q !== '') {
    $results = q_all(
        "SELECT * FROM users u WHERE u.banned = 0 AND u.id != ? AND $cw
         AND (u.username LIKE ? ESCAPE '!' OR u.display_name LIKE ? ESCAPE '!' OR u.class_name LIKE ? ESCAPE '!')
         ORDER BY u.display_name LIMIT 50",
        array_merge([$meId], $cp, [$like, $like, $like])
    );
    $heading = count($results) . ' Ergebnis' . (count($results) === 1 ? '' : 'se');
} else {
    // Suggestions: same class first, then newest members, excluding existing friends/requests.
    $results = q_all(
        "SELECT * FROM users u WHERE u.banned = 0 AND u.id != ? AND $cw
         AND NOT EXISTS (SELECT 1 FROM friendships f WHERE (f.requester_id = ? AND f.addressee_id = u.id) OR (f.addressee_id = ? AND f.requester_id = u.id))
         ORDER BY CASE WHEN u.class_name = ? AND u.class_name != '' THEN 0 ELSE 1 END, u.last_seen DESC LIMIT 30",
        array_merge([$meId], $cp, [$meId, $meId, $me['class_name']])
    );
    $heading = 'Vorschläge';
}

$states = [];
foreach ($results as $r) {
    $states[(int) $r['id']] = friend_state((int) $r['id']);
}
$back = '/home/app/mylbs/friends/add/' . ($q !== '' ? '?q=' . rawurlencode($q) : '');

layout_start('Leute finden', ['active' => 'friends', 'back' => url('/home/app/mylbs/friends/'), 'narrow' => true]);
?>
<div class="page-head"><div><h1>Leute finden</h1><p>Suche nach Name, Benutzername oder Klasse.</p></div></div>

<form class="search-bar" method="get" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="z. B. Lisa, max.muster oder 2B" autofocus autocomplete="off" enterkeyhint="search">
    <button class="btn" aria-label="Suchen"><?= icon('search') ?></button>
</form>

<?php if ($results): ?>
    <div class="list">
        <div class="list-head"><?= e($heading) ?></div>
        <?php foreach ($results as $u): $st = $states[(int) $u['id']]; ?>
            <div class="list-item">
                <a href="<?= e(profile_url($u)) ?>"><?= avatar($u) ?></a>
                <a class="grow" href="<?= e(profile_url($u)) ?>">
                    <div class="title"><?= e($u['display_name']) ?> <?= role_badge($u) ?></div>
                    <div class="sub">@<?= e($u['username']) ?><?= $u['class_name'] !== '' ? ' · ' . e($u['class_name']) : '' ?></div>
                </a>
                <?php if ($st === 'friends'): ?>
                    <span class="badge">Befreundet</span>
                <?php elseif ($st === 'outgoing'): ?>
                    <span class="badge">Angefragt</span>
                <?php else: ?>
                    <form method="post"><?= csrf_field() ?><input type="hidden" name="user" value="<?= (int) $u['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                        <button class="btn btn-sm"><?= icon($st === 'incoming' ? 'check' : 'user-plus') ?><span class="hide-mobile"><?= $st === 'incoming' ? 'Annehmen' : 'Hinzufügen' ?></span></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <?= empty_state('search', $q !== '' ? 'Niemand gefunden' : 'Keine Vorschläge', $q !== '' ? 'Versuche einen anderen Namen.' : 'Sobald mehr Leute dabei sind, siehst du sie hier.') ?>
<?php endif; ?>
<?php layout_end();
