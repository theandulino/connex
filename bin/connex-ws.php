<?php
/**
 * CONNEX Live — tiny WebSocket server (pure PHP, no extensions or packages needed).
 *
 * Browsers connect to wss://<domain>/ws?t=<token> (nginx forwards /ws to 127.0.0.1:WS_PORT).
 * After every change, PHP sends a signed UDP message to 127.0.0.1:WS_NOTIFY_PORT
 * (see live_notify() in web/includes/live.php); this server passes it on:
 *   {"t":"change"}                         → something everyone sees changed
 *   {"t":"user","badges":{…},"msg":{…}}   → something of yours changed (new chat message, …)
 *   {"t":"typing","from":5}                → a friend is typing to you
 * Browsers may send {"t":"typing","to":5,"sig":"…"} (signed by PHP on the chat page).
 *
 * Video calls (Lernhilfe): browsers join with {"t":"call_join","room":3,"peer":"…","name":"…","sig":"…"}
 * and exchange WebRTC offers/answers/ICE candidates through {"t":"call_signal","to":peer,"data":…}.
 * Audio/video then flows directly between the browsers (or via the TURN relay), never through here.
 * This server knows who is in which call: it keeps help_rooms.live_count up to date and deletes a
 * room 10 seconds after the last person left.
 * Browsers without a connection simply keep polling, so nothing breaks if this is down.
 *
 * Run:  php bin/connex-ws.php          (installed as systemd service "connex-ws")
 * Check: curl http://127.0.0.1:8090/health
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

define('APP_ROOT', dirname(__DIR__) . '/web');
require APP_ROOT . '/includes/config.php';
if (!function_exists('e')) {
    function e(mixed $v): string { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); }
}
require APP_ROOT . '/includes/db.php';     // call presence + deleting finished calls
require APP_ROOT . '/includes/tenant.php'; // the list of schools (one service serves all of them)
require APP_ROOT . '/includes/live.php';
require APP_ROOT . '/includes/push.php';   // b64u helpers

/** Database of one school (call presence, live markers). */
function school_db(string $slug): ?Database
{
    static $dbs = [];
    if (!array_key_exists($slug, $dbs)) {
        $s = multi_school() ? school_by_slug($slug) : school_defaults();
        $dbs[$slug] = $s ? new Database(school_data_dir($s) . '/connex.sqlite') : null;
    }
    return $dbs[$slug];
}

/** Schools this service knows about. */
function school_slugs(): array
{
    return multi_school() ? array_map(fn($s) => $s['slug'], schools_active()) : [school_defaults()['slug']];
}

const WS_GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
const MAX_CLIENTS = 900;          // stream_select() handles at most ~1000 sockets
const MAX_PER_USER = 25;
const MAX_FRAME = 32768;          // WebRTC offers can be a few KB
const CALL_MAX = 6;               // people per call (video goes directly between all of them)
const CALL_END_AFTER = 10;        // seconds after the last person left → room is deleted
const PING_EVERY = 25;            // keeps proxies (Cloudflare: 100 s) from closing idle connections
const DEAD_AFTER = 75;
const HANDSHAKE_TIMEOUT = 10;

$port = (int) config('WS_PORT', '8090');
$notifyPort = (int) config('WS_NOTIFY_PORT', '8091');

$server = @stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$server) {
    fwrite(STDERR, "Port $port: $errstr\n");
    exit(1);
}
$udp = @stream_socket_server("udp://127.0.0.1:$notifyPort", $errno, $errstr, STREAM_SERVER_BIND);
if (!$udp) {
    fwrite(STDERR, "UDP-Port $notifyPort: $errstr\n");
    exit(1);
}
stream_set_blocking($server, false);
stream_set_blocking($udp, false);
live_secret();   // fail early if the key can't be read or created
echo date('c') . " CONNEX Live hört auf 127.0.0.1:$port (Signal: UDP $notifyPort)\n";

