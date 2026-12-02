<?php
/**
 * Chats: direct messages (table messages, between friends) and groups (chat_groups —
 * every class gets one automatically, plus groups people create themselves).
 * Messages can be text, a photo or a voice message; reactions and "read" ticks for both.
 *
 * scope 'd' = direct message, 'g' = group message.
 */
declare(strict_types=1);

define('CHAT_DIR', DATA_DIR . '/chat');
const CHAT_REACTIONS = ['❤️', '👍', '😂', '😮', '😢', '🙏'];
const CHAT_VOICE_MAX_BYTES = 3 * 1024 * 1024;
const CHAT_VOICE_MAX_SECONDS = 180;
const CHAT_GROUP_MAX = 60;           // members in a self-made group (class groups have no limit)
const CHAT_AUDIO_TYPES = [            // detected type => [stored extension, served type]
    'audio/webm' => ['webm', 'audio/webm'],
    'video/webm' => ['webm', 'audio/webm'],
    'audio/ogg' => ['ogg', 'audio/ogg'],
    'application/ogg' => ['ogg', 'audio/ogg'],
    'audio/mp4' => ['m4a', 'audio/mp4'],
    'video/mp4' => ['m4a', 'audio/mp4'],
    'audio/x-m4a' => ['m4a', 'audio/mp4'],
    'audio/mpeg' => ['mp3', 'audio/mpeg'],
    'audio/aac' => ['aac', 'audio/aac'],
];
const CHAT_FILE_RE = '/^[a-f0-9]{32}(_t)?\.(webp|jpg|png|gif|webm|ogg|m4a|mp3|aac)$/';

/* ---------- groups ---------- */

/**
 * Key of the teachers' group in chat_groups.class_name. Lower case on purpose: classes are always
 * stored in upper case, so nobody can get into this group by typing or choosing a class.
 */
const CHAT_TEACHER_KEY = 'lehrkraefte';

/**
 * Automatic groups of a user: the class group (membership follows the class in the profile) and the
 * teachers' group (only for teachers and admins). Both are created on first use.
 */
function chat_sync_class(array $user): void
{
    $uid = (int) $user['id'];
    $class = trim((string) $user['class_name']);
    if (mb_strtolower($class) === CHAT_TEACHER_KEY) {
        $class = '';   // MySQL/MariaDB compare without case: a class "LEHRKRAEFTE" must not lead into the teachers' group
    }
    $teacher = is_teacher($user);
    // Left the class (or changed it), or no longer a teacher: out of those groups.
    q_exec(
        "DELETE FROM chat_members WHERE user_id = ? AND group_id IN (SELECT id FROM chat_groups WHERE class_name != '' AND class_name != ? AND class_name != ?)",
        [$uid, $class, $teacher ? CHAT_TEACHER_KEY : '']
    );
    if ($class !== '') {
        chat_auto_join($uid, $class, 'Klasse ' . $class);
    }
    if ($teacher) {
        chat_auto_join($uid, CHAT_TEACHER_KEY, 'Lehrkräfte');
    }
}

/**
 * May $user pin a message in this group? Class chats and the teachers' group: teachers and admins;
 * own groups: the group's admins (and site admins).
 */
function chat_can_pin(array $group, array $user): bool
{
    if (is_admin($user)) {
        return true;
    }
    if ($group['class_name'] !== '') {
        return is_teacher($user);
    }
    $m = chat_member((int) $group['id'], (int) $user['id']);
    return $m !== null && $m['role'] === 'admin';
}

/** Puts a user into an automatic group (by its key), creating the group if needed. */
function chat_auto_join(int $uid, string $key, string $name): void
{
    $gid = (int) q_val('SELECT id FROM chat_groups WHERE class_name = ?', [$key]);
    if (!$gid) {
        try {
            q_exec('INSERT INTO chat_groups (name, class_name, created_by, created_at) VALUES (?, ?, NULL, ?)', [$name, $key, time()]);
            $gid = db_last_id();
        } catch (Throwable) {
            $gid = (int) q_val('SELECT id FROM chat_groups WHERE class_name = ?', [$key]);   // created meanwhile
        }
    }
    if ($gid && !q_val('SELECT 1 FROM chat_members WHERE group_id = ? AND user_id = ?', [$gid, $uid])) {
        // New members start "read" up to now — no flood of old unread messages.
        $last = (int) q_val('SELECT MAX(id) FROM group_messages WHERE group_id = ?', [$gid]);
        try {
            q_exec('INSERT INTO chat_members (group_id, user_id, role, last_read, joined_at) VALUES (?, ?, ?, ?, ?)', [$gid, $uid, 'member', $last, time()]);
        } catch (Throwable) {
        }
    }
}

