<?php
declare(strict_types=1);

function current_user(): ?array
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) {
        return $user = null;
    }
    $user = q_one('SELECT * FROM users WHERE id = ?', [$id]);
    $user = $user ? ban_expire($user) : null;   // a temporary ban that is over ends here
    if (!$user || (int) $user['banned'] === 1) {
        if ($user) {
            $_SESSION['ban_notice'] = (int) $user['id'];   // the login page then says why
        }
        unset($_SESSION['user_id'], $_SESSION['username']);
        return $user = null;
    }
    return $user;
}

function user_id(): int
{
    return (int) (current_user()['id'] ?? 0);
}

function is_admin(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && $user['role'] === 'admin';
}

function is_teacher(?array $user = null): bool
{
    $user ??= current_user();
    return $user !== null && in_array($user['role'], ['teacher', 'admin'], true);
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        if (wants_json()) {
            json_out(['ok' => false, 'error' => 'Nicht angemeldet.'], 401);
        }
        redirect(url('/account/login/', ['next' => $_SERVER['REQUEST_URI'] ?? '/home/']));
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if (!is_admin($user)) {
        http_response_code(403);
        layout_start('Kein Zugriff');
        echo '<div class="empty"><h2>Kein Zugriff</h2><p>Dieser Bereich ist nur für Admins.</p><a class="btn" href="' . e(url('/home/')) . '">Zur Startseite</a></div>';
        layout_end();
        exit;
    }
    // Optional (Admin → Einstellungen): admins need the second factor before they get in here.
    if (setting('admin_2fa_required', '0') === '1' && !totp_enabled($user)) {
        flash('error', 'Für den Admin-Bereich brauchst du die Zwei-Faktor-Anmeldung. Richte sie hier ein – dauert eine Minute.');
        redirect(url('/home/app/mylbs/settings/') . '#zwei-faktor');
    }
    return $user;
}

function login_user(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    unset($_SESSION['login_fails']);
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    // Drop pages the service worker cached for offline use (shared devices in school!).
    header('Clear-Site-Data: "cache"');
}

function touch_last_seen(): void
{
    $id = $_SESSION['user_id'] ?? null;
    if (!is_int($id)) {
        return;
    }
    // Write at most once per minute.
    if (($_SESSION['_seen'] ?? 0) > time() - 60) {
        return;
    }
    $_SESSION['_seen'] = time();
    q_exec('UPDATE users SET last_seen = ? WHERE id = ?', [time(), $id]);
}

function find_user(string $username): ?array
{
    return q_one('SELECT * FROM users WHERE username = ? AND banned = 0', [strtolower($username)]);
}

function valid_username(string $username): bool
{
    return (bool) preg_match('/^[a-z0-9._-]{3,24}$/', $username);
}

/** One-time password reset link (valid 1 hour). Used by "forgot password" and the admin area. */
function create_reset_link(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    q_exec('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, ?)', [$userId, hash('sha256', $token), time() + 3600]);
    $origin = rtrim((string) config('APP_URL', (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
    return $origin . url('/account/forgot-password/', ['token' => $token]);
}

/* ---------- Friendships ---------- */

/**
 * Returns the relationship between the current user and $otherId:
 *  'self' | 'friends' | 'outgoing' | 'incoming' | 'none'
 */
function friend_state(int $otherId): string
{
    $me = user_id();
    if ($me === $otherId) {
        return 'self';
    }
    $row = q_one(
        'SELECT requester_id, status FROM friendships
         WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)',
        [$me, $otherId, $otherId, $me]
    );
    if ($row === null) {
        return 'none';
    }
    if ($row['status'] === 'accepted') {
        return 'friends';
    }
    return (int) $row['requester_id'] === $me ? 'outgoing' : 'incoming';
}

function are_friends(int $a, int $b): bool
{
    if (courses_enabled() && !users_meet_ids($a, $b)) {
        return false;   // Lehrgänge are kept apart: friendships across them are paused
    }
    return (int) q_val(
        "SELECT COUNT(*) FROM friendships WHERE status = 'accepted'
         AND ((requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?))",
        [$a, $b, $b, $a]
    ) > 0;
}

function friend_ids(int $userId): array
{
    $rows = q_all(
        "SELECT CASE WHEN requester_id = ? THEN addressee_id ELSE requester_id END AS fid
         FROM friendships WHERE status = 'accepted' AND (requester_id = ? OR addressee_id = ?)",
        [$userId, $userId, $userId]
    );
    $ids = array_map(fn($r) => (int) $r['fid'], $rows);
    if (!courses_enabled() || !$ids) {
        return $ids;
    }
    $me = q_one('SELECT id, role, class_name FROM users WHERE id = ?', [$userId]);
    $others = q_all('SELECT id, role, class_name FROM users WHERE id IN (' . implode(',', $ids) . ')');
    return $me ? array_values(array_map(fn($u) => (int) $u['id'], array_filter($others, fn($u) => users_meet($me, $u)))) : [];
}

/** users_meet() for two user ids. */
function users_meet_ids(int $a, int $b): bool
{
    $rows = array_column(q_all('SELECT id, role, class_name FROM users WHERE id IN (?, ?)', [$a, $b]), null, 'id');
    return isset($rows[$a], $rows[$b]) && users_meet($rows[$a], $rows[$b]);
}

function unread_count(int $userId): int
{
    return (int) q_val('SELECT COUNT(*) FROM messages WHERE recipient_id = ? AND read_at IS NULL', [$userId]) + chat_group_unread($userId);
}

function pending_requests_count(int $userId): int
{
    if (courses_enabled() && ($viewer = q_one('SELECT id, role, class_name FROM users WHERE id = ?', [$userId]))) {
        [$cw, $cp] = course_people_filter('u', $viewer);
        return (int) q_val("SELECT COUNT(*) FROM friendships f JOIN users u ON u.id = f.requester_id WHERE f.addressee_id = ? AND f.status = 'pending' AND $cw", array_merge([$userId], $cp));
    }
    return (int) q_val("SELECT COUNT(*) FROM friendships WHERE addressee_id = ? AND status = 'pending'", [$userId]);
}

function is_online(array $user): bool
{
    return (int) $user['last_seen'] > time() - 300;
}
