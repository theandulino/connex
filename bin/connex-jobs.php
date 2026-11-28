<?php
/**
 * CONNEX background jobs — run every 5 minutes by the systemd timer "connex-jobs"
 * (installed by install.sh), or by hand:  php bin/connex-jobs.php [--force]
 *
 *  1. Reminders the evening before for dates in Termine (homework, tests, school dates).
 *  2. Timetable changes from WebUntis (cancelled lessons, substitutions, room changes)
 *     for today and tomorrow → push to everybody in that class.
 *
 * --force runs everything regardless of the time of day, --days=N looks N days ahead (testing).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] ??= '';
chdir(dirname(__DIR__) . '/web');
require dirname(__DIR__) . '/web/includes/bootstrap.php';

// Several schools: run once per school, each with its own data (CONNEX_SCHOOL=<slug>).
if (multi_school() && !getenv('CONNEX_SCHOOL')) {
    foreach (schools_active() as $school) {
        $proc = proc_open(
            array_merge([PHP_BINARY, __FILE__], array_slice($argv, 1)),
            [1 => STDOUT, 2 => STDERR],
            $pipes,
            null,
            array_merge(getenv(), ['CONNEX_SCHOOL' => $school['slug']])
        );
        if (is_resource($proc)) {
            proc_close($proc);
        }
    }
    exit(0);
}

$force = in_array('--force', $argv, true);
$lock = fopen(DATA_DIR . '/jobs.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);   // the previous run is still busy
}

$hm = (int) date('Gi');   // e.g. 1730
$liveUsers = [];          // whose open pages should refresh
$log = fn(string $m) => fwrite(STDOUT, date('H:i:s') . ' [' . school_slug() . "] $m\n");

/* ---------- 1. reminders for tomorrow (from 17:00) ---------- */
if ($force || $hm >= 1700 && $hm < 2200) {
    $from = strtotime('tomorrow');
    $events = q_all('SELECT * FROM events WHERE reminded = 0 AND starts_at >= ? AND starts_at < ? ORDER BY starts_at', [$from, $from + 86400]);
    $perUser = [];
    foreach ($events as $ev) {
        foreach (event_audience($ev) as $uid) {
            $perUser[$uid][] = $ev;
        }
        q_exec('UPDATE events SET reminded = 1 WHERE id = ?', [$ev['id']]);
    }
    // Homework already marked as done needs no reminder.
    $done = [];
    foreach (q_all('SELECT event_id, user_id FROM event_done') as $d) {
        $done[(int) $d['user_id']][(int) $d['event_id']] = true;
    }
    foreach ($perUser as $uid => $list) {
        $list = array_values(array_filter($list, fn($ev) => empty($done[$uid][(int) $ev['id']])));
        if (!$list) {
            continue;
        }
        $lines = array_map(function ($ev) {
            [$label, $emoji] = event_kind($ev['kind']);
            return "$emoji $label: " . $ev['title'] . ((int) $ev['all_day'] ? '' : ' (' . date('H:i', (int) $ev['starts_at']) . ')');
        }, $list);
        push_queue([$uid], 'termine', [
            'title' => count($list) === 1 ? 'Morgen: ' . $list[0]['title'] : 'Morgen: ' . count($list) . ' Termine',
            'body' => implode("\n", $lines),
            'url' => url('/home/app/termine/'),
            'tag' => 'reminder-' . date('Ymd', $from),
        ]);
    }
    if ($events) {
        $log('Erinnerungen: ' . count($events) . ' Termine an ' . count($perUser) . ' Personen');
    }
}

