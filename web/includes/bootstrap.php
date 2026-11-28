<?php
/**
 * CONNEX bootstrap — every PHP page starts with:
 *   require $_SERVER['DOCUMENT_ROOT'] . '/includes/bootstrap.php';
 * (or a relative path). It loads config, the database, sessions,
 * CSRF protection, auth helpers and the page layout.
 */
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));          // .../web
define('APP_VERSION', '1.15.2');

require __DIR__ . '/config.php';
require __DIR__ . '/helpers.php';
require __DIR__ . '/mail.php';
require __DIR__ . '/db.php';
// Which school is this? Sets DATA_DIR = that school's folder (database, uploads, keys) — see tenant.php.
require __DIR__ . '/tenant.php';
define('UPLOAD_DIR', DATA_DIR . '/uploads');
require __DIR__ . '/auth.php';
require __DIR__ . '/icons.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/social.php';
require __DIR__ . '/images.php';
require __DIR__ . '/books.php';
require __DIR__ . '/untis.php';
require __DIR__ . '/live.php';
require __DIR__ . '/push.php';
require __DIR__ . '/security.php';
require __DIR__ . '/termine.php';
require __DIR__ . '/chat.php';
require __DIR__ . '/worksheets.php';

date_default_timezone_set(config('APP_TIMEZONE', 'Europe/Vienna'));

if (config('APP_DEBUG', '0') === '1') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

// Security headers for every response.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header("Permissions-Policy: camera=(), microphone=(), geolocation=()");
if (is_https()) {
    header('Strict-Transport-Security: max-age=31536000');   // browsers only use HTTPS for a year
}

// Sessions
if (PHP_SAPI !== 'cli' && session_status() !== PHP_SESSION_ACTIVE) {   // background jobs (bin/) need no session
    session_name('connex_sid');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30, // stay signed in for 30 days, like an app
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.gc_maxlifetime', (string) (60 * 60 * 24 * 30));
    ini_set('session.use_strict_mode', '1');
    session_start();
    // A session belongs to one school: a cookie copied to another school's address is worthless there.
    if (isset($_SESSION['_school']) && $_SESSION['_school'] !== school_slug()) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['_school'] = school_slug();
}

// connex.schule itself only shows the platform pages (schools, request form, legal).
if (PLATFORM_MODE && PHP_SAPI !== 'cli') {
    $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '/');
    if (!preg_match('~^/(index\.php|schule-anmelden/index\.php|legal/[a-z-]*/?index\.php|manifest\.php)$~', $script)) {
        header('Location: /', true, 303);
        exit;
    }
}

// Every POST must carry a valid CSRF token (form field or X-CSRF-Token header).
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    // Upload bigger than post_max_size: PHP drops the whole body, so say what really happened.
    if (empty($_POST) && empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $msg = 'Der Upload ist zu groß. Bitte wähle weniger oder kleinere Dateien.';
        if (wants_json()) {
            json_out(['ok' => false, 'error' => $msg], 413);
        }
        flash('error', $msg);
        redirect($_SERVER['HTTP_REFERER'] ?? '/');
    }
    $sent = $_POST['_csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        if (wants_json()) {
            json_out(['ok' => false, 'error' => 'Sitzung abgelaufen. Bitte lade die Seite neu.'], 419);
        }
        flash('error', 'Deine Sitzung ist abgelaufen. Bitte versuche es noch einmal.');
        redirect($_SERVER['HTTP_REFERER'] ?? '/');
    }
    // Something may have changed → open pages of other people refresh themselves.
    register_shutdown_function('live_after_post');
}

touch_last_seen();
