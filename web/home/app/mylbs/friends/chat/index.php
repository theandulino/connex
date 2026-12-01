<?php
/**
 * Chats — direct messages with friends and group chats (class group + own groups).
 *   ?u=username        conversation with a friend
 *   ?g=ID              group conversation      ?g=ID&info=1  members, rename, leave
 *   ?new=1             create a group
 */
require dirname(__DIR__, 5) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
chat_sync_class($me);
$withName = input('u');
$groupId = input_int('g');
$chatUrl = url('/home/app/mylbs/friends/chat/');

/* ---------- create a group ---------- */
if (input('new') === '1') {
    $friends = q_all('SELECT * FROM users WHERE banned = 0 AND id IN (' . (friend_ids($meId) ? implode(',', array_map('intval', friend_ids($meId))) : '0') . ') ORDER BY display_name');
    $error = '';
    if (is_post()) {
        $name = input('name');
        $pick = array_values(array_intersect(array_map('intval', (array) ($_POST['members'] ?? [])), array_map(fn($f) => (int) $f['id'], $friends)));
        if (str_len($name) < 2 || str_len($name) > 64) {
            $error = 'Der Gruppenname muss 2–64 Zeichen lang sein.';
        } elseif (!$pick) {
            $error = 'Wähle mindestens eine Person aus.';
        } elseif (count($pick) + 1 > CHAT_GROUP_MAX) {
            $error = 'Eine Gruppe kann höchstens ' . CHAT_GROUP_MAX . ' Mitglieder haben.';
        } elseif ((int) q_val('SELECT COUNT(*) FROM chat_groups WHERE created_by = ? AND created_at > ?', [$meId, time() - 86400]) >= 10) {
            $error = 'Du hast heute schon viele Gruppen erstellt.';
        } else {
            $gid = db_tx(function () use ($name, $pick, $meId, $me) {
                q_exec("INSERT INTO chat_groups (name, class_name, created_by, created_at) VALUES (?, '', ?, ?)", [$name, $meId, time()]);
                $gid = db_last_id();
                q_exec('INSERT INTO chat_members (group_id, user_id, role, last_read, joined_at) VALUES (?, ?, ?, 0, ?)', [$gid, $meId, 'admin', time()]);
                foreach ($pick as $uid) {
                    q_exec('INSERT INTO chat_members (group_id, user_id, role, last_read, joined_at) VALUES (?, ?, ?, 0, ?)', [$gid, $uid, 'member', time()]);
                }
                q_exec('INSERT INTO group_messages (group_id, sender_id, body, kind, created_at) VALUES (?, ?, ?, ?, ?)', [$gid, $meId, $me['display_name'] . ' hat die Gruppe erstellt.', 'info', time()]);
                return $gid;
            });
            live_scope(array_merge([$meId], $pick));
            push_queue($pick, 'chat', ['title' => $name, 'body' => $me['display_name'] . ' hat dich zur Gruppe hinzugefügt.', 'url' => url('/home/app/mylbs/friends/chat/', ['g' => $gid]), 'tag' => 'group-' . $gid]);
            redirect(url('/home/app/mylbs/friends/chat/', ['g' => $gid]));
        }
    }
    layout_start('Neue Gruppe', ['active' => 'chat', 'narrow' => true, 'back' => $chatUrl]);
    ?>
    <div class="page-head"><div><h1>Neue Gruppe</h1><p>Zum Beispiel „Lerngruppe Elektro“ – deine Klasse hat schon automatisch einen Gruppenchat.</p></div></div>
    <div class="panel">
        <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$friends): ?>
            <?= empty_state('users', 'Noch keine Freund:innen', 'Gruppen kannst du mit deinen Freund:innen erstellen.', '<a class="btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '">Leute finden</a>') ?>
        <?php else: ?>
            <form method="post" class="form">
                <?= csrf_field() ?>
                <div class="field"><label for="g-name">Gruppenname</label><input type="text" id="g-name" name="name" maxlength="64" required value="<?= e(input('name')) ?>" placeholder="z. B. Lerngruppe Elektro"></div>
                <div class="field">
                    <span class="label">Mitglieder</span>
                    <div class="list pick-list">
                        <?php foreach ($friends as $f): ?>
                            <label class="list-item"><?= avatar($f, 'sm') ?><div class="grow"><div class="title"><?= e($f['display_name']) ?></div><div class="sub">@<?= e($f['username']) ?><?= $f['class_name'] !== '' ? ' · ' . e($f['class_name']) : '' ?></div></div>
                                <input type="checkbox" name="members[]" value="<?= (int) $f['id'] ?>" <?= in_array((int) $f['id'], array_map('intval', (array) ($_POST['members'] ?? [])), true) ? 'checked' : '' ?>></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <button class="btn"><?= icon('group') ?> Gruppe erstellen</button>
            </form>
        <?php endif; ?>
    </div>
    <?php
    layout_end();
    exit;
}

