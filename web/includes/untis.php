<?php
/**
 * WebUntis timetable — two ways, both without a WebUntis password:
 *
 *  1. Public class timetable (guest access): the student picks school + class and CONNEX
 *     loads the timetable that WebUntis shows to anonymous visitors. Preset: LBS 1 Salzburg.
 *  2. Personal iCal link (Profil → Freigaben), for schools without guest access.
 *
 * Lessons are cached per user in `untis_events`; public class data is additionally cached
 * per class in DATA_DIR/cache, so classmates share one download.
 */
declare(strict_types=1);

const UNTIS_MAX_BYTES = 3 * 1024 * 1024;
const UNTIS_REFRESH_AFTER = 30 * 60;   // refresh automatically when older than 30 minutes
const UNTIS_KEEP_PAST_DAYS = 7;
const UNTIS_KEEP_FUTURE_DAYS = 42;
const UNTIS_PUBLIC_WEEKS = [-1, 0, 1, 2, 3, 4, 5];   // weeks loaded from the public timetable
const UNTIS_CLASS_LIST_TTL = 12 * 3600;
const UNTIS_CLASS_DATA_TTL = 20 * 60;

/** Is this user connected to WebUntis in any way? */
function untis_connected(array $user): bool
{
    return !empty($user['untis_class_id']) || !empty($user['untis_ical']);
}

/** The school preset for this CONNEX installation (changeable in .env). */
function untis_default_school(): array
{
    return [
        'server' => strtolower((string) config('UNTIS_SERVER', 'lbs1-salzburg.webuntis.com')),
        'school' => (string) config('UNTIS_SCHOOL', 'lbs1-salzburg'),
        'name' => (string) config('UNTIS_SCHOOL_NAME', 'LBS 1 Salzburg'),
    ];
}

function untis_dev_hosts(): array
{
    return array_filter(array_map('trim', explode(',', strtolower((string) config('UNTIS_DEV_HOSTS', '')))));
}

/** Only real WebUntis servers (or dev hosts from UNTIS_DEV_HOSTS) may be contacted. */
function untis_server_ok(string $server): bool
{
    $server = strtolower($server);
    if (in_array(explode(':', $server)[0], untis_dev_hosts(), true)) {
        return (bool) preg_match('/^[a-z0-9.\-]+(:\d{2,5})?$/', $server);
    }
    return (bool) preg_match('/^([a-z0-9-]+\.)*webuntis\.com$/', $server);
}

function untis_school_ok(string $school): bool
{
    return (bool) preg_match('/^[A-Za-z0-9 _.+\-]{1,100}$/', $school);
}

function untis_base(string $server): string
{
    $server = strtolower($server);
    return (in_array(explode(':', $server)[0], untis_dev_hosts(), true) ? 'http://' : 'https://') . $server;
}

/**
 * Normalises a pasted iCal link. Returns the https URL, or null if it is not a WebUntis link.
 * Only *.webuntis.com is allowed, so the server can't be used to fetch arbitrary addresses.
 */
