<?php
/**
 * Several schools on one CONNEX.
 *
 * Every school has its own address (lbs1-salzburg.connex.schule) and its own data folder — database,
 * uploads, keys and push subscriptions. Nothing is shared between schools; a session from one
 * school is never valid at another.
 *
 *   .env  PLATFORM_DOMAIN=connex.schule   → multi-school mode; connex.schule itself is the
 *                                           platform page where schools ask for access
 *         LEGACY_HOSTS=connex.infinisync.at → old addresses that keep pointing to the first school
 *         SCHOOL_SLUG / SCHOOL_NAME / SCHOOL_SHORT → the first school (keeps today's data folder)
 *
 * Without PLATFORM_DOMAIN, CONNEX runs for one school exactly as before.
 */
declare(strict_types=1);

define('DATA_ROOT', rtrim((string) config('DATA_DIR', APP_ROOT . '/data'), '/\\'));
const SCHOOL_SLUG_RE = '/^[a-z0-9](?:[a-z0-9-]{0,28}[a-z0-9])?$/';
const SCHOOL_RESERVED = ['www', 'admin', 'api', 'app', 'apps', 'mail', 'smtp', 'ws', 'static', 'cdn', 'platform', 'connex', 'schule', 'support', 'hilfe', 'status', 'test', 'demo', 'dev', 'staging'];

function platform_domain(): string
{
    return strtolower(trim((string) config('PLATFORM_DOMAIN', ''), '. '));
}

function multi_school(): bool
{
    return platform_domain() !== '';
}

/** The first school (from .env) — also the only one without PLATFORM_DOMAIN. */
function school_defaults(): array
{
    return [
        'slug' => strtolower((string) config('SCHOOL_SLUG', 'lbs1-salzburg')),
        'name' => (string) config('SCHOOL_NAME', 'LBS1 Salzburg'),
        'short' => (string) config('SCHOOL_SHORT', 'LBS1'),
        'city' => (string) config('SCHOOL_CITY', 'Salzburg'),
        'status' => 'active',
        'dir' => '',
        'hosts' => strtolower((string) config('LEGACY_HOSTS', '')),
        'untis_server' => strtolower((string) config('UNTIS_SERVER', 'lbs1-salzburg.webuntis.com')),
        'untis_school' => (string) config('UNTIS_SCHOOL', 'lbs1-salzburg'),
        'untis_name' => (string) config('UNTIS_SCHOOL_NAME', 'LBS 1 Salzburg'),
        'me_label' => (string) config('SCHOOL_ME_LABEL', 'MyLBS'),
    ];
}

/** The list of schools (data/platform/platform.sqlite). */
function platform_db(): Database
{
    static $db = null;
    if ($db === null) {
        $dir = DATA_ROOT . '/platform';
        if (!is_dir($dir)) {
            @mkdir($dir, 0770, true);
        }
        $db = new Database($dir . '/platform.sqlite');
        $db->run("CREATE TABLE IF NOT EXISTS schools (
            slug VARCHAR(32) PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            short VARCHAR(32) NOT NULL,
            city VARCHAR(80) NOT NULL DEFAULT '',
            status VARCHAR(12) NOT NULL DEFAULT 'pending',
            dir VARCHAR(120) NOT NULL DEFAULT '',
            hosts VARCHAR(300) NOT NULL DEFAULT '',
            untis_server VARCHAR(120) NOT NULL DEFAULT '',
            untis_school VARCHAR(120) NOT NULL DEFAULT '',
            untis_name VARCHAR(160) NOT NULL DEFAULT '',
            me_label VARCHAR(20) NOT NULL DEFAULT '',
            contact_name VARCHAR(120) NOT NULL DEFAULT '',
            contact_email VARCHAR(190) NOT NULL DEFAULT '',
            contact_role VARCHAR(40) NOT NULL DEFAULT '',
            message TEXT NULL,
            invite_hash VARCHAR(64) NULL,
            invite_until INTEGER NULL,
            created_at INTEGER NOT NULL,
            approved_at INTEGER NULL
        )");
        $db->run("CREATE TABLE IF NOT EXISTS platform_hits (id INTEGER PRIMARY KEY AUTOINCREMENT, k VARCHAR(80) NOT NULL, t INTEGER NOT NULL)");
        // The school this installation was made for keeps its data folder (no moving of anything).
        if (!$db->run('SELECT slug FROM schools LIMIT 1')) {
            $d = school_defaults();
            $db->run(
                'INSERT INTO schools (slug, name, short, city, status, dir, hosts, untis_server, untis_school, untis_name, me_label, created_at, approved_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$d['slug'], $d['name'], $d['short'], $d['city'], 'active', '', $d['hosts'], $d['untis_server'], $d['untis_school'], $d['untis_name'], $d['me_label'], time(), time()]
            );
        }
    }
    return $db;
}