/** @var array<int, array{sock: resource, buf: string, out: string, ws: bool, uid: int, seen: int, since: int, closing: bool}> */
$clients = [];
$lastPing = time();
/** @var array<int, array{peers: array<string, int>, names: array<string, string>, uids: array<string, int>, end: ?float}> */
$calls = [];

// After a restart, calls that were running get 30 s for their people to reconnect.
// Calls are kept per school: "<school>:<room id>".
foreach (school_slugs() as $slug) {
    try {
        foreach (school_db($slug)?->run('SELECT id FROM help_rooms WHERE live_count > 0') ?? [] as $r) {
            $calls[$slug . ':' . (int) $r['id']] = ['school' => $slug, 'room' => (int) $r['id'], 'peers' => [], 'names' => [], 'uids' => [], 'end' => microtime(true) + 30];
        }
    } catch (Throwable $e) {
        log_line("DB $slug: " . $e->getMessage());
    }
}

function log_line(string $msg): void
{
    echo date('c') . ' ' . $msg . "\n";
}

function frame(string $payload, int $opcode = 1): string
{
    $len = strlen($payload);
    $head = chr(0x80 | $opcode);
    if ($len < 126) {
        $head .= chr($len);
    } elseif ($len < 65536) {
        $head .= chr(126) . pack('n', $len);
    } else {
        $head .= chr(127) . pack('J', $len);
    }
    return $head . $payload;
}

function send(int $id, string $data): void
{
    global $clients;
    if (!isset($clients[$id])) {
        return;
    }
    $clients[$id]['out'] .= $data;
    flush_out($id);
}

function flush_out(int $id): void
{
    global $clients;
    $c = &$clients[$id];
    if ($c['out'] === '') {
        return;
    }
    $n = @fwrite($c['sock'], $c['out']);
    if ($n === false) {
        drop($id);
        return;
    }
    $c['out'] = (string) substr($c['out'], $n);
    if (strlen($c['out']) > 256 * 1024) {
        drop($id);   // client doesn't read
    }
}

function drop(int $id): void
{
    global $clients;
    call_leave($id);
    if (isset($clients[$id])) {
        @fclose($clients[$id]['sock']);
        unset($clients[$id]);
    }
}

function http_reply(int $id, string $status, string $body = ''): void
{
    global $clients;
    send($id, "HTTP/1.1 $status\r\nContent-Type: text/plain\r\nContent-Length: " . strlen($body) . "\r\nConnection: close\r\n\r\n$body");
    if (isset($clients[$id])) {
        $clients[$id]['closing'] = true;
    }
}