function untis_url(string $input): ?string
{
    $url = trim($input);
    if ($url === '') {
        return null;
    }
    $url = preg_replace('~^webcals?://~i', 'https://', $url) ?? $url;
    $p = parse_url($url);
    if (!$p || empty($p['host']) || isset($p['user']) || isset($p['pass']) || strlen($url) > 600) {
        return null;
    }
    $host = strtolower($p['host']);
    $scheme = strtolower($p['scheme'] ?? '');
    $isUntis = $host === 'webuntis.com' || str_ends_with($host, '.webuntis.com');
    if ($isUntis && $scheme === 'https' && !isset($p['port'])) {
        return 'https://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    }
    // Local development only (UNTIS_DEV_HOSTS in .env), e.g. a test server.
    if (in_array($host, untis_dev_hosts(), true) && in_array($scheme, ['http', 'https'], true)) {
        return $url;
    }
    return null;
}

/**
 * One HTTP request to WebUntis (no redirects followed). Returns [status, body, headers, cookies].
 * Throws RuntimeException with a message people understand when the server can't be reached.
 */
function untis_request(string $url, string $cookie = '', ?string $json = null): array
{
    $p = parse_url($url);
    $host = ($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '');
    if (!$p || !in_array($p['scheme'] ?? '', ['http', 'https'], true) || !untis_server_ok($host)
        || (($p['scheme'] ?? '') === 'http' && !in_array(strtolower($p['host'] ?? ''), untis_dev_hosts(), true))) {
        throw new RuntimeException('Unerwartete WebUntis-Adresse.');
    }
    $header = "Accept: application/json, text/calendar, text/html;q=0.8\r\n";
    if ($cookie !== '') {
        $header .= "Cookie: $cookie\r\n";
    }
    if ($json !== null) {
        $header .= "Content-Type: application/json\r\n";
    }
    $ctx = stream_context_create([
        'http' => [
            'method' => $json === null ? 'GET' : 'POST',
            'timeout' => 10,
            'follow_location' => 0,
            'ignore_errors' => true,
            'user_agent' => 'CONNEX-Stundenplan/1.1',
            'header' => $header,
            'content' => $json ?? '',
        ],
        'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
    ]);
    $body = @file_get_contents($url, false, $ctx, 0, UNTIS_MAX_BYTES + 1);
    $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    if ($body === false || !$headers) {
        throw new RuntimeException('WebUntis ist gerade nicht erreichbar. Versuch es später noch einmal.');
    }
    if (strlen($body) > UNTIS_MAX_BYTES) {
        throw new RuntimeException('Die Antwort von WebUntis ist ungewöhnlich groß.');
    }
    preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $headers[0], $m);
    $cookies = [];
    foreach ($headers as $h) {
        if (preg_match('/^Set-Cookie:\s*([^=;\s]+)=([^;]*)/i', $h, $c)) {
            $cookies[$c[1]] = $c[2];
        }
    }
    return [(int) ($m[1] ?? 0), $body, $headers, $cookies];
}

/** Downloads an iCal file (follows up to 3 redirects, only to WebUntis). */
function untis_fetch(string $url): string
{
    for ($hop = 0; $hop < 3; $hop++) {
        [$status, $body, $headers] = untis_request($url);
        if ($status >= 300 && $status < 400) {
            $location = '';
            foreach ($headers as $h) {
                if (stripos($h, 'Location:') === 0) {
                    $location = trim(substr($h, 9));
                }
            }
            if (str_starts_with($location, '/')) {
                $p = parse_url($url);
                $location = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '') . $location;
            }
            $next = untis_url($location);
            if ($next === null) {
                throw new RuntimeException('WebUntis hat auf eine unerwartete Adresse weitergeleitet.');
            }
            $url = $next;
            continue;
        }
        if ($status === 401 || $status === 403 || $status === 404) {
            throw new RuntimeException('Der Link funktioniert nicht (mehr). Erstelle in WebUntis einen neuen iCal-Link und füge ihn hier ein.');
        }
        if ($status !== 200) {
            throw new RuntimeException("WebUntis hat mit Fehler $status geantwortet.");
        }
        if (!str_contains(substr($body, 0, 2000), 'BEGIN:VCALENDAR')) {
            throw new RuntimeException('Unter diesem Link liegt kein Stundenplan. Kopiere den iCal-Link aus WebUntis (nicht die normale WebUntis-Adresse).');
        }
        return $body;
    }
    throw new RuntimeException('Zu viele Weiterleitungen von WebUntis.');
}

/** Parses VEVENTs from an iCal file into lessons. */
function untis_parse(string $ics): array
{
    $ics = str_replace("\r\n", "\n", $ics);
    $ics = preg_replace("/\n[ \t]/", '', $ics) ?? $ics;   // unfold continuation lines
    $events = [];
    $cur = null;
    foreach (explode("\n", $ics) as $line) {
        if ($line === 'BEGIN:VEVENT') {
            $cur = [];
            continue;
        }
        if ($line === 'END:VEVENT') {
            if ($cur !== null) {
                $ev = untis_event($cur);
                if ($ev) {
                    $events[] = $ev;
                }
            }
            $cur = null;
            continue;
        }
        if ($cur === null || !str_contains($line, ':')) {
            continue;
        }
        [$left, $value] = explode(':', $line, 2);
        $parts = explode(';', $left);
        $name = strtoupper(array_shift($parts));
        $params = [];
        foreach ($parts as $pp) {
            if (str_contains($pp, '=')) {
                [$k, $v] = explode('=', $pp, 2);
                $params[strtoupper($k)] = trim($v, '"');
            }
        }
        $cur[$name] = ['value' => $value, 'params' => $params];
    }
    return $events;
}

