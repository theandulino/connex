<?php
/**
 * Web Push notifications (RFC 8030 / 8291 / 8292) — no library needed, only PHP's openssl.
 *
 * - The server's VAPID key pair is created on first use in DATA_DIR/vapid.json.
 * - Browsers subscribe in Einstellungen → Benachrichtigungen; subscriptions live in push_subs.
 * - Content is encrypted for the device (aes128gcm), so the push services of
 *   Google, Apple, Mozilla or Microsoft only ever relay ciphertext.
 * - Notifications are queued during a request (push_queue) and sent after the
 *   response went out (push_flush, called from live_after_post), so nobody waits.
 */
declare(strict_types=1);

const PUSH_TYPES = [
    'chat' => 'Neue Nachrichten',
    'friends' => 'Freundschaftsanfragen',
    'comments' => 'Kommentare zu deinen Beiträgen',
    'likes' => 'Likes für deine Beiträge',
    'news' => 'Ankündigungen der Schule',
    'termine' => 'Termine, Hausaufgaben & Erinnerungen',
    'timetable' => 'Stundenplan-Änderungen (Entfall, Vertretung, Raum)',
    'grades' => 'Neue Bewertungen (Noten)',
    'admin' => 'Nur Admins: neue Meldungen, fehlgeschlagene Updates und Backups',
];

/** Only real push services may be contacted (no requests to arbitrary addresses). */
const PUSH_HOSTS = ['fcm.googleapis.com', 'android.googleapis.com', 'push.services.mozilla.com', 'push.apple.com', 'notify.windows.com'];

function b64u(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64u_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

function push_endpoint_ok(string $url): bool
{
    $p = parse_url($url);
    if (!$p || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['port']) || isset($p['user']) || strlen($url) > 600) {
        return false;
    }
    $host = strtolower($p['host']);
    foreach (PUSH_HOSTS as $h) {
        if ($host === $h || str_ends_with($host, '.' . $h)) {
            return true;
        }
    }
    return false;
}

/* ---------- keys ---------- */

/** Raw P-256 public point (65 bytes) → PEM, so openssl can use it. */
function push_public_pem(string $raw): string
{
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/** Raw P-256 private scalar + public point → PEM (used for the RFC test vector). */
function push_private_pem(string $d, string $pub): string
{
    $der = hex2bin('30770201010420') . $d . hex2bin('a00a06082a8648ce3d030107a144034200') . $pub;
    return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
}

/** @return array{0: OpenSSLAsymmetricKey, 1: string} key + raw public point */
function push_new_keypair(): array
{
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$key) {
        throw new RuntimeException('openssl kann keine EC-Schlüssel erzeugen.');
    }
    return [$key, push_raw_public($key)];
}

function push_raw_public(OpenSSLAsymmetricKey $key): string
{
    $ec = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
}

/** The server's VAPID keys: ['public' => base64url raw point, 'pem' => private key]. */
function push_vapid(): array
{
    static $v = null;
    if ($v !== null) {
        return $v;
    }
    $file = DATA_DIR . '/vapid.json';
    if (!is_file($file)) {
        [$key, $pub] = push_new_keypair();
        openssl_pkey_export($key, $pem);
        $fp = @fopen($file, 'x');   // only one process may create it
        if ($fp) {
            fwrite($fp, (string) json_encode(['public' => b64u($pub), 'pem' => $pem]));
            fclose($fp);
            @chmod($file, 0600);
        }
    }
    $v = json_decode((string) @file_get_contents($file), true);
    if (!is_array($v) || empty($v['public']) || empty($v['pem'])) {
        throw new RuntimeException('vapid.json fehlt oder ist kaputt.');
    }
    return $v;
}

/** Public key for the browser ('' if keys can't be created — push is then simply unavailable). */
function push_public_key(): string
{
    try {
        return push_vapid()['public'];
    } catch (Throwable) {
        return '';
    }
}

/* ---------- VAPID signature (RFC 8292) ---------- */

/** openssl gives DER (SEQUENCE of two INTEGERs); JWT wants raw r||s (64 bytes). */
function push_der_to_raw(string $der): string
{
    $pos = 2;
    if (ord($der[1]) & 0x80) {
        $pos += ord($der[1]) & 0x7f;
    }
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        if (ord($der[$pos]) !== 0x02) {
            throw new RuntimeException('Ungültige Signatur.');
        }
        $len = ord($der[$pos + 1]);
        $int = ltrim(substr($der, $pos + 2, $len), "\0");
        $out .= str_pad($int, 32, "\0", STR_PAD_LEFT);
        $pos += 2 + $len;
    }
    return $out;
}