function handshake(int $id): void
{
    global $clients;
    $c = &$clients[$id];
    $end = strpos($c['buf'], "\r\n\r\n");
    if ($end === false) {
        if (strlen($c['buf']) > 8192) {
            drop($id);
        }
        return;
    }
    $head = substr($c['buf'], 0, $end);
    $c['buf'] = (string) substr($c['buf'], $end + 4);
    $lines = explode("\r\n", $head);
    if (!preg_match('~^GET (\S+) HTTP/1\.1$~', array_shift($lines), $m)) {
        http_reply($id, '400 Bad Request');
        return;
    }
    $h = [];
    foreach ($lines as $line) {
        if (str_contains($line, ':')) {
            [$k, $v] = explode(':', $line, 2);
            $h[strtolower(trim($k))] = trim($v);
        }
    }
    $path = (string) parse_url($m[1], PHP_URL_PATH);
    if ($path === '/health') {
        http_reply($id, '200 OK', 'ok ' . count(array_filter($clients, fn($x) => $x['ws'])) . "\n");
        return;
    }
    parse_str((string) parse_url($m[1], PHP_URL_QUERY), $q);
    $wsKey = $h['sec-websocket-key'] ?? '';
    if (!str_ends_with($path, '/ws') || strtolower($h['upgrade'] ?? '') !== 'websocket' || strlen(base64_decode($wsKey, true) ?: '') !== 16) {
        http_reply($id, '400 Bad Request');
        return;
    }
    // Same-site pages only (cross-site pages could not get a token anyway).
    $origin = (string) parse_url($h['origin'] ?? '', PHP_URL_HOST);
    $host = strtolower(explode(':', $h['x-forwarded-host'] ?? ($h['host'] ?? ''))[0]);
    if ($origin !== '' && strtolower($origin) !== $host) {
        http_reply($id, '403 Forbidden');
        return;
    }
    $who = live_token_user(is_string($q['t'] ?? null) ? $q['t'] : '');
    if ($who === null) {
        http_reply($id, '403 Forbidden');
        return;
    }
    [$school, $uid] = $who;
    $key = $school . ':' . $uid;   // user ids repeat between schools — always with the school
    if (count(array_filter($clients, fn($x) => $x['ws'] && $x['key'] === $key)) >= MAX_PER_USER) {
        http_reply($id, '429 Too Many Requests');
        return;
    }
    $accept = base64_encode(sha1($wsKey . WS_GUID, true));
    send($id, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n");
    if (isset($clients[$id])) {
        $clients[$id]['ws'] = true;
        $clients[$id]['uid'] = $uid;
        $clients[$id]['school'] = $school;
        $clients[$id]['key'] = $key;
        send($id, frame('{"t":"hello","n":' . online() . '}'));
    }
}

/** Reads client frames: pings, pongs, close. Clients don't need to send anything else. */
function read_frames(int $id): void
{
    global $clients;
    while (isset($clients[$id]) && strlen($clients[$id]['buf']) >= 2) {
        $buf = $clients[$id]['buf'];
        $b1 = ord($buf[0]);
        $b2 = ord($buf[1]);
        $op = $b1 & 0x0f;
        $len = $b2 & 0x7f;
        $off = 2;
        if (!($b2 & 0x80)) {
            drop($id);   // browsers must mask their frames
            return;
        }
        if ($len === 126) {
            if (strlen($buf) < 4) {
                return;
            }
            $len = unpack('n', substr($buf, 2, 2))[1];
            $off = 4;
        } elseif ($len === 127) {
            drop($id);
            return;
        }
        if ($len > MAX_FRAME) {
            drop($id);
            return;
        }
        if (strlen($buf) < $off + 4 + $len) {
            return;
        }
        $mask = substr($buf, $off, 4);
        $payload = substr($buf, $off + 4, $len);
        $payload = $payload ^ substr(str_repeat($mask, intdiv($len, 4) + 1), 0, $len);
        $clients[$id]['buf'] = (string) substr($buf, $off + 4 + $len);
        $clients[$id]['seen'] = time();
        if ($op === 0x8) {          // close
            send($id, frame(substr($payload, 0, 2), 0x8));
            if (isset($clients[$id])) {
                $clients[$id]['closing'] = true;
            }
            return;
        }
        if ($op === 0x9) {          // ping → pong
            send($id, frame($payload, 0xA));
        }
        if ($op === 0x1) {
            client_message($id, $payload);
        }
        // 0xA pong: just counts as "alive"
    }
}

/** Messages from browsers: only "typing", and only with PHP's signature (= the two are friends). */
function client_message(int $id, string $json): void
{
    global $clients;
    $m = json_decode($json, true);
    if (!is_array($m) || !isset($clients[$id])) {
        return;
    }
    switch ($m['t'] ?? '') {
        case 'call_join':
            call_join($id, $m);
            return;
        case 'call_leave':
            call_leave($id);
            return;
        case 'call_signal':
        case 'call_meta':
            call_relay($id, $m);
            return;
        case 'typing':
            break;
        default:
            return;
    }
    if (strlen($json) > 512) {
        return;
    }
    $from = $clients[$id]['uid'];
    $school = $clients[$id]['school'];
    $to = (int) ($m['to'] ?? 0);
    if ($to <= 0 || !is_string($m['sig'] ?? null) || !hash_equals(live_typing_sig($from, $to, $school), $m['sig'])) {
        return;
    }
    if (($clients[$id]['typing_at'] ?? 0) > microtime(true) - 1.5) {
        return;   // at most one notice per 1.5 s
    }
    $clients[$id]['typing_at'] = microtime(true);
    $frame = frame('{"t":"typing","from":' . $from . '}');
    $toKey = $school . ':' . $to;
    foreach ($clients as $cid => $c) {
        if ($c['ws'] && $c['key'] === $toKey) {
            send($cid, $frame);
        }
    }
}

/** Signed message from PHP: "<time>|<base64url JSON {all, users: {id: data}}>|<sig>". */
function notify(string $msg): void
{
    global $clients;
    $parts = explode('|', trim($msg));
    if (count($parts) !== 3 || abs(time() - (int) $parts[0]) > 60) {
        return;
    }
    $body = $parts[0] . '|' . $parts[1];
    $good = substr(hash_hmac('sha256', 'notify|' . $body, live_secret()), 0, 32);
    if (!hash_equals($good, $parts[2])) {
        return;
    }
    $data = json_decode(b64u_decode($parts[1]), true);
    if (!is_array($data)) {
        return;
    }
    $n = online();
    $school = is_string($data['school'] ?? null) ? $data['school'] : school_defaults()['slug'];
    $userFrames = [];
    foreach ((array) ($data['users'] ?? []) as $uid => $payload) {
        $userFrames[$school . ':' . (int) $uid] = frame((string) json_encode(['t' => 'user', 'n' => $n] + (array) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $change = !empty($data['all'])
        ? frame((string) json_encode(['t' => 'change', 'n' => $n, 'topics' => array_values((array) ($data['topics'] ?? ['*'])), 'patch' => $data['patch'] ?? null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
        : null;
    foreach ($clients as $id => $c) {
        if (!$c['ws'] || $c['closing'] || $c['school'] !== $school) {
            continue;
        }
        if (isset($userFrames[$c['key']])) {
            send($id, $userFrames[$c['key']]);   // implies "change" for this user
        } elseif ($change !== null) {
            send($id, $change);
        }
    }
}

/** Number of open connections — browsers stretch their reload interval when many are online. */
function online(): int
{
    global $clients;
    return count(array_filter($clients, fn($c) => $c['ws']));
}

function broadcast(string $json, string $school): void
{
    global $clients;
    $f = frame($json);
    foreach ($clients as $id => $c) {
        if ($c['ws'] && !$c['closing'] && $c['school'] === $school) {
            send($id, $f);
        }
    }
}

/** Tells everyone at that school that the list of calls changed (feed sidebar, Lernhilfe page). */
function calls_changed(string $school): void
{
    try {
        $rev = bin2hex(random_bytes(8));
        $db = school_db($school);
        if ($db) {
            $db->run('UPDATE live_revs SET rev = ? WHERE scope = ?', [$rev, 'all']);
            if (!$db->changes()) {
                $db->run('INSERT INTO live_revs (scope, rev) VALUES (?, ?)', ['all', $rev]);
            }
        }
    } catch (Throwable) {
    }
    broadcast((string) json_encode(['t' => 'change', 'n' => online(), 'topics' => ['help'], 'patch' => null]), $school);
}

function call_save(string $call): void
{
    global $calls;
    $c = $calls[$call] ?? null;
    if (!$c) {
        return;
    }
    $count = count($c['peers']);
    try {
        $db = school_db($c['school']);
        if ($count > 0) {
            $db?->run('UPDATE help_rooms SET live_count = ?, live_since = COALESCE(live_since, ?) WHERE id = ?', [$count, time(), $c['room']]);
        } else {
            $db?->run('UPDATE help_rooms SET live_count = 0 WHERE id = ?', [$c['room']]);
        }
    } catch (Throwable $e) {
        log_line('DB: ' . $e->getMessage());
    }
}

function call_send(string $room, string $peer, array $msg): void
{
    global $calls;
    $cid = $calls[$room]['peers'][$peer] ?? null;
    if ($cid !== null) {
        send($cid, frame((string) json_encode($msg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)));
    }
}

function call_join(int $id, array $m): void
{
    global $clients, $calls;
    $uid = $clients[$id]['uid'];
    $school = $clients[$id]['school'];
    $roomId = (int) ($m['room'] ?? 0);
    $peer = (string) ($m['peer'] ?? '');
    $name = mb_substr((string) ($m['name'] ?? ''), 0, 80);
    if ($roomId <= 0 || !preg_match('/^[A-Za-z0-9-]{8,64}$/', $peer) || !is_string($m['sig'] ?? null)
        || !hash_equals(live_call_sig($uid, $roomId, $name, $school), $m['sig'])) {
        send($id, frame('{"t":"call_error","error":"Kein Zugang zu diesem Call."}'));
        return;
    }
    call_leave($id);   // one call per connection
    $room = $school . ':' . $roomId;
    $calls[$room] ??= ['school' => $school, 'room' => $roomId, 'peers' => [], 'names' => [], 'uids' => [], 'end' => null];
    $c = &$calls[$room];
    if (isset($c['uids'][$peer]) && $c['uids'][$peer] !== $uid) {
        send($id, frame('{"t":"call_error","error":"Kein Zugang zu diesem Call."}'));
        return;
    }
    $rejoin = isset($c['peers'][$peer]);
    if (!$rejoin && count($c['peers']) >= CALL_MAX) {
        send($id, frame('{"t":"call_error","error":"Der Call ist voll (höchstens ' . CALL_MAX . ' Personen)."}'));
        return;
    }
    $c['peers'][$peer] = $id;
    $c['names'][$peer] = $name;
    $c['uids'][$peer] = $uid;
    $c['end'] = null;
    $clients[$id]['call'] = [$room, $peer];
    $others = [];
    foreach ($c['peers'] as $p => $cid) {
        if ($p !== $peer) {
            $others[] = ['id' => $p, 'name' => $c['names'][$p], 'uid' => $c['uids'][$p]];
            call_send($room, $p, ['t' => 'call_peer_join', 'id' => $peer, 'name' => $name, 'uid' => $uid]);
        }
    }
    send($id, frame((string) json_encode(['t' => 'call_peers', 'room' => $roomId, 'self' => $peer, 'peers' => $others], JSON_UNESCAPED_UNICODE)));
    unset($c);
    if (!$rejoin) {
        call_save($room);
        calls_changed($school);
    }
}

function call_leave(int $id): void
{
    global $clients, $calls;
    if (!isset($clients[$id])) {
        return;
    }
    [$room, $peer] = $clients[$id]['call'] ?? ['', ''];
    if ($room === '' || !isset($calls[$room])) {
        return;
    }
    $clients[$id]['call'] = null;
    if (($calls[$room]['peers'][$peer] ?? null) !== $id) {
        return;   // this peer already reconnected on another connection
    }
    unset($calls[$room]['peers'][$peer], $calls[$room]['names'][$peer], $calls[$room]['uids'][$peer]);
    foreach (array_keys($calls[$room]['peers']) as $p) {
        call_send($room, $p, ['t' => 'call_peer_leave', 'id' => $peer]);
    }
    if (!$calls[$room]['peers']) {
        $calls[$room]['end'] = microtime(true) + CALL_END_AFTER;   // short grace time for reloads
    }
    call_save($room);
    calls_changed($calls[$room]['school']);
}

/** Passes WebRTC offers/answers/candidates (and mute state) to one or all others in the same call. */
function call_relay(int $id, array $m): void
{
    global $clients, $calls;
    [$room, $peer] = $clients[$id]['call'] ?? ['', ''];
    if ($room === '' || ($calls[$room]['peers'][$peer] ?? null) !== $id) {
        return;
    }
    $out = ['t' => $m['t'], 'from' => $peer, 'data' => $m['data'] ?? null];
    if ($m['t'] === 'call_signal') {
        $to = (string) ($m['to'] ?? '');
        if (isset($calls[$room]['peers'][$to])) {
            call_send($room, $to, $out);
        }
        return;
    }
    foreach (array_keys($calls[$room]['peers']) as $p) {
        if ($p !== $peer) {
            call_send($room, $p, $out);
        }
    }
}

/** Calls nobody came back to: delete the room. */
function calls_tick(): void
{
    global $calls;
    $now = microtime(true);
    foreach ($calls as $room => $c) {
        if (!$c['peers'] && $c['end'] !== null && $c['end'] <= $now) {
            unset($calls[$room]);
            try {
                school_db($c['school'])?->run('DELETE FROM help_rooms WHERE id = ? AND live_count = 0', [$c['room']]);
            } catch (Throwable $e) {
                log_line('DB: ' . $e->getMessage());
            }
            log_line("Call $room beendet – Raum gelöscht");
            calls_changed($c['school']);
        }
    }
}

pcntl_signals();
function pcntl_signals(): void
{
    if (function_exists('pcntl_async_signals')) {
        pcntl_async_signals(true);
        $stop = function () {
            global $clients;
            foreach (array_keys($clients) as $id) {
                send($id, frame(pack('n', 1001), 0x8));   // "going away" → browsers reconnect
                drop($id);
            }
            log_line('beendet');
            exit(0);
        };
        pcntl_signal(SIGTERM, $stop);
        pcntl_signal(SIGINT, $stop);
    }
}

while (true) {
    $read = [$server, $udp];
    $write = [];
    foreach ($clients as $c) {
        $read[] = $c['sock'];
        if ($c['out'] !== '') {
            $write[] = $c['sock'];
        }
    }
    $except = null;
    $n = @stream_select($read, $write, $except, 1);
    if ($n === false) {
        usleep(100000);
        continue;
    }
    $now = time();

    foreach ($write as $sock) {
        $id = (int) $sock;
        if (isset($clients[$id])) {
            flush_out($id);
        }
    }

    foreach ($read as $sock) {
        if ($sock === $server) {
            $conn = @stream_socket_accept($server, 0);
            if (!$conn) {
                continue;
            }
            if (count($clients) >= MAX_CLIENTS) {
                @fwrite($conn, "HTTP/1.1 503 Service Unavailable\r\nContent-Length: 0\r\nConnection: close\r\n\r\n");
                @fclose($conn);
                continue;
            }
            stream_set_blocking($conn, false);
            $clients[(int) $conn] = ['sock' => $conn, 'buf' => '', 'out' => '', 'ws' => false, 'uid' => 0, 'school' => '', 'key' => '', 'seen' => $now, 'since' => $now, 'closing' => false, 'call' => null];
            continue;
        }
        if ($sock === $udp) {
            $msg = @stream_socket_recvfrom($udp, 65535);   // a group message carries one copy per member
            if (is_string($msg) && $msg !== '') {
                notify($msg);
            }
            continue;
        }
        $id = (int) $sock;
        if (!isset($clients[$id])) {
            continue;
        }
        $data = @fread($sock, 16384);
        if ($data === false || ($data === '' && feof($sock))) {
            drop($id);
            continue;
        }
        $clients[$id]['buf'] .= $data;
        if ($clients[$id]['ws']) {
            read_frames($id);
        } else {
            handshake($id);
        }
    }

    calls_tick();

    // Close finished connections, time out silent ones, keep the rest alive.
    $ping = $now - $lastPing >= PING_EVERY;
    foreach ($clients as $id => $c) {
        if ($c['closing'] && $c['out'] === '') {
            drop($id);
        } elseif (!$c['ws'] && $now - $c['since'] > HANDSHAKE_TIMEOUT) {
            drop($id);
        } elseif ($c['ws'] && $now - $c['seen'] > DEAD_AFTER) {
            drop($id);
        } elseif ($ping && $c['ws']) {
            send($id, frame('', 0x9));
        }
    }
    if ($ping) {
        $lastPing = $now;
    }
}