function untis_text(?array $prop): string
{
    if (!$prop) {
        return '';
    }
    $v = str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], [' · ', ' · ', ',', ';', '\\'], $prop['value']);
    return trim(preg_replace('/\s+/u', ' ', $v) ?? $v);
}

function untis_time(?array $prop): ?int
{
    if (!$prop) {
        return null;
    }
    $v = $prop['value'];
    if (($prop['params']['VALUE'] ?? '') === 'DATE' || !preg_match('/^(\d{8})T(\d{6})(Z?)$/', $v, $m)) {
        return null;   // all-day entries are not lessons
    }
    try {
        if ($m[3] === 'Z') {
            $tz = new DateTimeZone('UTC');
        } elseif (!empty($prop['params']['TZID'])) {
            $tz = new DateTimeZone($prop['params']['TZID']);
        } else {
            $tz = new DateTimeZone(date_default_timezone_get());
        }
        $dt = DateTime::createFromFormat('Ymd His', $m[1] . ' ' . $m[2], $tz);
        return $dt ? $dt->getTimestamp() : null;
    } catch (Throwable) {
        return null;
    }
}

function untis_event(array $p): ?array
{
    $start = untis_time($p['DTSTART'] ?? null);
    $end = untis_time($p['DTEND'] ?? null);
    if ($start === null || $end === null || $end <= $start || $end - $start > 12 * 3600) {
        return null;
    }
    $subject = untis_text($p['SUMMARY'] ?? null);
    $status = strtoupper(untis_text($p['STATUS'] ?? null));
    return [
        'start_at' => $start,
        'end_at' => $end,
        'subject' => str_cut($subject !== '' ? $subject : 'Stunde', 150),
        'room' => str_cut(untis_text($p['LOCATION'] ?? null), 110),
        'info' => str_cut(untis_text($p['DESCRIPTION'] ?? null), 240),
        'cancelled' => $status === 'CANCELLED' || preg_match('/\b(entfall|entfällt|cancelled)\b/iu', $subject) ? 1 : 0,
    ];
}

/** Small JSON file cache in DATA_DIR/cache (shared between users). */
function untis_cache(string $key, int $ttl, callable $make): mixed
{
    $dir = DATA_DIR . '/cache';
    $file = $dir . '/untis_' . md5($key) . '.json';
    if (is_file($file) && filemtime($file) > time() - $ttl) {
        $data = json_decode((string) file_get_contents($file), true);
        if (is_array($data) && array_key_exists('v', $data)) {
            return $data['v'];
        }
    }
    $value = $make();
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    if (@file_put_contents($file . '.tmp', json_encode(['v' => $value])) !== false) {
        @rename($file . '.tmp', $file);
    }
    return $value;
}

/** Searches schools by name or town. Returns [['server','school','name','address'], …]. */
function untis_school_search(string $query): array
{
    $query = trim($query);
    if (str_len($query) < 3) {
        throw new RuntimeException('Bitte gib mindestens 3 Buchstaben ein.');
    }
    $url = (string) config('UNTIS_SCHOOL_SEARCH', 'https://mobile.webuntis.com/ms/schoolquery2');
    $payload = (string) json_encode(['id' => 'connex', 'method' => 'searchSchool', 'params' => [['search' => $query]], 'jsonrpc' => '2.0']);
    [$status, $body] = untis_request($url, '', $payload);
    $data = json_decode($body, true);
    if (isset($data['error'])) {
        throw new RuntimeException('Zu viele Treffer – such genauer, z. B. „LBS Salzburg“.');
    }
    if ($status !== 200 || !is_array($data['result']['schools'] ?? null)) {
        throw new RuntimeException('Die Schulsuche von WebUntis antwortet gerade nicht.');
    }
    $out = [];
    foreach ($data['result']['schools'] as $s) {
        $server = strtolower((string) ($s['server'] ?? ''));
        $school = (string) ($s['loginName'] ?? '');
        if (untis_server_ok($server) && untis_school_ok($school)) {
            $out[] = [
                'server' => $server,
                'school' => $school,
                'name' => str_cut((string) ($s['displayName'] ?? $school), 150),
                'address' => str_cut((string) ($s['address'] ?? ''), 150),
            ];
        }
    }
    return array_slice($out, 0, 30);
}