/* ---------- 2. timetable changes (05:30–21:30) ---------- */
if ($force || $hm >= 530 && $hm < 2130) {
    $classes = q_all(
        "SELECT untis_server, untis_school, untis_class_id, MAX(untis_school_name) AS school_name FROM users
         WHERE banned = 0 AND untis_class_id IS NOT NULL AND untis_class_id > 0 AND untis_server IS NOT NULL
         GROUP BY untis_server, untis_school, untis_class_id"
    );
    $ahead = 2;   // today + tomorrow
    foreach ($argv as $a) {
        if (preg_match('/^--days=(\d{1,2})$/', $a, $x)) {
            $ahead = max(1, (int) $x[1]);
        }
    }
    $until = strtotime('today') + 86400 * $ahead;
    foreach ($classes as $c) {
        $key = $c['untis_server'] . '|' . $c['untis_school'] . '|' . $c['untis_class_id'];
        try {
            $lessons = untis_public_lessons((string) $c['untis_server'], (string) $c['untis_school'], (int) $c['untis_class_id']);
        } catch (Throwable $e) {
            $log("WebUntis $key: " . $e->getMessage());
            continue;
        }
        $changes = [];
        foreach ($lessons as $l) {
            if ($l['end_at'] < time() || $l['start_at'] >= $until) {
                continue;
            }
            if (!$l['cancelled'] && !preg_match('/^(Vertretung|Raumänderung|Zusatzstunde|Verschoben|Prüfung)/u', (string) $l['info'])) {
                continue;
            }
            $sig = substr(hash('sha256', json_encode([$l['start_at'], $l['end_at'], $l['subject'], $l['room'], $l['info'], $l['cancelled']])), 0, 40);
            $changes[$sig] = $l;
        }
        $known = array_flip(array_map(fn($r) => $r['sig'], q_all('SELECT sig FROM untis_alerts WHERE class_key = ?', [$key])));
        $firstRun = !q_val('SELECT 1 FROM settings WHERE name = ?', ['untis_watch|' . md5($key)]);
        $new = array_diff_key($changes, $known);
        foreach ($new as $sig => $l) {
            q_exec('INSERT INTO untis_alerts (class_key, sig, starts_at, created_at) VALUES (?, ?, ?, ?)', [$key, $sig, $l['start_at'], time()]);
        }
        if ($firstRun) {
            // First look at this class: remember what is already known, announce only what comes later.
            set_setting('untis_watch|' . md5($key), (string) time());
            continue;
        }
        if (!$new) {
            continue;
        }
        $lines = array_map(function ($l) {
            $day = event_day_label((int) $l['start_at']);
            $when = $day . ' ' . date('H:i', $l['start_at']) . '–' . date('H:i', $l['end_at']);
            if ($l['cancelled']) {
                return "$when: {$l['subject']} entfällt";
            }
            $what = explode(' · ', (string) $l['info'])[0];
            return "$when: {$l['subject']} – $what" . ($l['room'] !== '' ? " (Raum {$l['room']})" : '');
        }, array_values($new));
        $users = array_map(fn($r) => (int) $r['id'], q_all(
            'SELECT id FROM users WHERE banned = 0 AND untis_server = ? AND untis_school = ? AND untis_class_id = ?',
            [$c['untis_server'], $c['untis_school'], $c['untis_class_id']]
        ));
        push_queue($users, 'timetable', [
            'title' => count($lines) === 1 ? 'Stundenplan-Änderung' : count($lines) . ' Stundenplan-Änderungen',
            'body' => implode("\n", $lines),
            'url' => url('/home/app/mylbs/mylessons/'),
            'tag' => 'untis-' . md5($key),
            'urgency' => 'high',
        ]);
        // Their stored timetable is refreshed with the next page visit.
        q_exec('UPDATE users SET untis_synced_at = 0 WHERE untis_server = ? AND untis_school = ? AND untis_class_id = ?', [$c['untis_server'], $c['untis_school'], $c['untis_class_id']]);
        $liveUsers = array_merge($liveUsers, $users);
        $log("Stundenplan $key: " . count($new) . ' Änderung(en) an ' . count($users) . ' Personen — ' . implode(' | ', $lines));
    }
    q_exec('DELETE FROM untis_alerts WHERE starts_at < ?', [time() - 3 * 86400]);
}

$sent = push_flush();
if ($sent) {
    $log("Push: $sent Geräte");
}
if ($liveUsers) {
    live_scope($liveUsers);
    live_after_post();
}