/* ---------- group info: members, add, rename, leave ---------- */
if ($groupId && input('info') === '1') {
    $group = chat_group($groupId);
    $mine = $group ? chat_member($groupId, $meId) : null;
    if (!$group || (!$mine && !is_admin($me))) {
        flash('error', 'Diese Gruppe gibt es nicht (mehr).');
        redirect($chatUrl);
    }
    $isClass = $group['class_name'] !== '';
    $groupAdmin = ($mine && $mine['role'] === 'admin') || is_admin($me);
    $infoUrl = url('/home/app/mylbs/friends/chat/', ['g' => $groupId, 'info' => 1]);
    if (is_post()) {
        $do = input('do');
        $sysMsg = function (string $text) use ($groupId, $meId) {
            q_exec('INSERT INTO group_messages (group_id, sender_id, body, kind, created_at) VALUES (?, ?, ?, ?, ?)', [$groupId, $meId, $text, 'info', time()]);
        };
        if ($do === 'mute' && $mine) {
            q_exec('UPDATE chat_members SET muted = 1 - muted WHERE group_id = ? AND user_id = ?', [$groupId, $meId]);
            live_scope([$meId]);
            redirect($infoUrl);
        }
        if ($do === 'leave' && $mine && !$isClass) {
            q_exec('DELETE FROM chat_members WHERE group_id = ? AND user_id = ?', [$groupId, $meId]);
            $left = chat_member_ids($groupId);
            if (!$left) {
                q_exec('DELETE FROM chat_groups WHERE id = ?', [$groupId]);
            } else {
                $sysMsg($me['display_name'] . ' hat die Gruppe verlassen.');
                if ($mine['role'] === 'admin' && !q_val("SELECT 1 FROM chat_members WHERE group_id = ? AND role = 'admin'", [$groupId])) {
                    q_exec("UPDATE chat_members SET role = 'admin' WHERE group_id = ? AND user_id = ?", [$groupId, $left[0]]);
                }
            }
            live_scope(array_merge([$meId], $left));
            flash('success', 'Du hast die Gruppe verlassen.');
            redirect($chatUrl);
        }
        if ($groupAdmin && !$isClass) {
            if ($do === 'rename') {
                $name = input('name');
                if (str_len($name) >= 2 && str_len($name) <= 64) {
                    q_exec('UPDATE chat_groups SET name = ? WHERE id = ?', [$name, $groupId]);
                    $sysMsg($me['display_name'] . ' hat die Gruppe in „' . $name . '“ umbenannt.');
                }
            } elseif ($do === 'add') {
                $uid = input_int('user');
                if (are_friends($meId, $uid) && !chat_member($groupId, $uid) && count(chat_member_ids($groupId)) < CHAT_GROUP_MAX) {
                    $last = (int) q_val('SELECT MAX(id) FROM group_messages WHERE group_id = ?', [$groupId]);
                    q_exec('INSERT INTO chat_members (group_id, user_id, role, last_read, joined_at) VALUES (?, ?, ?, ?, ?)', [$groupId, $uid, 'member', $last, time()]);
                    $u = q_one('SELECT display_name FROM users WHERE id = ?', [$uid]);
                    $sysMsg($me['display_name'] . ' hat ' . ($u['display_name'] ?? '') . ' hinzugefügt.');
                    push_queue([$uid], 'chat', ['title' => $group['name'], 'body' => $me['display_name'] . ' hat dich zur Gruppe hinzugefügt.', 'url' => url('/home/app/mylbs/friends/chat/', ['g' => $groupId]), 'tag' => 'group-' . $groupId]);
                }
            } elseif ($do === 'remove') {
                $uid = input_int('user');
                if ($uid !== $meId && q_exec('DELETE FROM chat_members WHERE group_id = ? AND user_id = ?', [$groupId, $uid])) {
                    $u = q_one('SELECT display_name FROM users WHERE id = ?', [$uid]);
                    $sysMsg($me['display_name'] . ' hat ' . ($u['display_name'] ?? '') . ' entfernt.');
                }
            } elseif ($do === 'promote') {
                q_exec("UPDATE chat_members SET role = 'admin' WHERE group_id = ? AND user_id = ?", [$groupId, input_int('user')]);
            }
            live_scope(array_merge(chat_member_ids($groupId), [input_int('user')]));
        }
        redirect($infoUrl);
    }
    $members = q_all(
        'SELECT u.*, cm.role AS group_role FROM chat_members cm JOIN users u ON u.id = cm.user_id WHERE cm.group_id = ? ORDER BY cm.role, u.display_name',
        [$groupId]
    );
    $memberIds = array_map(fn($m) => (int) $m['id'], $members);
    $addable = $groupAdmin && !$isClass ? array_values(array_filter(
        q_all('SELECT * FROM users WHERE banned = 0 AND id IN (' . (friend_ids($meId) ? implode(',', array_map('intval', friend_ids($meId))) : '0') . ') ORDER BY display_name'),
        fn($f) => !in_array((int) $f['id'], $memberIds, true)
    )) : [];
    layout_start($group['name'], ['active' => 'chat', 'narrow' => true, 'back' => url('/home/app/mylbs/friends/chat/', ['g' => $groupId])]);
    ?>
    <div class="page-head" style="text-align:center;display:block">
        <span class="group-avatar big"><?= icon('group') ?></span>
        <h1><?= e($group['name']) ?></h1>
        <p><?= $group['class_name'] === CHAT_TEACHER_KEY ? 'Lehrkräfte-Chat · nur für Lehrkräfte, alle sind automatisch dabei' : ($isClass ? 'Klassenchat · alle aus der Klasse ' . e($group['class_name']) . ' sind automatisch dabei' : 'Gruppe') ?> · <?= count($members) ?> Mitglieder</p>
    </div>
    <?php if ($groupAdmin && !$isClass): ?>
        <div class="panel">
            <form method="post" class="form" style="grid-template-columns:1fr auto;align-items:end">
                <?= csrf_field() ?><input type="hidden" name="do" value="rename">
                <div class="field"><label for="g-name">Gruppenname</label><input type="text" id="g-name" name="name" maxlength="64" value="<?= e($group['name']) ?>" required></div>
                <button class="btn btn-secondary">Speichern</button>
            </form>
        </div>
    <?php endif; ?>
    <?php if ($mine): ?>
        <form method="post" class="list">
            <?= csrf_field() ?><input type="hidden" name="do" value="mute">
            <button class="list-item" style="width:100%;text-align:left;border:0;background:none;cursor:pointer"><?= icon('bell') ?><div class="grow"><div class="title"><?= (int) $mine['muted'] ? 'Benachrichtigungen einschalten' : 'Stummschalten' ?></div><div class="sub"><?= (int) $mine['muted'] ? 'Gerade bekommst du für diese Gruppe keine Push-Nachrichten.' : 'Keine Push-Nachrichten für diese Gruppe.' ?></div></div></button>
        </form>
    <?php endif; ?>
    <h2 class="section-title">Mitglieder</h2>
    <div class="list">
        <?php foreach ($members as $u): ?>
            <div class="list-item">
                <a href="<?= e(profile_url($u)) ?>"><?= avatar($u, 'sm') ?></a>
                <div class="grow"><div class="title"><?= e($u['display_name']) ?><?= (int) $u['id'] === $meId ? ' (du)' : '' ?></div><div class="sub"><?= $u['group_role'] === 'admin' ? 'Gruppen-Admin' : '@' . e($u['username']) ?></div></div>
                <?php if ($groupAdmin && !$isClass && (int) $u['id'] !== $meId): ?>
                    <?php if ($u['group_role'] !== 'admin'): ?>
                        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="promote"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>"><button class="btn btn-sm btn-secondary" title="Zum Gruppen-Admin machen">Admin</button></form>
                    <?php endif; ?>
                    <form method="post" data-confirm="<?= e($u['display_name']) ?> aus der Gruppe entfernen?"><?= csrf_field() ?><input type="hidden" name="do" value="remove"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>"><button class="icon-btn" aria-label="Entfernen"><?= icon('x') ?></button></form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($addable): ?>
        <h2 class="section-title">Freund:innen hinzufügen</h2>
        <div class="list">
            <?php foreach ($addable as $f): ?>
                <form method="post" class="list-item"><?= csrf_field() ?><input type="hidden" name="do" value="add"><input type="hidden" name="user" value="<?= (int) $f['id'] ?>">
                    <?= avatar($f, 'sm') ?><div class="grow"><div class="title"><?= e($f['display_name']) ?></div></div><button class="btn btn-sm"><?= icon('plus') ?> Hinzufügen</button></form>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if ($mine && !$isClass): ?>
        <form method="post" data-confirm="Gruppe „<?= e($group['name']) ?>“ verlassen?" style="margin-top:20px"><?= csrf_field() ?><input type="hidden" name="do" value="leave"><button class="btn btn-danger btn-block"><?= icon('logout') ?> Gruppe verlassen</button></form>
    <?php endif; ?>
    <?php
    layout_end();
    exit;
}