/** Opens an anonymous (guest) session for a school. Returns the Cookie header. */
function untis_public_session(string $server, string $school): string
{
    if (!untis_server_ok($server) || !untis_school_ok($school)) {
        throw new RuntimeException('Diese Schule ist ungültig.');
    }
    [$status, , , $cookies] = untis_request(untis_base($server) . '/WebUntis/?school=' . rawurlencode($school));
    if ($status >= 400) {
        throw new RuntimeException("WebUntis hat mit Fehler $status geantwortet.");
    }
    $cookies['schoolname'] ??= '"_' . base64_encode($school) . '"';
    return implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($cookies), $cookies));
}

/** Calls a public timetable endpoint and decodes the JSON. */
function untis_public_json(string $server, string $path, string $cookie): array
{
    [$status, $body] = untis_request(untis_base($server) . $path, $cookie);
    $data = json_decode($body, true);
    if (($data['errorCode'] ?? '') === 'FORBIDDEN' || $status === 401 || $status === 403) {
        throw new RuntimeException('Diese Schule hat den öffentlichen Stundenplan (Gastzugang) in WebUntis nicht freigeschaltet. Nutze stattdessen deinen iCal-Link.');
    }
    if ($status !== 200 || !is_array($data)) {
        throw new RuntimeException('WebUntis hat mit Fehler ' . ($status ?: 'ohne Antwort') . ' geantwortet.');
    }
    return $data;
}

/** Monday of week $offset (0 = this week) as Y-m-d. */
function untis_week_date(int $offset): string
{
    return date('Y-m-d', strtotime('monday this week') + $offset * 7 * 86400 + 7200);
}

/**
 * All classes of a school that appear in the published timetable from now on.
 * Vocational schools change classes per course (Lehrgang), so weeks are sampled every 3 weeks
 * until the published timetable ends. Returns [['id' => int, 'name' => string], …].
 */
function untis_public_classes(string $server, string $school): array
{
    return untis_cache("classes|$server|$school", UNTIS_CLASS_LIST_TTL, function () use ($server, $school) {
        $cookie = untis_public_session($server, $school);
        $byName = [];
        $empty = 0;
        for ($i = 0; $i < 12 && $empty < 2; $i++) {
            $data = untis_public_json($server, '/WebUntis/api/public/timetable/weekly/pageconfig?type=1&date=' . untis_week_date($i * 3), $cookie);
            $elements = $data['data']['elements'] ?? [];
            $empty = $elements ? 0 : $empty + 1;
            foreach ($elements as $e) {
                $name = trim((string) ($e['name'] ?? ''));
                $key = mb_strtolower($name);
                if ($name !== '' && isset($e['id']) && !isset($byName[$key])) {
                    $byName[$key] = ['id' => (int) $e['id'], 'name' => str_cut($name, 60)];
                }
            }
        }
        $list = array_values($byName);
        usort($list, fn($a, $b) => strnatcasecmp($a['name'], $b['name']));
        return $list;
    });
}

/** Lessons of one class from the public timetable (weeks in UNTIS_PUBLIC_WEEKS). */
function untis_public_lessons(string $server, string $school, int $classId): array
{
    return untis_cache("lessons|$server|$school|$classId", UNTIS_CLASS_DATA_TTL, function () use ($server, $school, $classId) {
        $cookie = untis_public_session($server, $school);
        $events = [];
        foreach (UNTIS_PUBLIC_WEEKS as $w) {
            $data = untis_public_json($server, "/WebUntis/api/public/timetable/weekly/data?elementType=1&elementId=$classId&date=" . untis_week_date($w) . '&formatId=1', $cookie);
            $events = array_merge($events, untis_public_parse($data, $classId));
        }
        return untis_merge($events);
    });
}

