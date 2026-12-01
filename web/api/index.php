<?php
/**
 * CONNEX JSON API
 *   GET  ?action=pulse                        → live-update marker + badge counts
 *   POST ?action=read      with               → mark chat read (message came over WebSocket)
 *   POST ?action=push_subscribe / push_unsubscribe   → push notifications
 *   GET  ?action=badges                       → unread messages + friend requests
 *   GET  ?action=messages&with=ID|g=ID&after=ID → new chat messages (marks them read)
 *   POST ?action=send      to|g, body[, reply_to] → send chat message (optionally answering one)
 *   POST ?action=send_file to|g, kind=image|voice, file, dur, body → photo / voice message
 *   POST ?action=react     s, id, emoji       → reaction on a message (again = remove)
 *   POST ?action=unsend    s, id              → delete own message (admins: any message they can see)
 *   POST ?action=pin       id                 → pin a group message (again = unpin; see chat_can_pin)
 *   GET  ?action=chatfile&s=d|g&id=ID[&t=1]   → photo / voice message (participants only)
 *   POST ?action=like      post               → toggle like
 *   GET  ?action=download&id=ID               → download a learning material file
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = $_GET['action'] ?? '';
$me = require_login();
$meId = (int) $me['id'];

/** Conversation from the request: ['d', friend id] or ['g', group id]. */
function chat_target(): array
{
    $g = (int) ($_POST['g'] ?? $_GET['g'] ?? 0);
    return $g > 0 ? ['g', $g] : ['d', (int) ($_POST['to'] ?? $_GET['with'] ?? $_POST['with'] ?? 0)];
}

function chat_flood(int $meId): bool
{
    $n = (int) q_val('SELECT COUNT(*) FROM messages WHERE sender_id = ? AND created_at > ?', [$meId, time() - 10])
        + (int) q_val('SELECT COUNT(*) FROM group_messages WHERE sender_id = ? AND created_at > ?', [$meId, time() - 10]);
    return $n >= 15;
}