function school_by_slug(string $slug): ?array
{
    return platform_db()->run('SELECT * FROM schools WHERE slug = ?', [strtolower($slug)])[0] ?? null;
}

function schools_active(): array
{
    return platform_db()->run("SELECT * FROM schools WHERE status = 'active' ORDER BY name");
}

/** Data folder of a school. */
function school_data_dir(array $school): string
{
    return $school['dir'] === '' ? DATA_ROOT : DATA_ROOT . '/' . $school['dir'];
}

/** Address of a school (https://lbs1-salzburg.connex.schule). */
function school_url(array $school): string
{
    if (!multi_school()) {
        return '';
    }
    return 'https://' . $school['slug'] . '.' . platform_domain();
}

/** https://… of this school, for links in e-mails and widgets (APP_URL with only one school). */
function app_origin(): string
{
    if (multi_school()) {
        return PLATFORM_MODE ? 'https://' . platform_domain() : school_url($GLOBALS['connex_school']);
    }
    return rtrim((string) config('APP_URL', (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
}

/** Value of the current school (name, short, untis_server …). */
function school(string $key, string $default = ''): string
{
    $s = $GLOBALS['connex_school'] ?? null;
    $v = $s[$key] ?? '';
    return (string) ($v !== '' && $v !== null ? $v : $default);
}

function school_slug(): string
{
    return PLATFORM_MODE ? '_platform' : school('slug', school_defaults()['slug']);
}

/** Admin of the school that runs the platform (approves new schools). */
function platform_admin(): bool
{
    return multi_school() && !PLATFORM_MODE && is_admin()
        && school_slug() === strtolower((string) config('PLATFORM_OWNER_SCHOOL', school_defaults()['slug']));
}

/** Page shown for an address that belongs to no (active) school. */
function school_not_found(string $host): never
{
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    $home = 'https://' . platform_domain() . '/';
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Schule nicht gefunden · CONNEX</title>'
        . '<body style="font-family:system-ui,sans-serif;background:#f7f7f7;color:#1a1a1a;display:grid;place-items:center;min-height:100vh;margin:0;padding:24px;text-align:center">'
        . '<div><h1 style="font-size:28px">Diese Schule gibt es bei CONNEX (noch) nicht</h1>'
        . '<p style="color:#666">' . htmlspecialchars($host, ENT_QUOTES) . ' ist keiner Schule zugeordnet.</p>'
        . '<p><a href="' . htmlspecialchars($home, ENT_QUOTES) . '" style="color:#8f0c2e;font-weight:600">Zu CONNEX – Schule finden oder anmelden</a></p></div></body></html>';
    exit;
}

/* ---------- which school is this request for? ---------- */

$__school = null;
$__platform = false;
if (!multi_school()) {
    $__school = school_defaults();
} elseif (PHP_SAPI === 'cli') {
    // Background jobs: CONNEX_SCHOOL=<slug> php bin/connex-jobs.php
    $__school = school_by_slug((string) (getenv('CONNEX_SCHOOL') ?: school_defaults()['slug']));
    if (!$__school) {
        fwrite(STDERR, "Unbekannte Schule\n");
        exit(1);
    }
} else {
    $host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);
    $pd = platform_domain();
    if ($host === $pd || $host === 'www.' . $pd) {
        $__platform = true;
    } elseif (str_ends_with($host, '.' . $pd)) {
        $slug = substr($host, 0, -strlen('.' . $pd));
        $__school = preg_match(SCHOOL_SLUG_RE, $slug) ? school_by_slug($slug) : null;
        if (!$__school || $__school['status'] !== 'active') {
            school_not_found($host);
        }
    } else {
        // Old addresses (LEGACY_HOSTS) and anything else (health checks on 127.0.0.1): the first school.
        foreach (schools_active() as $s) {
            if ($s['hosts'] !== '' && in_array($host, array_map('trim', explode(',', $s['hosts'])), true)) {
                $__school = $s;
                break;
            }
        }
        $__school ??= school_by_slug(school_defaults()['slug']) ?? school_defaults();
    }
}
define('PLATFORM_MODE', $__platform);
$GLOBALS['connex_school'] = $__school;
define('DATA_DIR', PLATFORM_MODE ? DATA_ROOT . '/platform' : school_data_dir($__school));
if (!is_dir(DATA_DIR)) {
    @mkdir(DATA_DIR, 0770, true);
}
unset($__school, $__platform, $host, $pd, $slug, $s);