/** Turns a public weekly/data response into lessons. */
function untis_public_parse(array $data, int $classId): array
{
    $r = $data['data']['result']['data'] ?? [];
    $names = [];
    foreach ($r['elements'] ?? [] as $e) {
        $names[(int) ($e['type'] ?? 0)][(int) ($e['id'] ?? 0)] = $e;
    }
    $label = function (int $type, int $id, bool $long) use ($names): string {
        $e = $names[$type][$id] ?? null;
        return $e ? trim((string) ($long && !empty($e['longName']) ? $e['longName'] : ($e['name'] ?? ''))) : '';
    };
    $states = ['SUBSTITUTION' => 'Vertretung', 'ROOMSUBSTITUTION' => 'Raumänderung', 'ADDITIONAL' => 'Zusatzstunde', 'SHIFT' => 'Verschoben', 'EXAM' => 'Prüfung'];
    $events = [];
    foreach ($r['elementPeriods'][(string) $classId] ?? [] as $p) {
        $date = (string) ($p['date'] ?? '');
        $start = DateTime::createFromFormat('!YmdHi', $date . sprintf('%04d', (int) ($p['startTime'] ?? 0)));
        $end = DateTime::createFromFormat('!YmdHi', $date . sprintf('%04d', (int) ($p['endTime'] ?? 0)));
        if (!preg_match('/^\d{8}$/', $date) || !$start || !$end || $end <= $start) {
            continue;
        }
        $subjects = $rooms = $teachers = [];
        foreach ($p['elements'] ?? [] as $el) {
            $t = (int) ($el['type'] ?? 0);
            $id = (int) ($el['id'] ?? 0);
            match ($t) {
                3 => $subjects[] = $label(3, $id, true),
                4 => $rooms[] = $label(4, $id, false),
                2 => $teachers[] = $label(2, $id, false),
                default => null,
            };
        }
        $state = strtoupper((string) ($p['cellState'] ?? ''));
        $cancelled = $state === 'CANCEL' || !empty($p['is']['cancelled']) || strtolower((string) ($p['code'] ?? '')) === 'cancelled';
        $info = array_filter(array_map(fn($x) => trim((string) $x), [
            $states[$state] ?? '',
            implode(', ', array_filter($teachers)),
            $p['substText'] ?? '',
            $p['lessonText'] ?? '',
            $p['periodText'] ?? '',
        ]));
        $subject = implode(' / ', array_unique(array_filter($subjects)));
        $events[] = [
            'start_at' => $start->getTimestamp(),
            'end_at' => $end->getTimestamp(),
            'subject' => str_cut($subject !== '' ? $subject : 'Stunde', 150),
            'room' => str_cut(implode(', ', array_unique(array_filter($rooms))), 110),
            'info' => str_cut(implode(' · ', array_unique($info)), 240),
            'cancelled' => $cancelled ? 1 : 0,
        ];
    }
    return $events;
}

/**
 * Sorts lessons, drops exact duplicates (split groups) and joins back-to-back periods
 * of the same lesson (e.g. 2 × 50 min) — also when a parallel lesson runs at the same time.
 */
function untis_merge(array $events): array
{
    usort($events, fn($a, $b) => [$a['start_at'], $a['cancelled'], $a['subject']] <=> [$b['start_at'], $b['cancelled'], $b['subject']]);
    $out = [];
    $seen = [];
    $open = [];   // lesson key => index in $out of its latest block
    foreach ($events as $e) {
        $key = json_encode([date('Ymd', $e['start_at']), $e['subject'], $e['room'], $e['info'], $e['cancelled']]);
        $exact = $key . '|' . $e['start_at'] . '|' . $e['end_at'];
        if (isset($seen[$exact])) {
            continue;
        }
        $seen[$exact] = true;
        $i = $open[$key] ?? null;
        if ($i !== null && $e['start_at'] >= $out[$i]['end_at'] && $e['start_at'] - $out[$i]['end_at'] <= 300) {
            $out[$i]['end_at'] = $e['end_at'];
            $seen[$key . '|' . $out[$i]['start_at'] . '|' . $e['end_at']] = true;
            continue;
        }
        $open[$key] = count($out);
        $out[] = $e;
    }
    usort($out, fn($a, $b) => [$a['start_at'], $a['cancelled'], $a['subject']] <=> [$b['start_at'], $b['cancelled'], $b['subject']]);
    return $out;
}

/**
 * Fetches and stores the user's lessons. Returns ['ok' => bool, 'count' => int, 'error' => ?string].
 * Without $force it only fetches when the cache is older than UNTIS_REFRESH_AFTER.
 */