/* ---------- a conversation (friend or group) ---------- */
if ($withName !== '' || $groupId) {
    if ($groupId) {
        $group = chat_group($groupId);
        if (!$group || !chat_member($groupId, $meId)) {
            flash('error', 'Diese Gruppe gibt es nicht (mehr) oder du bist kein Mitglied.');
            redirect($chatUrl);
        }
        $scope = 'g';
        $target = $groupId;
        $canWrite = true;
        $title = $group['name'];
        $count = count(chat_member_ids($groupId));
        $status = ($group['class_name'] === CHAT_TEACHER_KEY ? 'Lehrkräfte-Chat · ' : ($group['class_name'] !== '' ? 'Klassenchat · ' : '')) . $count . ' Mitglieder';
        $headLink = url('/home/app/mylbs/friends/chat/', ['g' => $groupId, 'info' => 1]);
        $headAvatar = '<span class="group-avatar">' . icon('group') . '</span>';
    } else {
        $other = find_user($withName);
        if (!$other || !users_meet($me, $other)) {   // other Lehrgang: not reachable
            flash('error', 'Diese Person gibt es nicht.');
            redirect($chatUrl);
        }
        $scope = 'd';
        $target = (int) $other['id'];
        $canWrite = are_friends($meId, $target);
        $title = $other['display_name'];
        $status = is_online($other) ? 'online' : 'zuletzt ' . time_ago((int) $other['last_seen']);
        $headLink = profile_url($other);
        $headAvatar = avatar($other);
    }

    // No-JS fallback for sending text
    if (is_post() && $canWrite) {
        $body = input('body');
        if ($body !== '' && str_len($body) <= 2000) {
            if ($scope === 'd') {
                q_exec('INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, ?)', [$meId, $target, $body, time()]);
                chat_deliver('d', q_one('SELECT * FROM messages WHERE id = ?', [db_last_id()]), $me, $target);
            } else {
                q_exec('INSERT INTO group_messages (group_id, sender_id, body, created_at) VALUES (?, ?, ?, ?)', [$target, $meId, $body, time()]);
                chat_deliver('g', q_one('SELECT * FROM group_messages WHERE id = ?', [db_last_id()]), $me, $target);
            }
        }
        redirect($scope === 'd' ? url('/home/app/mylbs/friends/chat/', ['u' => $other['username']]) : url('/home/app/mylbs/friends/chat/', ['g' => $target]));
    }

    $messages = chat_history($scope, $target, $meId);
    if ($scope === 'd') {
        if (q_exec('UPDATE messages SET read_at = ? WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL', [time(), $meId, $target])) {
            live_scope([$meId, $target]);
            live_extra($target, ['read' => ['with' => $meId]]);
            live_after_post();
        }
    } else {
        chat_group_mark_read($target, $meId);
        if (isset($GLOBALS['__live_scope'])) {
            live_after_post();
        }
    }
    $lastId = $messages ? end($messages)['id'] : 0;
    $lastDay = $messages ? end($messages)['day'] : '';

    // Voice messages need the microphone on this page.
    header('Permissions-Policy: camera=(), microphone=(self), geolocation=()');
    layout_start($title, [
        'active' => 'chat',
        'back' => $chatUrl,
        'body_class' => 'chat-page',
        'action' => '<a class="appbar-btn" href="' . e($headLink) . '" aria-label="' . ($scope === 'g' ? 'Gruppen-Info' : 'Profil') . '">' . ($scope === 'g' ? icon('info') : avatar($other, 'sm')) . '</a>',
    ]);
    ?>
    <div class="chat">
        <div class="chat-head">
            <a href="<?= e($chatUrl) ?>" class="icon-btn" aria-label="Zurück"><?= icon('back') ?></a>
            <a href="<?= e($headLink) ?>"><?= $headAvatar ?></a>
            <a class="grow" href="<?= e($headLink) ?>"><strong><?= e($title) ?></strong><div class="sub"><?= e($status) ?></div></a>
        </div>

        <?php
        $pinned = $scope === 'g' && !empty($group['pinned_id']) ? chat_find('g', (int) $group['pinned_id']) : null;
        $canPin = $scope === 'g' && chat_can_pin($group, $me);
        if ($pinned && ($pinned['kind'] ?? '') !== 'deleted'):
            $pinText = str_cut(trim(preg_replace('/\s+/', ' ', chat_preview($pinned))), 120); ?>
            <div class="chat-pinned">
                <button type="button" class="chat-pinned-jump" data-jump="<?= (int) $pinned['id'] ?>"><span class="pin-icon" aria-hidden="true">📌</span><span class="grow"><b>Angepinnt</b><span><?= e($pinText) ?></span></span></button>
                <?php if ($canPin): ?><button type="button" class="icon-btn" data-unpin="<?= (int) $pinned['id'] ?>" aria-label="Lösen" title="Lösen"><?= icon('x') ?></button><?php endif; ?>
            </div>
        <?php endif; ?>

        <div class="chat-log" id="chat-log" data-live-skip data-scope="<?= $scope ?>" data-target="<?= $target ?>"<?= !empty($canPin) ? ' data-can-pin="1"' : '' ?> data-pinned="<?= (int) ($pinned['id'] ?? 0) ?>"
             data-reactions="<?= e(implode(' ', CHAT_REACTIONS)) ?>" data-peer="<?= e($title) ?>"<?= is_admin($me) ? ' data-admin="1"' : '' ?>
             <?= $scope === 'd' && $canWrite && live_ws_enabled() ? 'data-typing="' . e(live_typing_sig($meId, $target)) . '"' : '' ?>
             data-last="<?= (int) $lastId ?>" data-last-day="<?= e($lastDay) ?>">
            <?php if (!$messages): ?>
                <div class="day-sep"><?= $scope === 'g' ? 'Schreib die erste Nachricht in „' . e($title) . '“ 👋' : 'Sag hallo zu ' . e($title) . ' 👋' ?></div>
            <?php endif; ?>
            <?php $day = ''; foreach ($messages as $m):
                if ($m['day'] !== $day): $day = $m['day']; ?>
                    <div class="day-sep"><?= e($m['day_label']) ?></div>
                <?php endif;
                if ($m['kind'] === 'info'): ?>
                    <div class="day-sep info" data-mid="<?= $m['id'] ?>"><?= e($m['body']) ?></div>
                <?php else: echo chat_bubble($m, $scope === 'g'); endif; ?>
            <?php endforeach; ?>
        </div>

        <div id="chat-icons" hidden data-live-skip><span data-i="play"><?= icon('play') ?></span><span data-i="pause"><?= icon('pause') ?></span><span data-i="trash"><?= icon('trash') ?></span></div>
        <div class="typing" id="typing" data-live-skip aria-live="polite"></div>
        <?php if ($canWrite): ?>
            <form class="chat-form" id="chat-form" method="post" data-live-skip>
                <?= csrf_field() ?>
                <label class="icon-btn chat-attach" aria-label="Foto senden"><?= icon('camera') ?><input type="file" accept="image/*" hidden data-chat-photo></label>
                <textarea name="body" rows="1" maxlength="2000" placeholder="Nachricht" data-autogrow enterkeyhint="send" aria-label="Nachricht"></textarea>
                <button type="button" class="btn chat-mic" data-chat-mic aria-label="Sprachnachricht aufnehmen" hidden><?= icon('mic') ?></button>
                <button class="btn chat-send" aria-label="Senden"><?= icon('send') ?></button>
                <div class="chat-rec" data-chat-rec hidden>
                    <button type="button" class="icon-btn" data-rec-cancel aria-label="Verwerfen"><?= icon('trash') ?></button>
                    <span class="rec-dot"></span><span data-rec-time>0:00</span><span class="muted small grow">Aufnahme läuft …</span>
                    <button type="button" class="btn" data-rec-send aria-label="Sprachnachricht senden"><?= icon('send') ?></button>
                </div>
            </form>
        <?php else: ?>
            <div class="chat-form" style="justify-content:center;flex-direction:column;align-items:center;gap:8px;padding:16px">
                <span class="muted small">Ihr müsst befreundet sein, um euch zu schreiben.</span>
                <a class="btn btn-sm" href="<?= e($headLink) ?>">Zum Profil</a>
            </div>
        <?php endif; ?>
    </div>
    <?php
    layout_end();
    exit;
}

