<?php
/**
 * WebUntis timetable via the student's personal iCal link.
 *
 * WebUntis lets every student publish a private, read-only iCal link of their own
 * timetable (Profil → Freigaben). CONNEX stores only that link — never a WebUntis
 * password — fetches it on the server and caches the lessons in `untis_events`.
 */
declare(strict_types=1);

const UNTIS_MAX_BYTES = 3 * 1024 * 1024;
const UNTIS_REFRESH_AFTER = 30 * 60;   // refresh automatically when older than 30 minutes
const UNTIS_KEEP_PAST_DAYS = 7;
const UNTIS_KEEP_FUTURE_DAYS = 42;

/**
 * Normalises a pasted link. Returns the https URL, or null if it is not a WebUntis link.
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
    $devHosts = array_filter(array_map('trim', explode(',', (string) config('UNTIS_DEV_HOSTS', ''))));
    $isUntis = $host === 'webuntis.com' || str_ends_with($host, '.webuntis.com');
    if ($isUntis && $scheme === 'https' && !isset($p['port'])) {
        return 'https://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '');
    }
    // Local development only (UNTIS_DEV_HOSTS in .env), e.g. a test server.
    if (in_array($host, $devHosts, true) && in_array($scheme, ['http', 'https'], true)) {
        return $url;
    }
    return null;
}

/** Downloads the iCal file. Throws RuntimeException with a message people understand. */
function untis_fetch(string $url): string
{
    for ($hop = 0; $hop < 3; $hop++) {
        $ctx = stream_context_create([
            'http' => [
                'method' => 'GET',
                'timeout' => 12,
                'follow_location' => 0,
                'ignore_errors' => true,
                'user_agent' => 'CONNEX-Stundenplan/1.0',
                'header' => "Accept: text/calendar, text/plain;q=0.8\r\n",
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $body = @file_get_contents($url, false, $ctx, 0, UNTIS_MAX_BYTES + 1);
        $headers = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        if ($body === false || !$headers) {
            throw new RuntimeException('WebUntis ist gerade nicht erreichbar. Versuch es später noch einmal.');
        }
        preg_match('~^HTTP/\S+\s+(\d{3})~', (string) $headers[0], $m);
        $status = (int) ($m[1] ?? 0);
        if ($status >= 300 && $status < 400) {
            $location = '';
            foreach ($headers as $h) {
                if (stripos($h, 'Location:') === 0) {
                    $location = trim(substr($h, 9));
                }
            }
            if (str_starts_with($location, '/')) {
                $p = parse_url($url);
                $location = $p['scheme'] . '://' . $p['host'] . $location;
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
        if (strlen($body) > UNTIS_MAX_BYTES) {
            throw new RuntimeException('Der Stundenplan von WebUntis ist ungewöhnlich groß.');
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

/**
 * Fetches and stores the user's lessons. Returns ['ok' => bool, 'count' => int, 'error' => ?string].
 * Without $force it only fetches when the cache is older than UNTIS_REFRESH_AFTER.
 */
function untis_sync(array $user, bool $force = false): array
{
    $url = (string) ($user['untis_ical'] ?? '');
    if ($url === '') {
        return ['ok' => false, 'count' => 0, 'error' => null];
    }
    if (!$force && (int) ($user['untis_synced_at'] ?? 0) > time() - UNTIS_REFRESH_AFTER) {
        return ['ok' => true, 'count' => -1, 'error' => null];
    }
    try {
        $events = untis_parse(untis_fetch($url));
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
function schedule_today(array $user): array
{
    if (!empty($user['untis_ical'])) {
        untis_sync($user);
        $rows = [];
        foreach (untis_events_between((int) $user['id'], strtotime('today'), strtotime('tomorrow')) as $e) {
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
        q_all('SELECT * FROM lessons WHERE user_id = ? AND weekday = ? ORDER BY start_time', [(int) $user['id'], (int) date('N')]));
}