function chat_group(int $gid): ?array
{
    return q_one('SELECT * FROM chat_groups WHERE id = ?', [$gid]);
}

/** Membership row (role, last_read …) or null. */
function chat_member(int $gid, int $uid): ?array
{
    return q_one('SELECT * FROM chat_members WHERE group_id = ? AND user_id = ?', [$gid, $uid]);
}

function chat_member_ids(int $gid): array
{
    return array_map(fn($r) => (int) $r['user_id'], q_all('SELECT user_id FROM chat_members WHERE group_id = ?', [$gid]));
}

function chat_group_unread(int $uid): int
{
    return (int) q_val(
        'SELECT COUNT(*) FROM group_messages gm JOIN chat_members cm ON cm.group_id = gm.group_id AND cm.user_id = ?
         WHERE gm.id > cm.last_read AND gm.sender_id != ?',
        [$uid, $uid]
    );
}

/** Lowest "read up to" of the group, seen from each member (= the others' minimum). */
function chat_group_min_reads(int $gid): array
{
    $rows = q_all('SELECT user_id, last_read FROM chat_members WHERE group_id = ? ORDER BY last_read', [$gid]);
    $out = [];
    foreach ($rows as $r) {
        $others = array_values(array_filter($rows, fn($o) => $o['user_id'] !== $r['user_id']));
        $out[(int) $r['user_id']] = $others ? (int) $others[0]['last_read'] : PHP_INT_MAX;
    }
    return $out;
}

/**
 * Marks a group read for $uid. If that changes what the senders see ("read by everyone"),
 * the members get the new value over the WebSocket.
 */
function chat_group_mark_read(int $gid, int $uid): void
{
    $last = (int) q_val('SELECT MAX(id) FROM group_messages WHERE group_id = ?', [$gid]);
    $before = chat_group_min_reads($gid);
    if (!q_exec('UPDATE chat_members SET last_read = ? WHERE group_id = ? AND user_id = ? AND last_read < ?', [$last, $gid, $uid, $last])) {
        return;
    }
    $after = chat_group_min_reads($gid);
    $notify = [$uid];
    foreach ($after as $member => $min) {
        if (($before[$member] ?? null) !== $min) {
            $notify[] = $member;
            live_extra($member, ['gread' => ['g' => $gid, 'upto' => $min]]);
        }
    }
    live_scope($notify);
}

/* ---------- messages ---------- */

function chat_file_url(string $scope, int $id, bool $thumb = false): string
{
    return url('/api/', ['action' => 'chatfile', 's' => $scope, 'id' => $id] + ($thumb ? ['t' => 1] : []));
}

/** Reactions per message: [id => [['e' => '❤️', 'n' => 2, 'mine' => true], …]] */
function chat_reactions(string $scope, array $ids, int $meId): array
{
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $out = [];
    foreach (q_all("SELECT message_id, emoji, user_id FROM msg_reactions WHERE scope = ? AND message_id IN ($in) ORDER BY created_at", array_merge([$scope], array_map('intval', $ids))) as $r) {
        $mid = (int) $r['message_id'];
        $out[$mid][$r['emoji']] ??= ['e' => $r['emoji'], 'n' => 0, 'mine' => false];
        $out[$mid][$r['emoji']]['n']++;
        if ((int) $r['user_id'] === $meId) {
            $out[$mid][$r['emoji']]['mine'] = true;
        }
    }
    return array_map('array_values', $out);
}

/** Rows of answered messages, loaded once per request: scope:id => [sender_id, display_name, kind, body] */
function &chat_reply_cache(): array
{
    static $cache = [];
    return $cache;
}