/* ---------- conversation list ---------- */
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
$rows = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    foreach (q_all("SELECT * FROM users WHERE banned = 0 AND id IN ($in)", array_values($ids)) as $u) {
        if (!users_meet($me, $u)) {
            continue;   // Lehrgänge are kept apart
        }
        $m = $lastBy[(int) $u['id']] ?? null;
        $rows[] = ['type' => 'd', 'user' => $u, 'last' => $m, 'unread' => $unreadBy[(int) $u['id']] ?? 0, 'ts' => $m ? (int) $m['created_at'] : 0, 'name' => $u['display_name']];
    }
}
$groups = q_all(
    'SELECT g.*, cm.last_read, cm.muted,
        (SELECT COUNT(*) FROM group_messages x WHERE x.group_id = g.id AND x.id > cm.last_read AND x.sender_id != ?) AS unread,
        (SELECT COUNT(*) FROM chat_members y WHERE y.group_id = g.id) AS members
     FROM chat_groups g JOIN chat_members cm ON cm.group_id = g.id AND cm.user_id = ?',
    [$meId, $meId]
);
foreach ($groups as $g) {
    $m = q_one('SELECT gm.*, u.display_name FROM group_messages gm JOIN users u ON u.id = gm.sender_id WHERE gm.group_id = ? ORDER BY gm.id DESC LIMIT 1', [$g['id']]);
    $rows[] = ['type' => 'g', 'group' => $g, 'last' => $m, 'unread' => (int) $g['unread'], 'ts' => $m ? (int) $m['created_at'] : (int) $g['created_at'], 'name' => $g['name']];
}
usort($rows, fn($a, $b) => [$b['ts'], ($a['type'] === 'g' && $a['group']['class_name'] !== '') ? 1 : 0] <=> [$a['ts'], ($b['type'] === 'g' && $b['group']['class_name'] !== '') ? 1 : 0] ?: strcasecmp($a['name'], $b['name']));

