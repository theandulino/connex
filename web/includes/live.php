<?php
/**
 * Live updates.
 *
 * Every change in CONNEX happens through a POST request. When one finishes, its "revision"
 * marker in `live_revs` changes: scope "all" for things everyone sees (posts, likes, comments,
 * materials, …) or "u:<id>" for private things like chat messages (live_scope()).
 * Open pages ask /api/?action=pulse every few seconds; when the marker differs, they fetch
 * their own page again in the background and merge the differences into what is shown.
 */
declare(strict_types=1);

/** Limit the change marker of this request to these users (e.g. a chat message). */
function live_scope(array $userIds): void
{
    $GLOBALS['__live_scope'] = array_values(array_unique(array_map('intval', $userIds)));
}

function live_bump(string $scope): void
{
    $rev = bin2hex(random_bytes(8));
    if (q_exec('UPDATE live_revs SET rev = ? WHERE scope = ?', [$rev, $scope]) === 0) {
        try {
            q_exec('INSERT INTO live_revs (scope, rev) VALUES (?, ?)', [$scope, $rev]);
        } catch (Throwable) {
            q_exec('UPDATE live_revs SET rev = ? WHERE scope = ?', [$rev, $scope]);   // inserted meanwhile
        }
    }
}

/**
 * What kind of content changed (feed, help, materials, books, news …). Open pages only reload
 * for topics they show — with 300+ people online, not every like reloads every page.
 * Without a topic, a change counts for all pages ('*').
 */
function live_topic(string ...$topics): void
{
    $GLOBALS['__live_topics'] = array_values(array_unique(array_merge($GLOBALS['__live_topics'] ?? [], $topics)));
}

/** Small change the browser applies itself without reloading (e.g. a like counter). */
function live_patch(array $patch): void
{
    $GLOBALS['__live_patch'] = $patch;
    $GLOBALS['__live_topics'] ??= [];   // a patch alone needs no reload
}

/** Extra data sent along over the WebSocket to one user (e.g. the new chat message). */
function live_extra(int $userId, array $data): void
{
    $GLOBALS['__live_extra'][$userId] = array_merge($GLOBALS['__live_extra'][$userId] ?? [], $data);
}

/** Runs after every POST request (registered in bootstrap). */
function live_after_post(): void
{
    try {
        $scope = $GLOBALS['__live_scope'] ?? null;
        $scopes = $scope === null ? ['all'] : array_map(fn($id) => 'u:' . $id, $scope);
        foreach ($scopes as $s) {
            live_bump($s);
        }
        // Personal changes carry the new badge counts (and e.g. the chat message) right in the message.
        $users = [];
        foreach ($scope ?? [] as $id) {
            $users[$id] = ['badges' => ['unread' => unread_count($id), 'requests' => pending_requests_count($id)]] + ($GLOBALS['__live_extra'][$id] ?? []);
        }
        live_notify($scope === null, $users, $GLOBALS['__live_topics'] ?? ['*'], $GLOBALS['__live_patch'] ?? null);
    } catch (Throwable) {
        // never break a request because of live updates
    }
    // Push notifications: first finish the response, then talk to the push services.
    if (!empty($GLOBALS['__push'])) {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        try {
            push_flush();
        } catch (Throwable) {
        }
    }
}

/** The combined marker this user's pages depend on. */
function live_rev(int $userId): string
{
    try {
        $revs = array_column(q_all('SELECT scope, rev FROM live_revs WHERE scope IN (?, ?)', ['all', 'u:' . $userId]), 'rev', 'scope');
    } catch (Throwable) {
        return '';
    }
    return substr(md5(($revs['all'] ?? '') . '|' . ($revs['u:' . $userId] ?? '')), 0, 16);
}

/** Is this request the background refresh of an open page? */
function is_live_request(): bool
{
    return ($_SERVER['HTTP_X_LIVE'] ?? '') === '1';
}

/* ---------- WebSocket push (bin/connex-ws.php) ---------- */

function live_ws_enabled(): bool
{
    return config('LIVE_WS', '0') === '1';
}

/** Shared secret of PHP and the WebSocket service (DATA_DIR/live.key, created on first use). */
function live_secret(): string
{
    static $secret = null;
    if ($secret !== null) {
        return $secret;
    }
    // One key for the whole installation (the WebSocket service serves every school);
    // the school is part of every signed message, so nothing is valid at another school.
    $file = DATA_ROOT . '/live.key';
    if (!is_file($file)) {
        $fp = @fopen($file, 'x');   // only one process may create it
        if ($fp) {
            fwrite($fp, bin2hex(random_bytes(32)));
            fclose($fp);
            @chmod($file, 0600);
        }
    }
    $secret = trim((string) @file_get_contents($file));
    if (strlen($secret) < 32) {
        throw new RuntimeException('live.key fehlt oder ist nicht lesbar.');
    }
    return $secret;
}