/** Loads the answered messages of many messages at once (for a whole conversation). */
function chat_reply_prefetch(string $scope, array $ids): void
{
    $cache = &chat_reply_cache();
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0 && !array_key_exists($scope . ':' . $id, $cache))));
    if (!$ids) {
        return;
    }
    $table = $scope === 'd' ? 'messages' : 'group_messages';
    foreach (q_all("SELECT m.id, m.sender_id, m.kind, m.body, u.display_name FROM $table m JOIN users u ON u.id = m.sender_id
                    WHERE m.id IN (" . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) as $r) {
        $cache[$scope . ':' . $r['id']] = $r;
    }
    foreach ($ids as $id) {
        $cache[$scope . ':' . $id] ??= null;   // gone
    }
}

/** The quoted message above an answer: ['id', 'name', 'text']. */
function chat_reply_info(string $scope, int $id, int $meId): array
{
    chat_reply_prefetch($scope, [$id]);
    $r = chat_reply_cache()[$scope . ':' . $id] ?? null;
    if (!$r) {
        return ['id' => $id, 'name' => '', 'text' => 'Nachricht nicht mehr da'];
    }
    return [
        'id' => $id,
        'name' => (int) $r['sender_id'] === $meId ? 'Du' : (string) $r['display_name'],
        'text' => str_cut(trim(preg_replace('/\s+/', ' ', chat_preview($r))), 90),
    ];
}

/**
 * One message as JSON for the browser (also used to render the page).
 * $m: row from messages (scope d) or group_messages joined with the sender (scope g).
 */
function chat_json(string $scope, array $m, int $meId, array $reactions = [], ?int $readUpTo = null): array
{
    $ts = (int) $m['created_at'];
    $mine = (int) $m['sender_id'] === $meId;
    $meta = json_decode((string) ($m['meta'] ?? ''), true) ?: [];
    $kind = (string) ($m['kind'] ?? 'text') ?: 'text';
    $out = [
        'id' => (int) $m['id'],
        's' => $scope,
        'mine' => $mine,
        'kind' => $kind,
        'body' => $kind === 'deleted' ? '' : (string) $m['body'],
        'time' => date('H:i', $ts),
        'day' => date('Y-m-d', $ts),
        'day_label' => day_label($ts),
        'reactions' => $reactions,
    ];
    if (!empty($m['reply_to']) && $kind !== 'deleted') {
        $out['reply'] = chat_reply_info($scope, (int) $m['reply_to'], $meId);
    }
    if ($kind === 'deleted' && !empty($meta['admin'])) {
        $out['by_admin'] = true;   // removed by an admin, not by the sender
    }
    if ($kind === 'image') {
        $out += ['file' => chat_file_url($scope, (int) $m['id']), 'thumb' => chat_file_url($scope, (int) $m['id'], true), 'w' => (int) ($meta['w'] ?? 0), 'h' => (int) ($meta['h'] ?? 0)];
    } elseif ($kind === 'voice') {
        $out += ['file' => chat_file_url($scope, (int) $m['id']), 'dur' => (int) ($meta['d'] ?? 0)];
    }
    if ($mine) {
        $out['read'] = $scope === 'd' ? !empty($m['read_at']) : ($readUpTo !== null && $readUpTo >= (int) $m['id']);
    } elseif ($scope === 'g') {
        $out['from'] = ['name' => (string) ($m['display_name'] ?? ''), 'color' => (string) ($m['avatar_color'] ?? '#737373'), 'user' => (string) ($m['username'] ?? '')];
    }
    return $out;
}

/** Messages of a conversation (newest last) as JSON. */
function chat_history(string $scope, int $target, int $meId, int $afterId = 0, int $limit = 150): array
{
    if ($scope === 'd') {
        $rows = q_all(
            'SELECT * FROM messages WHERE id > ? AND ((sender_id = ? AND recipient_id = ?) OR (sender_id = ? AND recipient_id = ?)) ORDER BY id DESC LIMIT ' . $limit,
            [$afterId, $meId, $target, $target, $meId]
        );
        $readUpTo = null;
    } else {
        $rows = q_all(
            'SELECT gm.*, u.display_name, u.avatar_color, u.username FROM group_messages gm JOIN users u ON u.id = gm.sender_id
             WHERE gm.group_id = ? AND gm.id > ? ORDER BY gm.id DESC LIMIT ' . $limit,
            [$target, $afterId]
        );
        $readUpTo = chat_group_min_reads($target)[$meId] ?? null;
    }
    $rows = array_reverse($rows);
    chat_reply_prefetch($scope, array_column($rows, 'reply_to'));
    $reactions = chat_reactions($scope, array_column($rows, 'id'), $meId);
    return array_map(fn($m) => chat_json($scope, $m, $meId, $reactions[(int) $m['id']] ?? [], $readUpTo), $rows);
}

/** Server-side HTML of one bubble — the same structure assets/js/app.js builds. */
function chat_bubble(array $j, bool $group): string
{
    $cls = 'bubble' . ($j['mine'] ? ' mine' : '') . ($j['kind'] !== 'text' ? ' kind-' . $j['kind'] : '');
    $h = '<div class="' . $cls . '" data-mid="' . $j['id'] . '" data-s="' . $j['s'] . '">';
    if ($group && !$j['mine']) {
        $h .= '<div class="bubble-from" style="color:' . e($j['from']['color']) . '">' . e($j['from']['name']) . '</div>';
    }
    if (!empty($j['reply'])) {
        $h .= '<button type="button" class="bubble-reply" data-jump="' . (int) $j['reply']['id'] . '"><b>' . e($j['reply']['name']) . '</b><span>' . e($j['reply']['text']) . '</span></button>';
    }
    if ($j['kind'] === 'image') {
        $h .= '<a class="bubble-photo" href="' . e($j['file']) . '" data-lightbox="chat"><img src="' . e($j['thumb']) . '" alt="Foto" loading="lazy" width="' . $j['w'] . '" height="' . $j['h'] . '"></a>';
    } elseif ($j['kind'] === 'voice') {
        $h .= '<div class="voice" data-src="' . e($j['file']) . '" data-dur="' . $j['dur'] . '"><button type="button" class="voice-play" aria-label="Abspielen">' . icon('play') . '</button>'
            . '<div class="voice-bar"><span></span></div><span class="voice-time">' . sprintf('%d:%02d', intdiv($j['dur'], 60), $j['dur'] % 60) . '</span></div>';
    } elseif ($j['kind'] === 'deleted') {
        $h .= '<em class="bubble-deleted">' . (!empty($j['by_admin']) ? 'Von einem Admin gelöscht' : 'Nachricht gelöscht') . '</em>';
    }
    if ($j['body'] !== '') {
        $h .= '<div class="bubble-text">' . rich_text($j['body']) . '</div>';
    }
    $h .= '<time>' . e($j['time']);
    if ($j['mine'] && $j['kind'] !== 'deleted') {
        $h .= '<span class="ticks' . ($j['read'] ? ' read' : '') . '" aria-label="' . ($j['read'] ? 'Gelesen' : 'Gesendet') . '">' . ($j['read'] ? '✓✓' : '✓') . '</span>';
    }
    $h .= '</time>';
    $h .= '<div class="reacts">';
    foreach ($j['reactions'] as $r) {
        $h .= '<span class="react' . ($r['mine'] ? ' mine' : '') . '">' . e($r['e']) . ($r['n'] > 1 ? ' ' . $r['n'] : '') . '</span>';
    }
    return $h . '</div></div>';
}

/** Short text for chat lists and notifications. */
function chat_preview(array $m): string
{
    return match ((string) ($m['kind'] ?? 'text')) {
        'image' => '📷 Foto' . ((string) $m['body'] !== '' ? ': ' . $m['body'] : ''),
        'voice' => '🎤 Sprachnachricht',
        'deleted' => 'Nachricht gelöscht',
        default => (string) $m['body'],
    };
}

/** Stores an uploaded voice message. Returns [stored name, served type] or an error message. */
function chat_store_voice(array $file): array|string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'Die Sprachnachricht konnte nicht hochgeladen werden.';
    }
    if ((int) $file['size'] > CHAT_VOICE_MAX_BYTES || (int) $file['size'] < 200) {
        return 'Die Sprachnachricht ist zu lang.';
    }
    $type = function_exists('finfo_open') ? (string) (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) : (string) $file['type'];
    $type = strtolower(explode(';', $type)[0]);
    if (!isset(CHAT_AUDIO_TYPES[$type])) {
        return 'Dieses Tonformat wird nicht unterstützt.';
    }
    if (!is_dir(CHAT_DIR) && !mkdir(CHAT_DIR, 0770, true)) {
        return 'Chat-Ordner fehlt. Bitte Admin kontaktieren.';
    }
    $name = bin2hex(random_bytes(16)) . '.' . CHAT_AUDIO_TYPES[$type][0];
    if (!move_uploaded_file($file['tmp_name'], CHAT_DIR . '/' . $name)) {
        return 'Die Sprachnachricht konnte nicht gespeichert werden.';
    }
    return [$name, CHAT_AUDIO_TYPES[$type][1]];
}