function untis_sync(array $user, bool $force = false): array
{
    if (!untis_connected($user)) {
        return ['ok' => false, 'count' => 0, 'error' => null];
    }
    if (!$force && (int) ($user['untis_synced_at'] ?? 0) > time() - UNTIS_REFRESH_AFTER) {
        return ['ok' => true, 'count' => -1, 'error' => null];
    }
    try {
        $events = !empty($user['untis_class_id'])
            ? untis_public_lessons((string) $user['untis_server'], (string) $user['untis_school'], (int) $user['untis_class_id'])
            : untis_merge(untis_parse(untis_fetch((string) $user['untis_ical'])));
    } catch (Throwable $e) {
        q_exec('UPDATE users SET untis_synced_at = ?, untis_error = ? WHERE id = ?', [time(), str_cut($e->getMessage(), 250), $user['id']]);
        return ['ok' => false, 'count' => 0, 'error' => $e->getMessage()];
    }
    $from = strtotime('today') - UNTIS_KEEP_PAST_DAYS * 86400;
    $to = strtotime('today') + UNTIS_KEEP_FUTURE_DAYS * 86400;
    $events = array_values(array_filter($events, fn($e) => $e['start_at'] >= $from && $e['start_at'] < $to));
    db_tx(function () use ($user, $events) {
        q_exec('DELETE FROM untis_events WHERE user_id = ?', [$user['id']]);
        foreach (array_slice($events, 0, 2000) as $e) {
            q_exec(
                'INSERT INTO untis_events (user_id, start_at, end_at, subject, room, info, cancelled) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$user['id'], $e['start_at'], $e['end_at'], $e['subject'], $e['room'], $e['info'], $e['cancelled']]
            );
        }
        q_exec('UPDATE users SET untis_synced_at = ?, untis_error = NULL WHERE id = ?', [time(), $user['id']]);
    });
    return ['ok' => true, 'count' => count($events), 'error' => null];
}

/** Lessons from WebUntis between two timestamps. */
function untis_events_between(int $userId, int $from, int $to): array
{
    return q_all('SELECT * FROM untis_events WHERE user_id = ? AND start_at >= ? AND start_at < ? ORDER BY start_at', [$userId, $from, $to]);
}

/**
 * Today's lessons in one format, from WebUntis when connected, else from the manual timetable.
 * Each row: start_time, end_time, subject, room, teacher, cancelled.
 */
/**
 * The lesson running now and the next one today (cancelled lessons are skipped):
 * ['now' => lesson|null, 'next' => lesson|null, 'left' => lessons still to come today]
 */
function schedule_now_next(array $lessons, ?string $time = null): array
{
    $time ??= date('H:i');
    $now = $next = null;
    $left = 0;
    foreach ($lessons as $l) {
        if (!empty($l['cancelled'])) {
            continue;
        }
        if ($l['start_time'] <= $time && $time < $l['end_time']) {
            $now ??= $l;
        } elseif ($l['start_time'] > $time) {
            $next ??= $l;
            $left++;
        }
    }
    return ['now' => $now, 'next' => $next, 'left' => $left];
}

/** From this time on, the timetable already shows the next school day. */
const SCHEDULE_NEXT_DAY_FROM = '17:00';

/**
 * The day the timetable is about (midnight timestamp): today until 17:00, after that the next day;
 * Saturday and Sunday move on to Monday.
 */
function schedule_focus_day(?int $now = null): int
{
    $now ??= time();
    $day = strtotime('today', $now);
    if (date('H:i', $now) >= SCHEDULE_NEXT_DAY_FROM) {
        $day = strtotime('+1 day', $day);
    }
    while ((int) date('N', $day) >= 6) {
        $day = strtotime('+1 day', $day);
    }
    return $day;
}

/** "Heute", "Morgen" or the weekday ("Montag"). */
function schedule_day_label(int $day): string
{
    $diff = (int) round((strtotime('today', $day) - strtotime('today')) / 86400);
    return match ($diff) {
        0 => 'Heute',
        1 => 'Morgen',
        default => WEEKDAYS[(int) date('N', $day)] ?? date('d.m.', $day),
    };
}

function schedule_today(array $user): array
{
    return schedule_for_day($user, strtotime('today'));
}

/** Lessons of one day (like schedule_today()), from WebUntis or the manual timetable. */
function schedule_for_day(array $user, int $day): array
{
    $day = strtotime('today', $day);
    if (untis_connected($user)) {
        untis_sync($user);
        $rows = [];
        foreach (untis_events_between((int) $user['id'], $day, strtotime('+1 day', $day)) as $e) {
            $rows[] = [
                'start_time' => date('H:i', (int) $e['start_at']),
                'end_time' => date('H:i', (int) $e['end_at']),
                'subject' => $e['subject'],
                'room' => $e['room'],
                'teacher' => '',
                'cancelled' => (int) $e['cancelled'],
            ];
        }
        return $rows;
    }
    return array_map(fn($l) => $l + ['cancelled' => 0],
        q_all('SELECT * FROM lessons WHERE user_id = ? AND weekday = ? ORDER BY start_time', [(int) $user['id'], (int) date('N', $day)]));
}