switch ($action) {
    case 'pulse':
        // Cheap "did anything change?" check for live pages (see includes/live.php).
        header('Cache-Control: no-store');
        json_out(['ok' => true, 'rev' => live_rev($meId), 'unread' => unread_count($meId), 'requests' => pending_requests_count($meId)]);

    case 'read':
        // Chat open while a message arrived over the WebSocket → mark it read.
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        [$scope, $target] = chat_target();
        if ($scope === 'g') {
            if (chat_member($target, $meId)) {
                chat_group_mark_read($target, $meId);
            }
        } elseif (q_exec('UPDATE messages SET read_at = ? WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL', [time(), $meId, $target])) {
            // The sender sees the blue ticks right away.
            live_scope([$meId, $target]);
            live_extra($target, ['read' => ['with' => $meId]]);
        } else {
            live_scope([$meId]);
        }
        json_out(['ok' => true]);

    case 'push_subscribe':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        try {
            push_subscribe($meId, input('endpoint'), input('p256dh'), input('auth'), (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
        } catch (RuntimeException $e) {
            json_out(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        live_scope([$meId]);
        json_out(['ok' => true]);

    case 'push_unsubscribe':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        push_unsubscribe($meId, input('endpoint'));
        live_scope([$meId]);
        json_out(['ok' => true]);

    case 'push_log':
        // Enabling failed on a device: note why (server log), so it can be fixed.
        if (is_post()) {
            error_log('[CONNEX push] user ' . $meId . ': ' . str_cut(input('msg'), 300) . ' | ' . str_cut((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 160));
        }
        json_out(['ok' => true]);

    case 'badges':
        json_out(['ok' => true, 'unread' => unread_count($meId), 'requests' => pending_requests_count($meId)]);

    case 'messages':
        [$scope, $target] = chat_target();
        if ($scope === 'd' ? !are_friends($meId, $target) && !q_val('SELECT 1 FROM messages WHERE sender_id = ? AND recipient_id = ?', [$target, $meId]) : !chat_member($target, $meId)) {
            json_out(['ok' => false, 'error' => 'Kein Zugriff auf diesen Chat.'], 403);
        }
        $list = chat_history($scope, $target, $meId, (int) ($_GET['after'] ?? 0), 200);
        if ($list) {
            if ($scope === 'd') {
                if (q_exec('UPDATE messages SET read_at = ? WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL', [time(), $meId, $target])) {
                    live_scope([$meId, $target]);
                    live_extra($target, ['read' => ['with' => $meId]]);
                    live_after_post();
                }
            } else {
                chat_group_mark_read($target, $meId);
                live_after_post();
            }
        }
        json_out(['ok' => true, 'messages' => $list]);

    case 'send':
    case 'send_file':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        [$scope, $target] = chat_target();
        $body = input('body');
        if (!chat_can_write($scope, $meId, $target)) {
            json_out(['ok' => false, 'error' => $scope === 'd' ? 'Du kannst nur Freund:innen schreiben.' : 'Du bist nicht in dieser Gruppe.'], 403);
        }
        if (str_len($body) > 2000 || ($action === 'send' && $body === '')) {
            json_out(['ok' => false, 'error' => 'Nachricht muss 1–2000 Zeichen haben.'], 422);
        }
        if (chat_flood($meId)) {
            json_out(['ok' => false, 'error' => 'Zu viele Nachrichten – kurz durchatmen. 🙂'], 429);
        }
        $kind = 'text';
        $file = null;
        $meta = null;
        if ($action === 'send_file') {
            if (input('kind') === 'voice') {
                $stored = chat_store_voice($_FILES['file'] ?? []);
                if (is_string($stored)) {
                    json_out(['ok' => false, 'error' => $stored], 422);
                }
                $kind = 'voice';
                $file = $stored[0];
                $meta = json_encode(['d' => max(1, min(CHAT_VOICE_MAX_SECONDS, input_int('dur', 1)))]);
            } else {
                $img = store_image($_FILES['file'] ?? [], CHAT_DIR, 1600, false, 480);
                if (is_string($img)) {
                    json_out(['ok' => false, 'error' => $img], 422);
                }
                $kind = 'image';
                $file = $img['stored'];
                $meta = json_encode(['w' => $img['width'], 'h' => $img['height']]);
            }
        }
        // Answer to a message of the same conversation (quoted above the new one)
        $replyTo = null;
        if (input_int('reply_to') > 0) {
            $rm = chat_find($scope, input_int('reply_to'));
            $same = $rm && ($scope === 'd'
                ? in_array([(int) $rm['sender_id'], (int) $rm['recipient_id']], [[$meId, $target], [$target, $meId]], true)
                : (int) $rm['group_id'] === $target);
            $replyTo = $same ? (int) $rm['id'] : null;
        }
        if ($scope === 'd') {
            q_exec('INSERT INTO messages (sender_id, recipient_id, body, kind, file, meta, reply_to, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$meId, $target, $body, $kind, $file, $meta, $replyTo, time()]);
            $row = q_one('SELECT * FROM messages WHERE id = ?', [db_last_id()]);
        } else {
            q_exec('INSERT INTO group_messages (group_id, sender_id, body, kind, file, meta, reply_to, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [$target, $meId, $body, $kind, $file, $meta, $replyTo, time()]);
            $row = q_one('SELECT * FROM group_messages WHERE id = ?', [db_last_id()]);
            q_exec('UPDATE chat_members SET last_read = ? WHERE group_id = ? AND user_id = ?', [(int) $row['id'], $target, $meId]);
        }
        chat_deliver($scope, $row, $me, $target);
        $json = chat_json($scope, $row + ['display_name' => $me['display_name'], 'avatar_color' => $me['avatar_color'], 'username' => $me['username']], $meId);
        json_out(['ok' => true, 'message' => $json]);

    case 'pin':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $m = chat_find('g', input_int('id'));
        $group = $m ? chat_group((int) $m['group_id']) : null;
        if (!$m || !$group || !chat_can_see('g', $m, $meId) || ($m['kind'] ?? '') === 'deleted') {
            json_out(['ok' => false, 'error' => 'Nachricht nicht gefunden.'], 404);
        }
        if (!chat_can_pin($group, $me)) {
            json_out(['ok' => false, 'error' => $group['class_name'] !== '' ? 'Im Klassenchat pinnen nur Lehrkräfte und Admins an.' : 'Anpinnen können nur die Admins der Gruppe.'], 403);
        }
        $unpin = (int) ($group['pinned_id'] ?? 0) === (int) $m['id'];
        q_exec('UPDATE chat_groups SET pinned_id = ?, pinned_by = ? WHERE id = ?', [$unpin ? null : (int) $m['id'], $unpin ? null : $meId, $group['id']]);
        q_exec('INSERT INTO group_messages (group_id, sender_id, body, kind, created_at) VALUES (?, ?, ?, ?, ?)',
            [$group['id'], $meId, $me['display_name'] . ($unpin ? ' hat die angepinnte Nachricht gelöst.' : ' hat eine Nachricht angepinnt.'), 'info', time()]);
        live_scope(chat_member_ids((int) $group['id']));
        json_out(['ok' => true, 'pinned' => !$unpin]);

    case 'react':
    case 'unsend':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $scope = input('s') === 'g' ? 'g' : 'd';
        $m = chat_find($scope, input_int('id'));
        if (!$m || !chat_can_see($scope, $m, $meId)) {
            json_out(['ok' => false, 'error' => 'Nachricht nicht gefunden.'], 404);
        }
        $audience = chat_audience($scope, $m);
        if ($action === 'unsend') {
            $byAdmin = (int) $m['sender_id'] !== $meId;
            if ($byAdmin && !is_admin($me)) {
                json_out(['ok' => false, 'error' => 'Du kannst nur eigene Nachrichten löschen.'], 403);
            }
            chat_delete_file($m['file'] ?? null);
            if ($scope === 'g') {
                q_exec('UPDATE chat_groups SET pinned_id = NULL, pinned_by = NULL WHERE pinned_id = ?', [$m['id']]);
            }
            q_exec('UPDATE ' . ($scope === 'd' ? 'messages' : 'group_messages') . " SET body = '', kind = 'deleted', file = NULL, meta = ? WHERE id = ?",
                [$byAdmin ? '{"admin":1}' : null, $m['id']]);
            q_exec('DELETE FROM msg_reactions WHERE scope = ? AND message_id = ?', [$scope, $m['id']]);
            live_scope($audience);
            foreach ($audience as $uid) {
                live_extra($uid, ['unsend' => ['s' => $scope, 'id' => (int) $m['id'], 'admin' => $byAdmin]]);
            }
            json_out(['ok' => true]);
        }
        $emoji = input('emoji');
        if (!in_array($emoji, CHAT_REACTIONS, true)) {
            json_out(['ok' => false, 'error' => 'Diese Reaktion gibt es nicht.'], 422);
        }
        $had = q_val('SELECT emoji FROM msg_reactions WHERE scope = ? AND message_id = ? AND user_id = ?', [$scope, $m['id'], $meId]);
        q_exec('DELETE FROM msg_reactions WHERE scope = ? AND message_id = ? AND user_id = ?', [$scope, $m['id'], $meId]);
        if ($had !== $emoji) {   // same emoji again = take it back
            q_exec('INSERT INTO msg_reactions (scope, message_id, user_id, emoji, created_at) VALUES (?, ?, ?, ?, ?)', [$scope, $m['id'], $meId, $emoji, time()]);
        }
        live_scope($audience);
        foreach ($audience as $uid) {
            live_extra($uid, ['react' => ['s' => $scope, 'id' => (int) $m['id'], 'r' => chat_reactions($scope, [(int) $m['id']], $uid)[(int) $m['id']] ?? []]]);
        }
        if ($had !== $emoji && (int) $m['sender_id'] !== $meId) {
            push_queue([(int) $m['sender_id']], 'chat', [
                'title' => $me['display_name'],
                'body' => $emoji . ' auf „' . str_cut(chat_preview($m), 60) . '“',
                'url' => $scope === 'd' ? url('/home/app/mylbs/friends/chat/', ['u' => $me['username']]) : url('/home/app/mylbs/friends/chat/', ['g' => $m['group_id']]),
                'tag' => 'react-' . $scope . $m['id'],
                'urgency' => 'low',
            ]);
        }
        json_out(['ok' => true, 'reactions' => chat_reactions($scope, [(int) $m['id']], $meId)[(int) $m['id']] ?? []]);

    case 'chatfile':
        $scope = ($_GET['s'] ?? '') === 'g' ? 'g' : 'd';
        $m = chat_find($scope, (int) ($_GET['id'] ?? 0));
        if (!$m || empty($m['file']) || !preg_match(CHAT_FILE_RE, $m['file']) || !chat_can_see($scope, $m, $meId)) {
            serve_not_found();
        }
        if ($m['kind'] === 'image') {
            $name = $m['file'];
            if (!empty($_GET['t'])) {
                $thumb = preg_replace('/\.(\w+)$/', '_t.$1', $name);
                $name = is_file(CHAT_DIR . '/' . $thumb) ? $thumb : $name;
            }
            serve_image(CHAT_DIR . '/' . $name);
        }
        serve_media(CHAT_DIR . '/' . $m['file']);

    case 'like':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $postId = input_int('post');
        if (!post_visible($postId)) {
            json_out(['ok' => false, 'error' => 'Beitrag nicht gefunden.'], 404);
        }
        $removed = q_exec('DELETE FROM post_likes WHERE post_id = ? AND user_id = ?', [$postId, $meId]);
        if ($removed === 0) {
            try {
                q_exec('INSERT INTO post_likes (post_id, user_id, created_at) VALUES (?, ?, ?)', [$postId, $meId, time()]);
            } catch (Throwable) {
                // double-click race: already liked
            }
        }
        $count = (int) q_val('SELECT COUNT(*) FROM post_likes WHERE post_id = ?', [$postId]);
        // Others' pages just update the number — no reload needed.
        live_patch(['like' => ['post' => $postId, 'count' => $count]]);
        $author = (int) q_val('SELECT user_id FROM posts WHERE id = ?', [$postId]);
        if ($removed === 0 && $author !== $meId) {
            push_queue([$author], 'likes', [
                'title' => $me['display_name'] . ' gefällt dein Beitrag',
                'body' => $count > 1 ? 'Dein Beitrag hat jetzt ' . $count . ' Likes. ❤️' : '❤️',
                'url' => url('/home/', ['post' => $postId]),
                'tag' => 'like-' . $postId,   // one notification per post, updated
                'urgency' => 'low',
            ]);
        }
        // Without JavaScript the form posts here directly → go back to the page.
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            redirect(input('back', '/home/'));
        }
        json_out(['ok' => true, 'liked' => $removed === 0, 'count' => $count]);

    case 'vote':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $postId = input_int('post');
        $opt = q_one('SELECT * FROM poll_options WHERE id = ? AND post_id = ?', [input_int('option'), $postId]);
        $poll = q_one('SELECT * FROM polls WHERE post_id = ?', [$postId]);
        if (!$opt || !$poll || !post_visible($postId)) {
            json_out(['ok' => false, 'error' => 'Diese Umfrage gibt es nicht mehr.'], 404);
        }
        // Tapping your answer again takes it back; with one answer only, a new choice replaces the old one.
        if (!q_exec('DELETE FROM poll_votes WHERE option_id = ? AND user_id = ?', [$opt['id'], $meId])) {
            if (!(int) $poll['multi']) {
                q_exec('DELETE FROM poll_votes WHERE post_id = ? AND user_id = ?', [$postId, $meId]);
            }
            q_exec('INSERT INTO poll_votes (option_id, post_id, user_id, created_at) VALUES (?, ?, ?, ?)', [$opt['id'], $postId, $meId, time()]);
        }
        $counts = poll_counts($postId);
        live_patch(['poll' => ['post' => $postId] + $counts]);
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            redirect(input('back', '/home/'));
        }
        $mine = array_map(fn($r) => (int) $r['option_id'], q_all('SELECT option_id FROM poll_votes WHERE post_id = ? AND user_id = ?', [$postId, $meId]));
        json_out(['ok' => true, 'mine' => $mine] + $counts);

    case 'download':
        $file = q_one('SELECT * FROM materials WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
        $path = $file ? UPLOAD_DIR . '/' . basename($file['stored_name']) : '';
        if (!$file || !is_file($path) || !course_visible((int) $file['course_id'])) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            exit('Datei nicht gefunden.');
        }
        q_exec('UPDATE materials SET downloads = downloads + 1 WHERE id = ?', [$file['id']]);
        $inline = (bool) preg_match('~^(image/(png|jpeg|gif|webp)|application/pdf)$~', $file['mime']);
        $name = preg_replace('/[^\w.\- ]+/u', '_', $file['original_name']) ?: 'datei';
        header('Content-Type: ' . $file['mime']);
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . addcslashes($name, '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($file['original_name']));
        if ($file['mime'] !== 'application/pdf') { // sandbox would stop the browser's PDF viewer
            header("Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox");
        }
        header('Cache-Control: private, max-age=3600');
        readfile($path);
        exit;

    case 'avatar':
        $name = (string) ($_GET['f'] ?? '');
        if (!preg_match(IMAGE_NAME_RE, $name)) {
            serve_not_found();
        }
        serve_image(AVATAR_DIR . '/' . $name);

    case 'image':
        $table = match ($_GET['kind'] ?? '') {
            'post' => 'post_images',
            'board' => 'board_items',
            'ws' => 'worksheet_pages',
            default => 'material_images',
        };
        $img = q_one("SELECT * FROM $table WHERE id = ?", [(int) ($_GET['id'] ?? 0)]);
        if (!$img || !preg_match(IMAGE_NAME_RE, (string) $img['stored_name'])) {
            serve_not_found();
        }
        // Lehrgänge: photos of posts, Brett entries and materials only for those who see them
        $course = match ($table) {
            'post_images' => q_val('SELECT course_id FROM posts WHERE id = ?', [$img['post_id']]),
            'board_items' => $img['course_id'],
            'material_images' => q_val('SELECT course_id FROM materials WHERE id = ?', [$img['material_id']]),
            default => 0,
        };
        if (!course_visible((int) $course)) {
            serve_not_found();
        }
        $name = $img['stored_name'];
        if (!empty($_GET['t'])) {
            $thumb = preg_replace('/\.(\w+)$/', '_t.$1', $name);
            $name = is_file(IMAGE_DIR . '/' . $thumb) ? $thumb : $name;
        }
        serve_image(IMAGE_DIR . '/' . $name);

    default:
        json_out(['ok' => false, 'error' => 'Unbekannte Aktion.'], 400);
}

function serve_not_found(): never
{
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Nicht gefunden.');
}

/** Audio with byte ranges (Safari only plays media that supports them). */
function serve_media(string $path): never
{
    if (!is_file($path)) {
        serve_not_found();
    }
    $types = ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4', 'mp3' => 'audio/mpeg', 'aac' => 'audio/aac'];
    $size = filesize($path);
    $start = 0;
    $end = $size - 1;
    if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $r)) {
        if ($r[1] === '' && $r[2] !== '') {
            $start = max(0, $size - (int) $r[2]);
        } else {
            $start = (int) $r[1];
            $end = $r[2] !== '' ? min((int) $r[2], $size - 1) : $end;
        }
        if ($start > $end || $start >= $size) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Type: ' . ($types[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream'));
    header('Accept-Ranges: bytes');
    header('Content-Length: ' . ($end - $start + 1));
    header('Cache-Control: private, max-age=31536000, immutable');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    $fp = fopen($path, 'rb');
    fseek($fp, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fp)) {
        $chunk = (string) fread($fp, min(65536, $left));
        echo $chunk;
        $left -= strlen($chunk);
    }
    exit;
}

/** Stored image names are random and never reused → cache "forever" in the browser. */
function serve_image(string $path): never
{
    if (!is_file($path)) {
        serve_not_found();
    }
    $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'webp' => 'image/webp',
        'png' => 'image/png',
        'gif' => 'image/gif',
        default => 'image/jpeg',
    };
    $etag = '"' . md5(basename($path) . filesize($path)) . '"';
    header('Cache-Control: private, max-age=31536000, immutable');
    header('ETag: ' . $etag);
    if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . filesize($path));
    header("Content-Security-Policy: default-src 'none'; sandbox");
    readfile($path);
    exit;
}
