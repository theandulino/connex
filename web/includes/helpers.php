<?php
declare(strict_types=1);

/** Escape for HTML output. */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build an app URL. APP_BASE lets the app live in a sub-folder. */
function url(string $path = '/', array $query = []): string
{
    $base = rtrim((string) config('APP_BASE', ''), '/');
    $url = $base . '/' . ltrim($path, '/');
    if ($query) {
        $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
    }
    return $url;
}

/**
 * Is this a path on our own site? Browsers treat "/\evil.com" and "/<tab>/evil.com" like
 * "//evil.com" (another site), so backslashes and control characters are never allowed.
 */
function is_local_path(string $to): bool
{
    return (bool) preg_match('~^/(?![/\\\\])[^\x00-\x1f\x7f\\\\]*$~', $to);
}

function redirect(string $to): never
{
    // Only allow local redirects (prevents open-redirects through ?next= or ?back=).
    if (!is_local_path($to)) {
        $parts = parse_url($to);
        $to = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        if (!is_local_path($to)) {
            $to = '/';
        }
    }
    header('Location: ' . $to, true, 303);
    exit;
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function wants_json(): bool
{
    return str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json')
        || str_starts_with($_SERVER['SCRIPT_NAME'] ?? '', '/api/');
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** Read a trimmed string from POST/GET. */
function input(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $_GET[$key] ?? $default;
    if (!is_string($value)) {
        return $default;
    }
    // Never store broken text: replace invalid UTF-8 byte sequences.
    if (function_exists('mb_check_encoding') && !mb_check_encoding($value, 'UTF-8')) {
        $value = mb_scrub($value, 'UTF-8');
    } elseif (!function_exists('mb_check_encoding') && !preg_match('//u', $value)) {
        $value = (string) iconv('UTF-8', 'UTF-8//IGNORE', $value);
    }
    return trim($value);
}

/** "%term%" for LIKE … ESCAPE '!' (works the same in SQLite and MySQL). */
function like_pattern(string $term): string
{
    return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term) . '%';
}

function input_int(string $key, int $default = 0): int
{
    $value = input($key);
    return ctype_digit($value) ? (int) $value : $default;
}

function str_len(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function str_cut(string $s, int $len): string
{
    if (str_len($s) <= $len) {
        return $s;
    }
    return (function_exists('mb_substr') ? mb_substr($s, 0, $len) : substr($s, 0, $len)) . '…';
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    if (empty($_SESSION['_csrf'])) {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['_csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

/* ---------- Flash messages ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['_flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $flashes = $_SESSION['_flash'] ?? [];
    unset($_SESSION['_flash']);
    return $flashes;
}

/* ---------- Formatting ---------- */

function time_ago(int $ts): string
{
    $diff = time() - $ts;
    if ($diff < 60) {
        return 'gerade eben';
    }
    if ($diff < 3600) {
        $m = intdiv($diff, 60);
        return "vor $m Min.";
    }
    if ($diff < 86400) {
        $h = intdiv($diff, 3600);
        return "vor $h Std.";
    }
    if ($diff < 86400 * 7) {
        $d = intdiv($diff, 86400);
        return $d === 1 ? 'gestern' : "vor $d Tagen";
    }
    return date('d.m.Y', $ts);
}

function day_label(int $ts): string
{
    $day = date('Y-m-d', $ts);
    if ($day === date('Y-m-d')) {
        return 'Heute';
    }
    if ($day === date('Y-m-d', strtotime('-1 day'))) {
        return 'Gestern';
    }
    $names = [1 => 'Mo.', 'Di.', 'Mi.', 'Do.', 'Fr.', 'Sa.', 'So.'];
    return $names[(int) date('N', $ts)] . ', ' . date('d.m.Y', $ts);
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 1, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 0, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

/** Plain text → HTML with line breaks and clickable links. */
function rich_text(string $text): string
{
    $html = nl2br(e($text), false);
    return preg_replace(
        '~(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~u',
        '<a href="$1" target="_blank" rel="noopener noreferrer nofollow">$1</a>',
        $html
    ) ?? $html;
}

const WEEKDAYS = [1 => 'Montag', 2 => 'Dienstag', 3 => 'Mittwoch', 4 => 'Donnerstag', 5 => 'Freitag', 6 => 'Samstag'];

const AVATAR_COLORS = ['#8f0c2e', '#244b75', '#1f7a5a', '#b5651d', '#6b3fa0', '#0f7c8c', '#c2185b', '#4a5568'];

const ROLE_LABELS = ['user' => 'Schüler:in', 'teacher' => 'Lehrkraft', 'admin' => 'Admin'];

/** Option value for "no class" (teachers etc.) in the class picker. */
const CLASS_NONE = '-';

/** Normalises a list of classes ("1a, 2B\n3c") → ['1A', '2B', '3C'], unique, in the given order. */
function parse_classes(string $raw): array
{
    $out = [];
    foreach (preg_split('/[\r\n,;]+/', $raw) as $c) {
        $c = strtoupper(trim($c));
        if ($c !== '' && str_len($c) <= 32) {
            $out[$c] = true;
        }
    }
    return array_slice(array_keys($out), 0, 300);
}

/** The classes the admin set up (Admin → Einstellungen). Empty = no class is asked for. */
function school_classes(): array
{
    return parse_classes(setting('classes'));
}

/**
 * Class chosen in a class picker: '' (no class) or one of the admin's classes.
 * $keep: the person's current class, accepted even if it is no longer in the list.
 * Returns null when the choice is not allowed.
 */
function picked_class(string $value, string $keep = ''): ?string
{
    if ($value === CLASS_NONE) {
        return '';
    }
    $value = strtoupper($value);
    return in_array($value, school_classes(), true) || ($value !== '' && $value === $keep) ? $value : null;
}

/** <select> with the admin's classes, plus "keine Klasse" and the current class if it is not in the list. */
function class_select(string $name, string $current, string $id = '', bool $required = true): string
{
    $classes = school_classes();
    $html = '<select name="' . e($name) . '"' . ($id !== '' ? ' id="' . e($id) . '"' : '') . ($required ? ' required' : '') . '>';
    $html .= '<option value=""' . ($current === '' && $required ? ' selected' : '') . ' disabled>Klasse wählen …</option>';
    if ($current !== '' && $current !== CLASS_NONE && !in_array($current, $classes, true)) {
        $html .= '<option value="' . e($current) . '" selected>' . e($current) . ' (nicht mehr in der Liste)</option>';
    }
    foreach ($classes as $c) {
        $html .= '<option value="' . e($c) . '"' . ($c === $current ? ' selected' : '') . '>' . e($c) . '</option>';
    }
    $html .= '<option value="' . CLASS_NONE . '"' . ($current === CLASS_NONE ? ' selected' : '') . '>Keine Klasse (z. B. Lehrkraft)</option>';
    return $html . '</select>';
}

const SUBJECTS = [
    'Mathematik', 'Deutsch', 'Englisch', 'Politische Bildung', 'Wirtschaft & Recht',
    'Fachtheorie', 'Fachpraxis', 'Informatik', 'Elektrotechnik', 'Mechatronik', 'Sonstiges',
];