function push_vapid_header(string $endpoint): string
{
    static $cache = [];
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'];
    if (!isset($cache[$aud])) {
        $sub = (string) config('APP_URL', '');
        if (!preg_match('~^https://~', $sub)) {
            $sub = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'connex.local');
        }
        $input = b64u('{"typ":"JWT","alg":"ES256"}') . '.' . b64u((string) json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
        openssl_sign($input, $der, openssl_pkey_get_private(push_vapid()['pem']), OPENSSL_ALGO_SHA256);
        $cache[$aud] = 'vapid t=' . $input . '.' . b64u(push_der_to_raw($der)) . ', k=' . push_public_key();
    }
    return $cache[$aud];
}

/* ---------- payload encryption (RFC 8291, aes128gcm) ---------- */

/**
 * Encrypts $plaintext for one browser. $senderPem/$salt only for tests (RFC 8291 appendix A).
 */
function push_encrypt(string $plaintext, string $uaPublic, string $authSecret, ?string $senderPem = null, ?string $salt = null): string
{
    if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($authSecret) !== 16) {
        throw new RuntimeException('Ungültige Schlüssel des Geräts.');
    }
    if ($senderPem !== null) {
        $sender = openssl_pkey_get_private($senderPem);
        $asPublic = push_raw_public($sender);
    } else {
        [$sender, $asPublic] = push_new_keypair();
    }
    $salt ??= random_bytes(16);
    $shared = openssl_pkey_derive(openssl_pkey_get_public(push_public_pem($uaPublic)), $sender);
    if ($shared === false) {
        throw new RuntimeException('Schlüsselaustausch fehlgeschlagen.');
    }
    $prkKey = hash_hmac('sha256', $shared, $authSecret, true);
    $ikm = hash_hmac('sha256', "WebPush: info\0" . $uaPublic . $asPublic . "\x01", $prkKey, true);
    $prk = hash_hmac('sha256', $ikm, $salt, true);
    $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
    $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
    $cipher = openssl_encrypt($plaintext . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Verschlüsselung fehlgeschlagen.');
    }
    return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
}

/* ---------- subscriptions ---------- */

function push_subscribe(int $userId, string $endpoint, string $p256dh, string $auth, string $ua = ''): void
{
    if (!push_endpoint_ok($endpoint) || strlen(b64u_decode($p256dh)) !== 65 || strlen(b64u_decode($auth)) !== 16) {
        throw new RuntimeException('Dieses Gerät meldet ungültige Push-Daten.');
    }
    $hash = sha1($endpoint);
    q_exec('DELETE FROM push_subs WHERE endpoint_hash = ?', [$hash]);   // device may switch accounts
    if ((int) q_val('SELECT COUNT(*) FROM push_subs WHERE user_id = ?', [$userId]) >= 10) {
        q_exec('DELETE FROM push_subs WHERE id = (SELECT id FROM (SELECT id FROM push_subs WHERE user_id = ? ORDER BY last_used, id LIMIT 1) x)', [$userId]);
    }
    q_exec('INSERT INTO push_subs (user_id, endpoint_hash, endpoint, p256dh, auth, ua, created_at, last_used) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
        [$userId, $hash, $endpoint, $p256dh, $auth, str_cut($ua, 119), time(), time()]);
}

function push_unsubscribe(int $userId, string $endpoint): void
{
    q_exec('DELETE FROM push_subs WHERE endpoint_hash = ? AND user_id = ?', [sha1($endpoint), $userId]);
}

/* ---------- sending ---------- */

/**
 * Queues a notification for users (sent after the response, see push_flush()).
 * $msg: title, body, url, tag (same tag replaces an older notification), urgency.
 */
function push_queue(array $userIds, string $type, array $msg): void
{
    foreach (array_unique(array_map('intval', $userIds)) as $uid) {
        if ($uid > 0) {
            $GLOBALS['__push'][] = [$uid, $type, $msg];
        }
    }
}