$requests = pending_requests_count($meId);
layout_start('Chats', [
    'active' => 'chat',
    'narrow' => true,
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/friends/chat/', ['new' => 1])) . '" aria-label="Neue Gruppe">' . icon('group') . '</a>',
]);
?>
<div class="page-head"><div><h1>Chats</h1><p>Nachrichten mit Freund:innen, deiner Klasse und deinen Gruppen</p></div></div>

<div class="list">
    <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/')) ?>">
        <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('users') ?></span>
        <div class="grow"><div class="title">Freunde</div><div class="sub"><?= $requests ? $requests . ' neue Anfrage' . ($requests > 1 ? 'n' : '') : 'Freunde ansehen und neue finden' ?></div></div>
        <?php if ($requests): ?><span class="unread"><?= $requests ?></span><?php endif; ?><?= icon('chevron', 'chev') ?>
    </a>
    <a class="list-item" href="<?= e(url('/home/app/mylbs/friends/chat/', ['new' => 1])) ?>">
        <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('group') ?></span>
        <div class="grow"><div class="title">Neue Gruppe</div><div class="sub">Mit Freund:innen eine Gruppe starten</div></div><?= icon('chevron', 'chev') ?>
    </a>
</div>

<?php if (!$rows): ?>
    <?= empty_state('chat', 'Noch keine Chats', 'Füge Freund:innen hinzu oder trag deine Klasse in den Einstellungen ein – dann bist du automatisch im Klassenchat.', '<a class="btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '">Leute finden</a>') ?>
<?php else: ?>
    <div class="list">
        <?php foreach ($rows as $r):
            $m = $r['last'];
            $n = $r['unread'];
            if ($r['type'] === 'd') {
                $u = $r['user'];
                $href = url('/home/app/mylbs/friends/chat/', ['u' => $u['username']]);
                $pic = avatar($u);
                $preview = $m ? ((int) $m['sender_id'] === $meId ? 'Du: ' : '') . chat_preview($m) : 'Schreib die erste Nachricht';
            } else {
                $g = $r['group'];
                $href = url('/home/app/mylbs/friends/chat/', ['g' => $g['id']]);
                $pic = '<span class="group-avatar">' . icon('group') . '</span>';
                $preview = $m ? ($m['kind'] === 'info' ? $m['body'] : ((int) $m['sender_id'] === $meId ? 'Du' : explode(' ', (string) $m['display_name'])[0]) . ': ' . chat_preview($m)) : ($g['class_name'] === CHAT_TEACHER_KEY ? 'Lehrkräfte-Chat · ' : ($g['class_name'] !== '' ? 'Klassenchat · ' : '')) . (int) $g['members'] . ' Mitglieder';
            } ?>
            <a class="list-item" href="<?= e($href) ?>">
                <?= $pic ?>
                <div class="grow">
                    <div class="title"><?= e($r['name']) ?><?= $r['type'] === 'g' && (int) $r['group']['muted'] ? ' <span class="muted small">🔕</span>' : '' ?></div>
                    <div class="sub"<?= $n ? ' style="color:var(--text);font-weight:600"' : '' ?>><?= e(str_cut(str_replace("\n", ' ', $preview), 60)) ?></div>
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
