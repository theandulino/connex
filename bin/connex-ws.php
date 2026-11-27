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
define('DATA_DIR', rtrim((string) config('DATA_DIR', APP_ROOT . '/data'), '/\\'));
require APP_ROOT . '/includes/live.php';
require APP_ROOT . '/includes/push.php';   // b64u helpers

const WS_GUID = '258EAFA5-E914-47DA-95CA-C5AB0DC85B11';
const MAX_CLIENTS = 900;          // stream_select() handles at most ~1000 sockets
const MAX_PER_USER = 25;
const MAX_FRAME = 8192;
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
    $key = $h['sec-websocket-key'] ?? '';
    if (!str_ends_with($path, '/ws') || strtolower($h['upgrade'] ?? '') !== 'websocket' || strlen(base64_decode($key, true) ?: '') !== 16) {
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
    $uid = live_token_user(is_string($q['t'] ?? null) ? $q['t'] : '');
    if ($uid === null) {
        http_reply($id, '403 Forbidden');
        return;
    }
    if (count(array_filter($clients, fn($x) => $x['ws'] && $x['uid'] === $uid)) >= MAX_PER_USER) {
        http_reply($id, '429 Too Many Requests');
        return;
    }
    $accept = base64_encode(sha1($key . WS_GUID, true));
    send($id, "HTTP/1.1 101 Switching Protocols\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Accept: $accept\r\n\r\n");
    if (isset($clients[$id])) {
        $clients[$id]['ws'] = true;
        $clients[$id]['uid'] = $uid;
        send($id, frame('{"t":"hello"}'));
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
        if ($op === 0x1 && strlen($payload) <= 512) {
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
    if (!is_array($m) || ($m['t'] ?? '') !== 'typing' || !isset($clients[$id])) {
        return;
    }
    $from = $clients[$id]['uid'];
    $to = (int) ($m['to'] ?? 0);
    if ($to <= 0 || !is_string($m['sig'] ?? null) || !hash_equals(live_typing_sig($from, $to), $m['sig'])) {
        return;
    }
    if (($clients[$id]['typing_at'] ?? 0) > microtime(true) - 1.5) {
        return;   // at most one notice per 1.5 s
    }
    $clients[$id]['typing_at'] = microtime(true);
    $frame = frame('{"t":"typing","from":' . $from . '}');
    foreach ($clients as $cid => $c) {
        if ($c['ws'] && $c['uid'] === $to) {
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
    $userFrames = [];
    foreach ((array) ($data['users'] ?? []) as $uid => $payload) {
        $userFrames[(int) $uid] = frame((string) json_encode(['t' => 'user'] + (array) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
    $change = !empty($data['all']) ? frame('{"t":"change"}') : null;
    foreach ($clients as $id => $c) {
        if (!$c['ws'] || $c['closing']) {
            continue;
        }
        if (isset($userFrames[$c['uid']])) {
            send($id, $userFrames[$c['uid']]);   // implies "change" for this user
        } elseif ($change !== null) {
            send($id, $change);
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
    $n = @stream_select($read, $write, $except, 5);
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
            $clients[(int) $conn] = ['sock' => $conn, 'buf' => '', 'out' => '', 'ws' => false, 'uid' => 0, 'seen' => $now, 'since' => $now, 'closing' => false];
            continue;
        }
        if ($sock === $udp) {
            $msg = @stream_socket_recvfrom($udp, 2048);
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