function chat_delete_file(?string $name): void
{
    if ($name && preg_match(CHAT_FILE_RE, $name)) {
        @unlink(CHAT_DIR . '/' . $name);
        @unlink(CHAT_DIR . '/' . preg_replace('/\.(\w+)$/', '_t.$1', $name));
    }
}

/**
 * Delivers a new message: live update for everybody in the conversation + push.
 * $row: the stored message (for groups joined with the sender's name).
 */
function chat_deliver(string $scope, array $row, array $me, int $target): void
{
    $meId = (int) $me['id'];
    if (($row['kind'] ?? 'text') === 'text' || (string) ($row['body'] ?? '') !== '') {
        wordfilter_check($scope === 'd' ? 'msg_d' : 'msg_g', (int) $row['id'], (string) $row['body']);   // automatic report on insults
    }
    $preview = chat_preview($row);
    if ($scope === 'd') {
        live_scope([$meId, $target]);
        live_extra($target, ['msg' => chat_json('d', $row, $target) + ['with' => $meId]]);
        live_extra($meId, ['msg' => chat_json('d', $row, $meId) + ['with' => $target]]);
        push_queue([$target], 'chat', [
            'title' => $me['display_name'],
            'body' => $preview,
            'url' => url('/home/app/mylbs/friends/chat/', ['u' => $me['username']]),
            'tag' => 'chat-' . $meId,
            'urgency' => 'high',
            'badge' => unread_count($target) + pending_requests_count($target),
        ]);
        return;
    }
    $group = chat_group($target);
    $members = q_all('SELECT user_id, muted FROM chat_members WHERE group_id = ?', [$target]);
    $ids = array_map(fn($r) => (int) $r['user_id'], $members);
    live_scope($ids);
    $row += ['display_name' => $me['display_name'], 'avatar_color' => $me['avatar_color'], 'username' => $me['username']];
    foreach ($ids as $uid) {
        live_extra($uid, ['msg' => chat_json('g', $row, $uid) + ['group' => $target]]);
    }
    $push = array_map(fn($r) => (int) $r['user_id'], array_filter($members, fn($r) => (int) $r['user_id'] !== $meId && !(int) $r['muted']));
    push_queue($push, 'chat', [
        'title' => $group['name'] ?? 'Gruppe',
        'body' => $me['display_name'] . ': ' . $preview,
        'url' => url('/home/app/mylbs/friends/chat/', ['g' => $target]),
        'tag' => 'group-' . $target,
        'urgency' => 'high',
    ]);
}

/** May $meId write into this conversation? ('d': friends; 'g': members) */
function chat_can_write(string $scope, int $meId, int $target): bool
{
    return $scope === 'd' ? are_friends($meId, $target) : chat_member($target, $meId) !== null;
}

/** May $meId read message $m of this scope? */
function chat_can_see(string $scope, array $m, int $meId): bool
{
    if ($scope === 'd') {
        return (int) $m['sender_id'] === $meId || (int) $m['recipient_id'] === $meId;
    }
    return chat_member((int) $m['group_id'], $meId) !== null;
}

function chat_find(string $scope, int $id): ?array
{
    return $scope === 'd' ? q_one('SELECT * FROM messages WHERE id = ?', [$id]) : q_one('SELECT * FROM group_messages WHERE id = ?', [$id]);
}

/** Everybody who sees a message (for live updates of reactions etc.). */
function chat_audience(string $scope, array $m): array
{
    return $scope === 'd' ? [(int) $m['sender_id'], (int) $m['recipient_id']] : chat_member_ids((int) $m['group_id']);
}