/** Token that lets this user's browser open the WebSocket (valid 24 h). */
function live_token(int $userId): string
{
    $payload = school_slug() . '.' . $userId . '.' . (time() + 86400);
    return $payload . '.' . substr(hash_hmac('sha256', 'ws|' . $payload, live_secret()), 0, 32);
}

/** [school, user id] from a token, or null if it is forged or expired. */
function live_token_user(string $token): ?array
{
    if (preg_match('/^([a-z0-9-]{1,32})\.(\d{1,10})\.(\d{10})\.([0-9a-f]{32})$/', $token, $m)) {
        $good = substr(hash_hmac('sha256', 'ws|' . $m[1] . '.' . $m[2] . '.' . $m[3], live_secret()), 0, 32);
        return hash_equals($good, $m[4]) && (int) $m[3] >= time() ? [$m[1], (int) $m[2]] : null;
    }
    // tokens from before several schools (valid for at most a day): the first school
    if (preg_match('/^(\d{1,10})\.(\d{10})\.([0-9a-f]{32})$/', $token, $m)) {
        $good = substr(hash_hmac('sha256', 'ws|' . $m[1] . '.' . $m[2], live_secret()), 0, 32);
        return hash_equals($good, $m[3]) && (int) $m[2] >= time() ? [school_defaults()['slug'], (int) $m[1]] : null;
    }
    return null;
}

/** Address the browser connects to. */
function live_ws_url(int $userId): string
{
    $base = (string) config('WS_URL', '');
    if ($base === '') {
        $base = (is_https() ? 'wss://' : 'ws://') . ($_SERVER['HTTP_HOST'] ?? 'localhost') . rtrim(url('/'), '/') . '/ws';
    }
    return $base . '?t=' . live_token($userId);
}

/**
 * Tells the WebSocket service what changed (signed UDP message on localhost, never blocks):
 * everyone ($all) and/or single users with their own data.
 */
function live_notify(bool $all, array $users = [], array $topics = ['*'], ?array $patch = null): void
{
    if (!live_ws_enabled() || (!$all && !$users)) {
        return;
    }
    $school = school_slug();
    $body = time() . '|' . b64u((string) json_encode(['school' => $school, 'all' => $all, 'users' => (object) $users, 'topics' => $topics, 'patch' => $patch], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    if (strlen($body) > 60000) {   // UDP limit — send without the extra data then
        $slim = array_map(fn($u) => ['badges' => $u['badges'] ?? null], $users);
        $body = time() . '|' . b64u((string) json_encode(['school' => $school, 'all' => $all, 'users' => (object) $slim, 'topics' => $topics]));
    }
    $msg = $body . '|' . substr(hash_hmac('sha256', 'notify|' . $body, live_secret()), 0, 32);
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) config('WS_NOTIFY_PORT', '8091'), $errno, $errstr, 0.2);
    if ($fp) {
        @fwrite($fp, $msg);
        fclose($fp);
    }
}

/** Signature that lets a browser send "typing…" from $from to $to over the WebSocket. */
function live_typing_sig(int $from, int $to, ?string $school = null): string
{
    $school ??= school_slug();
    return substr(hash_hmac('sha256', "typing|$school|$from|$to", live_secret()), 0, 32);
}

/* ---------- Video calls (Lernhilfe) ---------- */

/** Signature that lets this user join call $room under $name (checked by the WebSocket service). */
function live_call_sig(int $userId, int $room, string $name, ?string $school = null): string
{
    $school ??= school_slug();
    return substr(hash_hmac('sha256', "call|$school|$userId|$room|$name", live_secret()), 0, 32);
}

/**
 * STUN/TURN servers for the browser. With TURN_SECRET + TURN_HOST (coturn, set up by install.sh)
 * calls also work behind strict school firewalls. Credentials are valid for 12 hours.
 */
function call_ice_servers(int $userId): array
{
    $host = (string) config('TURN_HOST', '');
    $secret = (string) config('TURN_SECRET', '');
    if ($host === '' || $secret === '') {
        return [];   // same network / local tests: direct connections only
    }
    $port = (int) config('TURN_PORT', '3478');
    $alt = (int) config('TURN_ALT_PORT', '0');   // e.g. 8080 for networks that only allow web ports
    $user = (time() + 12 * 3600) . ':' . $userId;
    $turn = ["turn:$host:$port?transport=udp", "turn:$host:$port?transport=tcp"];
    if ($alt > 0) {
        $turn[] = "turn:$host:$alt?transport=tcp";
    }
    return [
        ['urls' => ["stun:$host:$port"]],
        ['urls' => $turn, 'username' => $user, 'credential' => base64_encode(hash_hmac('sha1', $user, $secret, true))],
    ];
}
