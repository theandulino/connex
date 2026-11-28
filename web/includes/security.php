<?php
/**
 * Security helpers: real client IP behind Cloudflare, server-side rate limits
 * (login, registration, password reset, feedback) and the Content-Security-Policy nonce.
 */
declare(strict_types=1);

/** Cloudflare's edge networks (https://www.cloudflare.com/ips/) — only they may tell us the visitor's IP. */
const CLOUDFLARE_NETS = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
    '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
    '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
];

function ip_in_net(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $b = @inet_pton($net);
    if ($a === false || $b === false || strlen($a) !== strlen($b)) {
        return false;
    }
    $bits = (int) $bits;
    $bytes = intdiv($bits, 8);
    if (substr($a, 0, $bytes) !== substr($b, 0, $bytes)) {
        return false;
    }
    $rest = $bits % 8;
    if ($rest === 0) {
        return true;
    }
    $mask = chr((0xff << (8 - $rest)) & 0xff);
    return (($a[$bytes] & $mask) === ($b[$bytes] & $mask));
}

/** The visitor's IP. CF-Connecting-IP is only trusted when the request really comes from Cloudflare. */
function client_ip(): string
{
    static $ip = null;
    if ($ip !== null) {
        return $ip;
    }
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
    $cf = (string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? '');
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        foreach (CLOUDFLARE_NETS as $net) {
            if (ip_in_net($ip, $net)) {
                $ip = $cf;
                break;
            }
        }
    }
    return $ip;
}

/* ---------- rate limits (stored in the database, so a new cookie doesn't reset them) ---------- */

function rate_key(string $kind, string $value): string
{
    return $kind . ':' . substr(hash('sha256', strtolower($value)), 0, 32);
}

function rate_count(string $key, int $window): int
{
    return (int) q_val('SELECT COUNT(*) FROM rate_hits WHERE k = ? AND t > ?', [$key, time() - $window]);
}

function rate_hit(string ...$keys): void
{
    foreach ($keys as $k) {
        q_exec('INSERT INTO rate_hits (k, t) VALUES (?, ?)', [$k, time()]);
    }
    if (random_int(1, 50) === 1) {
        q_exec('DELETE FROM rate_hits WHERE t < ?', [time() - 86400]);
    }
}

function rate_clear(string $key): void
{
    q_exec('DELETE FROM rate_hits WHERE k = ?', [$key]);
}

/** True if this IP did $kind at least $max times within $window seconds (and counts this attempt). */
function rate_limited(string $kind, int $max, int $window): bool
{
    $key = rate_key($kind, client_ip());
    if (rate_count($key, $window) >= $max) {
        return true;
    }
    rate_hit($key);
    return false;
}

/* ---------- Content-Security-Policy ---------- */

/** Per-request nonce: only inline scripts carrying it may run. */
function csp_nonce(): string
{
    static $nonce = null;
    return $nonce ??= base64_encode(random_bytes(16));
}

/** Strict CSP for HTML pages: scripts only from us, no plugins, no foreign frames or form targets. */
function send_csp(): void
{
    $connect = "'self'";
    $ws = (string) config('WS_URL', '');
    if ($ws !== '' && preg_match('~^(wss?://[^/]+)~', $ws, $m)) {
        $connect .= ' ' . $m[1];
    } elseif (!empty($_SERVER['HTTP_HOST'])) {
        $connect .= ' ' . (is_https() ? 'wss://' : 'ws://') . $_SERVER['HTTP_HOST'];
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-" . csp_nonce() . "'; style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: blob:; media-src 'self' blob:; connect-src $connect; font-src 'self'; frame-src 'self'; "
        . "worker-src 'self'; manifest-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'");
}