/** Sends all queued notifications. Returns the number of devices reached. */
function push_flush(): int
{
    $queue = $GLOBALS['__push'] ?? [];
    $GLOBALS['__push'] = [];
    if (!$queue) {
        return 0;
    }
    $userIds = array_values(array_unique(array_column($queue, 0)));
    $in = implode(',', array_fill(0, count($userIds), '?'));
    $users = array_column(q_all("SELECT id, push_off, banned FROM users WHERE id IN ($in)", $userIds), null, 'id');
    $subs = [];
    foreach (q_all("SELECT * FROM push_subs WHERE user_id IN ($in)", $userIds) as $s) {
        $subs[(int) $s['user_id']][] = $s;
    }
    $jobs = [];
    foreach ($queue as [$uid, $type, $msg]) {
        $u = $users[$uid] ?? null;
        if (!$u || (int) $u['banned'] || in_array($type, explode(',', (string) $u['push_off']), true)) {
            continue;
        }
        $payload = (string) json_encode([
            'title' => str_cut((string) ($msg['title'] ?? 'CONNEX'), 80),
            'body' => str_cut((string) ($msg['body'] ?? ''), 180),
            'url' => (string) ($msg['url'] ?? '/home/'),
            'tag' => (string) ($msg['tag'] ?? $type),
            'type' => $type,
            'badge' => $msg['badge'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        foreach ($subs[$uid] ?? [] as $s) {
            $jobs[] = ['sub' => $s, 'payload' => $payload, 'urgency' => $msg['urgency'] ?? 'normal', 'topic' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($msg['tag'] ?? '')), 0, 32)];
        }
    }
    return $jobs ? push_send_all($jobs) : 0;
}

/** @param list<array{sub: array, payload: string, urgency: string, topic: string}> $jobs */
function push_send_all(array $jobs): int
{
    $requests = [];
    foreach ($jobs as $i => $job) {
        $s = $job['sub'];
        if (!push_endpoint_ok($s['endpoint'])) {
            continue;
        }
        try {
            $body = push_encrypt($job['payload'], b64u_decode($s['p256dh']), b64u_decode($s['auth']));
            $headers = [
                'Authorization: ' . push_vapid_header($s['endpoint']),
                'Content-Encoding: aes128gcm',
                'Content-Type: application/octet-stream',
                'TTL: 86400',
                'Urgency: ' . (in_array($job['urgency'], ['very-low', 'low', 'normal', 'high'], true) ? $job['urgency'] : 'normal'),
            ];
            if ($job['topic'] !== '') {
                $headers[] = 'Topic: ' . $job['topic'];
            }
            $requests[$i] = [$s, $body, $headers];
        } catch (Throwable) {
            // broken subscription keys → skip
        }
    }
    $ok = 0;
    $gone = [];
    $used = [];
    foreach (push_http($requests) as $i => $status) {
        $s = $requests[$i][0];
        if ($status >= 200 && $status < 300) {
            $ok++;
            $used[] = (int) $s['id'];
        } elseif ($status === 404 || $status === 410 || $status === 403) {
            $gone[] = (int) $s['id'];   // device unsubscribed or key no longer valid
        }
    }
    foreach ($gone as $id) {
        q_exec('DELETE FROM push_subs WHERE id = ?', [$id]);
    }
    if ($used) {
        q_exec('UPDATE push_subs SET last_used = ? WHERE id IN (' . implode(',', $used) . ')', [time()]);
    }
    return $ok;
}

/** POSTs in parallel (curl, 50 at a time) or one after another (streams). Returns [index => HTTP status]. */
function push_http(array $requests): array
{
    $result = [];
    if (function_exists('curl_multi_init')) {
        // 50 at a time: an announcement to 300+ devices doesn't open hundreds of connections at once.
        foreach (array_chunk($requests, 50, true) as $batch) {
            $result += push_http_batch($batch);
        }
        return $result;
    }
    foreach ($requests as $i => [$s, $body, $headers]) {
        $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $headers) . "\r\n", 'content' => $body, 'timeout' => 10, 'ignore_errors' => true, 'follow_location' => 0]]);
        @file_get_contents($s['endpoint'], false, $ctx);
        $h = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $result[$i] = preg_match('~^HTTP/\S+\s+(\d{3})~', (string) ($h[0] ?? ''), $m) ? (int) $m[1] : 0;
    }
    return $result;
}

/** One parallel batch with curl_multi. Returns [index => HTTP status]. */
function push_http_batch(array $requests): array
{
    $result = [];
    $mh = curl_multi_init();
    $handles = [];
    foreach ($requests as $i => [$s, $body, $headers]) {
        $ch = curl_init($s['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        curl_multi_add_handle($mh, $ch);
        $handles[$i] = $ch;
    }
    do {
        $status = curl_multi_exec($mh, $running);
        if ($running) {
            curl_multi_select($mh, 1.0);
        }
    } while ($running && $status === CURLM_OK);
    foreach ($handles as $i => $ch) {
        $result[$i] = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_multi_remove_handle($mh, $ch);
    }
    curl_multi_close($mh);
    return $result;
}
