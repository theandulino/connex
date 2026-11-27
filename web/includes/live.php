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

/** Runs after every POST request (registered in bootstrap). */
function live_after_post(): void
{
    try {
        $scope = $GLOBALS['__live_scope'] ?? null;
        $scopes = $scope === null ? ['all'] : array_map(fn($id) => 'u:' . $id, $scope);
        foreach ($scopes as $s) {
            live_bump($s);
        }
        live_notify($scopes);
    } catch (Throwable) {
        // never break a request because of live updates
    }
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
    $file = DATA_DIR . '/live.key';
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
    $payload = $userId . '.' . (time() + 86400);
    return $payload . '.' . substr(hash_hmac('sha256', 'ws|' . $payload, live_secret()), 0, 32);
}

/** User id from a token, or null if it is forged or expired. */
function live_token_user(string $token): ?int
{
    if (!preg_match('/^(\d{1,10})\.(\d{10})\.([0-9a-f]{32})$/', $token, $m)) {
        return null;
    }
    $good = substr(hash_hmac('sha256', 'ws|' . $m[1] . '.' . $m[2], live_secret()), 0, 32);
    return hash_equals($good, $m[3]) && (int) $m[2] >= time() ? (int) $m[1] : null;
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

/** Tells the WebSocket service that something changed (UDP on localhost, never blocks). */
function live_notify(array $scopes): void
{
    if (!live_ws_enabled() || !$scopes) {
        return;
    }
    $body = time() . '|' . implode(',', $scopes);
    $msg = $body . '|' . substr(hash_hmac('sha256', 'notify|' . $body, live_secret()), 0, 32);
    $fp = @stream_socket_client('udp://127.0.0.1:' . (int) config('WS_NOTIFY_PORT', '8091'), $errno, $errstr, 0.2);
    if ($fp) {
        @fwrite($fp, $msg);
        fclose($fp);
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
