<?php
/**
 * CONNEX JSON API
 *   GET  ?action=pulse                        → live-update marker + badge counts
 *   GET  ?action=badges                       → unread messages + friend requests
 *   GET  ?action=messages&with=ID&after=ID    → new chat messages (marks them read)
 *   POST ?action=send      to, body           → send chat message
 *   POST ?action=like      post               → toggle like
 *   GET  ?action=download&id=ID               → download a learning material file
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$action = $_GET['action'] ?? '';
$me = require_login();
$meId = (int) $me['id'];

function message_json(array $m, int $meId): array
{
    $ts = (int) $m['created_at'];
    $day = date('Y-m-d', $ts);
    return [
        'id'        => (int) $m['id'],
        'mine'      => (int) $m['sender_id'] === $meId,
        'body'      => $m['body'],
        'time'      => date('H:i', $ts),
        'day'       => $day,
        'day_label' => day_label($ts),
    ];
}

switch ($action) {
    case 'pulse':
        // Cheap "did anything change?" check for live pages (see includes/live.php).
        header('Cache-Control: no-store');
        json_out(['ok' => true, 'rev' => live_rev($meId), 'unread' => unread_count($meId), 'requests' => pending_requests_count($meId)]);

    case 'badges':
        json_out(['ok' => true, 'unread' => unread_count($meId), 'requests' => pending_requests_count($meId)]);

    case 'messages':
        $with = (int) ($_GET['with'] ?? 0);
        $after = (int) ($_GET['after'] ?? 0);
        if (!are_friends($meId, $with)) {
            json_out(['ok' => false, 'error' => 'Ihr seid nicht befreundet.'], 403);
        }
        $rows = q_all(
            'SELECT * FROM messages WHERE id > ? AND ((sender_id = ? AND recipient_id = ?) OR (sender_id = ? AND recipient_id = ?))
             ORDER BY id LIMIT 200',
            [$after, $meId, $with, $with, $meId]
        );
        if ($rows) {
            q_exec('UPDATE messages SET read_at = ? WHERE recipient_id = ? AND sender_id = ? AND read_at IS NULL', [time(), $meId, $with]);
        }
        json_out(['ok' => true, 'messages' => array_map(fn($m) => message_json($m, $meId), $rows)]);

    case 'send':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $to = (int) input('to');
        $body = input('body');
        if (!are_friends($meId, $to)) {
            json_out(['ok' => false, 'error' => 'Du kannst nur Freund:innen schreiben.'], 403);
        }
        if ($body === '' || str_len($body) > 2000) {
            json_out(['ok' => false, 'error' => 'Nachricht muss 1–2000 Zeichen haben.'], 422);
        }
        $recent = (int) q_val('SELECT COUNT(*) FROM messages WHERE sender_id = ? AND created_at > ?', [$meId, time() - 10]);
        if ($recent >= 15) {
            json_out(['ok' => false, 'error' => 'Zu viele Nachrichten – kurz durchatmen. 🙂'], 429);
        }
        q_exec('INSERT INTO messages (sender_id, recipient_id, body, created_at) VALUES (?, ?, ?, ?)', [$meId, $to, $body, time()]);
        live_scope([$meId, $to]);   // only these two need to see it
        $msg = q_one('SELECT * FROM messages WHERE id = ?', [db_last_id()]);
        json_out(['ok' => true, 'message' => message_json($msg, $meId)]);

    case 'like':
        if (!is_post()) {
            json_out(['ok' => false, 'error' => 'POST erforderlich.'], 405);
        }
        $postId = input_int('post');
        if (!q_val('SELECT id FROM posts WHERE id = ?', [$postId])) {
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
        // Without JavaScript the form posts here directly → go back to the page.
        if (!str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')) {
            redirect(input('back', '/home/'));
        }
        json_out(['ok' => true, 'liked' => $removed === 0, 'count' => $count]);

    case 'download':
        $file = q_one('SELECT * FROM materials WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
        $path = $file ? UPLOAD_DIR . '/' . basename($file['stored_name']) : '';
        if (!$file || !is_file($path)) {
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
        $table = ($_GET['kind'] ?? '') === 'post' ? 'post_images' : 'material_images';
        $img = q_one("SELECT stored_name FROM $table WHERE id = ?", [(int) ($_GET['id'] ?? 0)]);
        if (!$img || !preg_match(IMAGE_NAME_RE, $img['stored_name'])) {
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
