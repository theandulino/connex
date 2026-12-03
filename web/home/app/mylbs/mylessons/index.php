<?php
/** Meine Stunden — timetable from WebUntis (public class timetable or personal iCal link) or entered by hand. */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];

/**
 * Timetable: on a computer one column per day; on the phone one day at a time on a time axis
 * (day strip on top, swipe for the next day), with a colour per subject.
 *
 * Tapping a lesson opens its details (data-info, shown by app.js): time, room, teacher/info,
 * schoolbook, Termine of that day and a link to the learning material of the subject.
 *
 * @param array<int,array{name:string,short:string,date:?int,today:bool,events?:list<array>}> $days  weekday number => day
 * @param array<int,list<array{sm:int,em:int,from:string,to:string,subject:string,where:string,cancelled:bool,now:bool,extra:string,rows?:list<array{0:string,1:string}>,book?:?array}>> $byDay
 *        sm/em: start/end in minutes after midnight; rows: [label, value] for the details
 */
function timetable_html(array $days, array $byDay, int $active): string
{
    $all = array_merge([], ...array_values($byDay));
    $min = $all ? min(array_column($all, 'sm')) : 8 * 60;
    $max = $all ? max(array_column($all, 'em')) : 16 * 60;
    $min = intdiv($min, 60) * 60;                     // axis starts on a full hour
    $max = max($min + 60, (int) ceil($max / 60) * 60);
    if (!isset($days[$active])) {
        $active = (int) array_key_first($days);
    }
    // One colour per subject, given out alphabetically: weeks with the same subjects look the same.
    $subjects = array_unique(array_map(fn($i) => mb_strtolower($i['subject']), $all));
    sort($subjects);
    $hues = [];
    foreach ($subjects as $i => $sub) {
        $hues[$sub] = TT_HUES[$i % count(TT_HUES)];
    }
    $perWeek = array_count_values(array_map(fn($i) => mb_strtolower($i['subject']), array_filter($all, fn($i) => !$i['cancelled'])));
    // On which days (date) each subject takes place — for "Termin eintragen": due at the next lesson
    $subjectDays = [];
    foreach ($byDay as $num => $list) {
        foreach ($list as $i) {
            if (!$i['cancelled']) {
                $subjectDays[mb_strtolower($i['subject'])][$num] = true;
            }
        }
    }
    $dayDate = function (int $num) use ($days): int {
        // a weekday without a date (own entries): its next date from today on
        return $days[$num]['date'] ?? strtotime(date('N') == $num ? 'today' : 'next ' . ['', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'][$num]);
    };
    $nextLesson = function (string $key, int $num) use ($subjectDays, $dayDate): string {
        foreach (array_keys($subjectDays[$key] ?? []) as $n) {
            if ($n > $num) {
                return date('Y-m-d', $dayDate($n));
            }
        }
        return date('Y-m-d', $dayDate($num) + 7 * 86400);   // same day next week
    };
    $subjectsLower = array_map('mb_strtolower', SUBJECTS);

    $h = '<div class="tt" data-tt style="--days:' . count($days) . ';--span:' . ($max - $min) . '">';
    $h .= '<div class="tt-tabs" role="tablist">';
    foreach ($days as $num => $d) {
        $h .= '<button type="button" role="tab" class="tt-tab' . ($d['today'] ? ' today' : '') . ($num === $active ? ' active' : '') . (empty($byDay[$num]) ? ' empty' : '') . '"'
            . ' data-day="' . $num . '" aria-selected="' . ($num === $active ? 'true' : 'false') . '">'
            . '<span>' . e($d['short']) . '</span><b>' . ($d['date'] ? e(date('j', $d['date'])) : '') . '</b></button>';
    }
    $h .= '</div><div class="tt-grid"><div class="tt-times" aria-hidden="true">';
    for ($t = $min; $t <= $max; $t += 60) {
        $h .= '<span style="--top:' . ($t - $min) . '">' . sprintf('%02d:00', intdiv($t, 60)) . '</span>';
    }
    $h .= '</div>';
    foreach ($days as $num => $d) {
        $items = $byDay[$num] ?? [];
        usort($items, fn($a, $b) => [$a['sm'], $a['em']] <=> [$b['sm'], $b['em']]);
        // Lessons at the same time (e.g. split groups) sit side by side.
        $lanes = [];
        $cluster = [];
        $clusterEnd = -1;
        $flush = function () use (&$cluster, &$items) {
            $n = max(array_map(fn($i) => $items[$i]['lane'] + 1, $cluster) ?: [1]);
            foreach ($cluster as $i) {
                $items[$i]['lanes'] = $n;
            }
            $cluster = [];
        };
        foreach ($items as $i => $it) {
            if ($it['sm'] >= $clusterEnd && $cluster) {
                $flush();
                $lanes = [];
            }
            $lane = 0;
            while (isset($lanes[$lane]) && $lanes[$lane] > $it['sm']) {
                $lane++;
            }
            $lanes[$lane] = $it['em'];
            $items[$i]['lane'] = $lane;
            $cluster[] = $i;
            $clusterEnd = max($clusterEnd, $it['em']);
        }
        if ($cluster) {
            $flush();
        }

        $h .= '<section class="day tt-day' . ($d['today'] ? ' today' : '') . ($num === $active ? ' active' : '') . '" data-day="' . $num . '">';
        $h .= '<h3>' . e($d['name']) . ($d['date'] ? ' <span class="muted">' . e(date('d.m.', $d['date'])) . '</span>' : '') . ($d['today'] ? ' · Heute' : '') . '</h3>';
        $h .= '<div class="tt-body">';
        // Termine of this day, for the details of every lesson
        $events = array_map(function ($ev) {
            [$label, $emoji] = event_kind((string) $ev['kind']);
            return [$emoji, $label, (string) $ev['title'], (int) $ev['all_day'] ? '' : date('H:i', (int) $ev['starts_at'])];
        }, $d['events'] ?? []);
        foreach ($items as $it) {
            $key = mb_strtolower($it['subject']);
            $hue = $hues[$key];
            $n = $perWeek[$key] ?? 0;
            $info = [
                's' => $it['subject'], 'h' => $hue, 'c' => $it['cancelled'], 'n' => $it['now'],
                'day' => $d['name'] . ($d['date'] ? ', ' . date('d.m.', $d['date']) : ''),
                'time' => $it['from'] . ' – ' . $it['to'], 'min' => $it['em'] - $it['sm'],
                'rows' => array_values(array_filter($it['rows'] ?? [], fn($r) => trim((string) $r[1]) !== '')),
                'book' => !empty($it['book']) ? ['t' => $it['book']['title'], 'u' => book_open_url($it['book'])] : null,
                'ev' => $events,
                'week' => $n > 1 ? $n . ' Stunden ' . $it['subject'] . ' in dieser Woche' : '',
                'more' => url('/home/app/assets/', in_array($key, $subjectsLower, true) ? ['subject' => SUBJECTS[array_search($key, $subjectsLower, true)]] : ['q' => $it['subject']]),
                'termine' => url('/home/app/termine/'),
                'add' => url('/home/app/termine/', ['kind' => 'homework', 'title' => $it['subject'] . ': ', 'date' => $nextLesson($key, (int) $num)]) . '#new',
            ];
            $h .= '<div class="lesson' . ($it['now'] ? ' now' : '') . ($it['cancelled'] ? ' cancelled' : '') . ($it['em'] - $it['sm'] < 40 ? ' short' : '') . '"'
                . ' role="button" tabindex="0" aria-haspopup="dialog" data-info="' . e(json_encode($info, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)) . '"'
                . ' style="--h:' . $hue . ';--top:' . ($it['sm'] - $min) . ';--len:' . ($it['em'] - $it['sm']) . ';--lane:' . $it['lane'] . ';--lanes:' . $it['lanes'] . '">'
                . '<span class="time">' . e($it['from']) . ' – ' . e($it['to']) . ($it['now'] ? ' · jetzt' : '') . '</span>'
                . '<strong>' . e($it['subject']) . '</strong>'
                . ($it['cancelled'] ? '<span class="badge badge-cancel">Entfällt</span>' : '')
                . ($it['where'] !== '' ? '<span class="where">' . e($it['where']) . '</span>' : '')
                . $it['extra'] . '</div>';
        }
        if (!$items) {
            $h .= '<p class="muted small tt-empty">Keine Stunden</p>';
        }
        if ($d['today']) {
            $nowMin = (int) date('G') * 60 + (int) date('i');
            if ($nowMin >= $min && $nowMin <= $max) {
                $h .= '<div class="tt-now" style="--top:' . ($nowMin - $min) . '" aria-hidden="true"></div>';
            }
        }
        $h .= '</div></section>';
    }
    return $h . '</div></div>';
}

/** Clearly different colours for the subjects (hue values). */
const TT_HUES = [210, 145, 28, 280, 350, 180, 45, 245, 110, 320, 5, 195];

const WEEKDAYS_SHORT = [1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa'];
$error = '';
$untisError = '';
$icalError = '';
$self = url('/home/app/mylbs/mylessons/');

// Which school is picked (preset from .env, or chosen via the school search).
$school = untis_default_school();
if (input('s') !== '' && untis_server_ok(input('s')) && untis_school_ok(input('sc'))) {
    $school = ['server' => strtolower(input('s')), 'school' => input('sc'), 'name' => str_cut(input('sn') ?: input('sc'), 150)];
}
$schoolQuery = http_build_query(['s' => $school['server'], 'sc' => $school['school'], 'sn' => $school['name']]);
$noUntisSettings = ['untis_ical' => null, 'untis_server' => null, 'untis_school' => null, 'untis_school_name' => null, 'untis_class_id' => null, 'untis_class' => null];

if (is_post()) {
    $do = input('do');

    if ($do === 'untis_class') {
        $classId = input_int('class_id');
        try {
            $classes = array_column(untis_public_classes($school['server'], $school['school']), 'name', 'id');
            if (!isset($classes[$classId])) {
                throw new RuntimeException('Bitte wähle deine Klasse aus der Liste.');
            }
            $settings = ['untis_ical' => null, 'untis_server' => $school['server'], 'untis_school' => $school['school'],
                'untis_school_name' => $school['name'], 'untis_class_id' => $classId, 'untis_class' => $classes[$classId]];
            $result = untis_sync(['id' => $meId] + $settings, true);
            if (!$result['ok']) {
                throw new RuntimeException($result['error']);
            }
            q_exec('UPDATE users SET untis_ical = ?, untis_server = ?, untis_school = ?, untis_school_name = ?, untis_class_id = ?, untis_class = ? WHERE id = ?',
                [...array_values($settings), $meId]);
            flash('success', 'Stundenplan von ' . $classes[$classId] . ' geladen' . ($result['count'] ? ' – ' . $result['count'] . ' Stunden. 🎉' : '. Für die nächsten Wochen sind noch keine Stunden eingetragen.'));
            redirect($self);
        } catch (Throwable $e) {
            q_exec('DELETE FROM untis_events WHERE user_id = ?', [$meId]);
            q_exec('UPDATE users SET untis_synced_at = NULL, untis_error = NULL WHERE id = ?', [$meId]);
            $untisError = $e->getMessage();
        }
    }

    if ($do === 'untis_connect') {
        $link = untis_url(input('untis_url'));
        if ($link === null) {
            $icalError = 'Das ist kein WebUntis-iCal-Link. Er beginnt mit https://…webuntis.com/ (oder webcal://…webuntis.com/).';
        } else {
            $result = untis_sync(['id' => $meId, 'untis_ical' => $link], true);
            if ($result['ok']) {
                q_exec('UPDATE users SET untis_ical = ?, untis_server = NULL, untis_school = NULL, untis_school_name = NULL, untis_class_id = NULL, untis_class = NULL WHERE id = ?', [$link, $meId]);
                flash('success', 'Mit WebUntis verbunden – ' . $result['count'] . ' Stunden geladen. 🎉');
                redirect($self);
            }
            q_exec('DELETE FROM untis_events WHERE user_id = ?', [$meId]);
            q_exec('UPDATE users SET untis_synced_at = NULL, untis_error = NULL WHERE id = ?', [$meId]);
            $icalError = $result['error'];
        }
    }

    if ($do === 'untis_sync' && untis_connected($me)) {
        $result = untis_sync($me, true);
        flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Stundenplan aktualisiert.' : $result['error']);
        redirect($self . (input('w') !== '' ? '?w=' . (int) input('w') : ''));
    }

    if ($do === 'untis_disconnect') {
        q_exec('UPDATE users SET untis_ical = NULL, untis_server = NULL, untis_school = NULL, untis_school_name = NULL, untis_class_id = NULL, untis_class = NULL, untis_synced_at = NULL, untis_error = NULL WHERE id = ?', [$meId]);
        q_exec('DELETE FROM untis_events WHERE user_id = ?', [$meId]);
        flash('success', 'WebUntis getrennt.');
        redirect($self);
    }

    if ($do === 'delete') {
        q_exec('DELETE FROM lessons WHERE id = ? AND user_id = ?', [input_int('id'), $meId]);
        redirect($self);
    }

    if ($do === 'add' || $do === '') {
        $day = input_int('weekday');
        $start = input('start_time');
        $end = input('end_time');
        $subject = input('subject');
        $room = input('room');
        $teacher = input('teacher');
        $bookId = input_int('book_id') ?: null;
        if ($bookId !== null && !book_usable(q_one('SELECT * FROM books WHERE id = ?', [$bookId]), $me)) {
            $bookId = null;
        }
        $timeOk = fn($t) => (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $t);

        if (!isset(WEEKDAYS[$day])) {
            $error = 'Bitte wähle einen Wochentag.';
        } elseif (!$timeOk($start) || !$timeOk($end) || $end <= $start) {
            $error = 'Bitte gib eine gültige Uhrzeit an (Ende nach Beginn).';
        } elseif ($subject === '' || str_len($subject) > 64 || str_len($room) > 32 || str_len($teacher) > 64) {
            $error = 'Bitte gib ein Fach an (max. 64 Zeichen).';
        } elseif ((int) q_val('SELECT COUNT(*) FROM lessons WHERE user_id = ?', [$meId]) >= 80) {
            $error = 'Dein Stundenplan ist voll (max. 80 Einträge).';
        } else {
            q_exec(
                'INSERT INTO lessons (user_id, weekday, start_time, end_time, subject, room, teacher, book_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                [$meId, $day, $start, $end, $subject, $room, $teacher, $bookId]
            );
            flash('success', $subject . ' eingetragen.');
            redirect($self);
        }
    }
}

$connected = untis_connected($me);
if ($connected) {
    untis_sync($me);   // refreshes only when the cache is older than 30 minutes
}

// Not connected yet: school search results and the class list of the picked school.
$schoolResults = [];
$searchError = '';
$classes = [];
$classesError = '';
$searching = input('schule') !== '';
if (!$connected) {
    if ($searching && input('q') !== '') {
        try {
            $schoolResults = untis_school_search(input('q'));
            $searchError = $schoolResults ? '' : 'Keine Schule gefunden. Versuch es kürzer, z. B. „LBS Salzburg“.';
        } catch (Throwable $e) {
            $searchError = $e->getMessage();
        }
    }
    if (!$searching) {
        try {
            $classes = untis_public_classes($school['server'], $school['school']);
            $classesError = $classes ? '' : 'Im Stundenplan dieser Schule sind gerade keine Klassen eingetragen. Versuch es später noch einmal.';
        } catch (Throwable $e) {
            $classesError = $e->getMessage();
        }
    }
}
$myClass = mb_strtolower(trim((string) ($me['class_name'] ?? '')));
$noGuest = str_contains($classesError . $untisError, 'Gastzugang');
$status = q_one('SELECT untis_synced_at, untis_error FROM users WHERE id = ?', [$meId]);

$lessons = q_all('SELECT * FROM lessons WHERE user_id = ? ORDER BY weekday, start_time', [$meId]);
$myBooks = books_for($me);
$bookById = array_column($myBooks, null, 'id');
$byDay = [];
foreach ($lessons as $l) {
    $byDay[(int) $l['weekday']][] = $l;
}
$today = (int) date('N');
$now = date('H:i');

// WebUntis week view
// From 17:00 (and at the weekend) the timetable opens on the next school day — even if that is next week.
$focus = schedule_focus_day();
$week = input('w') !== '' ? max(-4, min(6, (int) input('w'))) : (int) round((strtotime('monday this week', $focus) - strtotime('monday this week')) / (7 * 86400));
$monday = strtotime('monday this week') + $week * 7 * 86400;
$untisByDay = [];
if ($connected) {
    foreach (untis_events_between($meId, $monday, $monday + 7 * 86400) as $e) {
        $untisByDay[(int) date('N', (int) $e['start_at'])][] = $e;
    }
}
$untisDays = array_slice(WEEKDAYS, 0, isset($untisByDay[6]) ? 6 : 5, true);

layout_start('Meine Stunden', [
    'active' => 'me',
    'live' => !$searching,   // don't repeat the WebUntis school search every minute
    'back' => url('/home/app/mylbs/'),
    'action' => $connected
        ? '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="do" value="untis_sync"><input type="hidden" name="w" value="' . $week . '"><button class="appbar-btn" aria-label="Aus WebUntis aktualisieren">' . icon('download') . '</button></form>'
        : '<a class="appbar-btn" href="#add" data-focus="#subject" aria-label="Stunde hinzufügen">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Meine Stunden</h1><p><?= $connected ? 'Dein Stundenplan aus WebUntis.' : 'Dein persönlicher Stundenplan für die Berufsschulwoche.' ?><?= date('Y-m-d', $focus) !== date('Y-m-d') ? ' Ab ' . SCHEDULE_NEXT_DAY_FROM . ' Uhr siehst du schon ' . (schedule_day_label($focus) === 'Morgen' ? 'morgen' : 'den ' . schedule_day_label($focus)) . '.' : '' ?></p></div></div>

<?php if ($connected): ?>
    <div class="untis-bar">
        <span class="untis-badge">WebUntis</span>
        <?php if (!empty($me['untis_class'])): ?><strong><?= e($me['untis_class']) ?></strong> <span class="muted small"><?= e($me['untis_school_name'] ?? '') ?> ·</span><?php endif; ?>
        <span class="muted small"><?= $status['untis_synced_at'] ? 'aktualisiert ' . e(time_ago((int) $status['untis_synced_at'])) : 'noch nicht geladen' ?></span>
        <span class="untis-actions">
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="untis_sync"><input type="hidden" name="w" value="<?= $week ?>">
                <button class="btn btn-sm btn-secondary"><?= icon('download') ?> Jetzt aktualisieren</button></form>
            <form method="post" class="inline-form" data-confirm="<?= !empty($me['untis_class']) ? 'Klasse ändern? Danach kannst du eine andere Klasse wählen.' : 'WebUntis trennen? Der Stundenplan wird dann nicht mehr geladen.' ?>"><?= csrf_field() ?><input type="hidden" name="do" value="untis_disconnect">
                <button class="btn btn-sm btn-ghost"><?= !empty($me['untis_class']) ? 'Klasse ändern' : 'Trennen' ?></button></form>
        </span>
    </div>
    <?php if (!empty($status['untis_error'])): ?>
        <div class="alert alert-error"><?= e($status['untis_error']) ?> <span class="small">(Angezeigt wird der zuletzt geladene Stand.)</span></div>
    <?php endif; ?>

    <div class="week-nav">
        <a class="btn btn-sm btn-secondary" href="<?= e($self . '?w=' . ($week - 1)) ?>" aria-label="Vorige Woche"><?= icon('back') ?></a>
        <strong><?= $week === 0 ? 'Diese Woche' : ($week === 1 ? 'Nächste Woche' : ($week === -1 ? 'Letzte Woche' : 'Woche')) ?> · <?= e(date('d.m.', $monday)) ?> – <?= e(date('d.m.', $monday + 4 * 86400)) ?></strong>
        <a class="btn btn-sm btn-secondary" href="<?= e($self . '?w=' . ($week + 1)) ?>" aria-label="Nächste Woche"><?= icon('chevron') ?></a>
    </div>

    <?php if (!$untisByDay): ?>
        <?= empty_state('calendar', 'Keine Stunden in dieser Woche', !empty($me['untis_class']) ? 'Deine Klasse hat diese Woche keinen Unterricht (z. B. kein Lehrgang) – blättere weiter.' : 'Vielleicht keine Schulwoche – blättere zur nächsten Woche.') ?>
    <?php else: ?>
        <?php
        $days = [];
        $items = [];
        $active = 0;
        $weekEvents = [];
        foreach (events_for($me, $monday, $monday + 7 * 86400) as $ev) {
            $weekEvents[(int) date('N', (int) $ev['starts_at'])][] = $ev;
        }
        foreach ($untisDays as $num => $name) {
            $date = $monday + ($num - 1) * 86400;
            $days[$num] = ['name' => $name, 'short' => WEEKDAYS_SHORT[$num], 'date' => $date, 'today' => date('Y-m-d', $date) === date('Y-m-d'), 'events' => $weekEvents[$num] ?? []];
            if (date('Y-m-d', $date) === date('Y-m-d', $focus)) {
                $active = $num;   // today, or from 17:00 the next school day
            }
            foreach ($untisByDay[$num] ?? [] as $e) {
                $s = (int) $e['start_at'];
                $en = (int) $e['end_at'];
                $items[$num][] = [
                    'sm' => (int) date('G', $s) * 60 + (int) date('i', $s), 'em' => (int) date('G', $en) * 60 + (int) date('i', $en),
                    'from' => date('H:i', $s), 'to' => date('H:i', $en), 'subject' => (string) $e['subject'],
                    'where' => implode(' · ', array_filter([$e['room'], $e['info']])), 'cancelled' => (bool) $e['cancelled'],
                    'now' => !$e['cancelled'] && time() >= $s && time() < $en, 'extra' => '',
                    'rows' => [['Raum', (string) $e['room']], ['Lehrkraft / Info', (string) $e['info']]],
                ];
            }
        }
        if (isset($days[input_int('d')])) {
            $active = input_int('d');                       // day picked on the phone (kept across refreshes)
        } elseif (!$active) {
            $active = (int) (array_key_first($items) ?? 1);  // another week: first day with lessons
        }
        echo timetable_html($days, $items, $active);
        ?>
    <?php endif; ?>
<?php else: ?>
    <section class="panel untis-connect" id="untis">
        <div style="display:flex; gap:14px; align-items:center; margin-bottom:12px">
            <span class="untis-badge">WebUntis</span>
            <h2 style="margin:0">Stundenplan automatisch aus WebUntis</h2>
        </div>
        <p class="muted small" style="margin-bottom:14px">Wähle deine Klasse – fertig. Kein Login und kein Passwort: CONNEX lädt den öffentlichen Stundenplan deiner Klasse, inklusive Entfall und Vertretungen.</p>

        <div class="untis-school">
            <span class="muted small">Schule</span>
            <strong><?= e($school['name']) ?></strong>
            <?php if (!$searching): ?><a class="btn btn-sm btn-ghost" href="<?= e($self . '?schule=1&' . $schoolQuery . '#untis') ?>">Andere Schule</a><?php endif; ?>
        </div>

        <?php if ($searching): ?>
            <form method="get" action="<?= e($self) ?>#untis" class="form untis-search">
                <input type="hidden" name="schule" value="1">
                <div class="field">
                    <label for="q">Schule suchen</label>
                    <div class="input-with-button">
                        <input type="search" id="q" name="q" value="<?= e(input('q')) ?>" placeholder="z. B. LBS Salzburg oder Landesberufsschule Graz" minlength="3" required autofocus>
                        <button class="btn btn-secondary"><?= icon('search') ?> Suchen</button>
                    </div>
                </div>
            </form>
            <?php if ($searchError): ?><div class="alert alert-error"><?= e($searchError) ?></div><?php endif; ?>
            <?php if ($schoolResults): ?>
                <div class="untis-schools">
                    <?php foreach ($schoolResults as $r): ?>
                        <a class="untis-school-pick" href="<?= e($self . '?' . http_build_query(['s' => $r['server'], 'sc' => $r['school'], 'sn' => $r['name']]) . '#untis') ?>">
                            <strong><?= e($r['name']) ?></strong><span class="muted small"><?= e($r['address']) ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p><a class="small" href="<?= e($self . '?' . $schoolQuery . '#untis') ?>">Zurück zu <?= e($school['name']) ?></a></p>
        <?php else: ?>
            <?php if ($untisError || $classesError): ?><div class="alert alert-error"><?= e($untisError ?: $classesError) ?></div><?php endif; ?>
            <?php if ($classes): ?>
                <form method="post" action="<?= e($self . '?' . $schoolQuery) ?>" class="form">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="untis_class">
                    <div class="field">
                        <label for="class_id">Deine Klasse</label>
                        <select id="class_id" name="class_id" required>
                            <option value="">Bitte wählen …</option>
                            <?php foreach ($classes as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= (input('class_id') !== '' ? input_int('class_id') === (int) $c['id'] : mb_strtolower($c['name']) === $myClass) ? 'selected' : '' ?>><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <p class="muted small" style="margin-top:6px">Deine Klasse fehlt? Die Liste zeigt die Klassen, die im veröffentlichten Stundenplan stehen – meist erst kurz vor deinem Lehrgang.</p>
                    </div>
                    <button class="btn"><?= icon('check') ?> Stundenplan laden</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>

    <details class="panel" id="ical" style="margin-top:16px" <?= ($icalError || $noGuest) ? 'open' : '' ?>>
        <summary style="cursor:pointer;font-weight:700;font-size:17px;list-style:none;display:flex;gap:8px;align-items:center"><?= icon('download') ?> Andere Möglichkeit: persönlicher iCal-Link</summary>
        <p class="muted small" style="margin:12px 0 14px">Für Schulen ohne öffentlichen Stundenplan. Zeigt genau deinen persönlichen Plan.</p>
        <ol class="how-steps">
            <li><span class="how-num">1</span><div><strong>WebUntis öffnen und anmelden</strong><p class="muted small">Im Browser oder in der Untis-App, wie gewohnt.</p></div></li>
            <li><span class="how-num">2</span><div><strong>iCal-Link aktivieren</strong><p class="muted small">In deinem <strong>Profil</strong> unter <strong>Freigaben</strong> den Zugriff über <strong>iCal</strong> einschalten – oder in der Stundenplan-Ansicht im Menü <strong>⋮</strong> „Abonnieren / iCal“ wählen.</p></div></li>
            <li><span class="how-num">3</span><div><strong>Link kopieren und hier einfügen</strong><p class="muted small">Der Link zeigt nur deinen Stundenplan und lässt sich in WebUntis jederzeit wieder abschalten.</p></div></li>
        </ol>
        <?php if ($icalError): ?><div class="alert alert-error"><?= e($icalError) ?></div><?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="untis_connect">
            <div class="field">
                <label for="untis_url">Dein iCal-Link aus WebUntis</label>
                <div class="input-with-button">
                    <input type="url" id="untis_url" name="untis_url" value="<?= e(input('untis_url')) ?>" placeholder="https://….webuntis.com/…" inputmode="url" autocomplete="off" required>
                    <button type="button" class="btn btn-secondary" data-paste-into="#untis_url" hidden><?= icon('file') ?> Link einfügen</button>
                </div>
            </div>
            <button class="btn btn-secondary"><?= icon('check') ?> Mit iCal-Link verbinden</button>
        </form>
    </details>
<?php endif; ?>

<details class="panel" id="own" style="margin-top:16px" <?= $connected ? ($error ? 'open' : '') : 'open' ?>>
    <summary style="cursor:pointer;font-weight:700;font-size:17px;list-style:none;display:flex;gap:8px;align-items:center"><?= icon('calendar') ?> <?= $connected ? 'Eigene Einträge (zusätzlich)' : 'Oder Stunden selbst eintragen' ?></summary>
    <div style="margin-top:14px">
        <?php if ($lessons): ?>
            <div style="margin-bottom:20px">
            <?php
            $days = [];
            $items = [];
            $toMin = fn(string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
            foreach (array_slice(WEEKDAYS, 0, isset($byDay[6]) ? 6 : 5, true) as $num => $name) {
                $days[$num] = ['name' => $name, 'short' => WEEKDAYS_SHORT[$num], 'date' => null, 'today' => $num === $today];
                foreach ($byDay[$num] ?? [] as $l) {
                    $items[$num][] = [
                        'sm' => $toMin($l['start_time']), 'em' => $toMin($l['end_time']), 'from' => $l['start_time'], 'to' => $l['end_time'],
                        'subject' => (string) $l['subject'], 'where' => implode(' · ', array_filter([$l['room'], $l['teacher']])), 'cancelled' => false,
                        'now' => $num === $today && $now >= $l['start_time'] && $now < $l['end_time'],
                        'rows' => [['Raum', (string) $l['room']], ['Lehrkraft', (string) $l['teacher']]],
                        'book' => !empty($l['book_id']) ? ($bookById[(int) $l['book_id']] ?? null) : null,
                        'extra' => (!empty($l['book_id']) && isset($bookById[(int) $l['book_id']]) ? '<div class="tt-book">' . book_ref($bookById[(int) $l['book_id']]) . '</div>' : '')
                            . '<form method="post" data-confirm="Diese Stunde löschen?">' . csrf_field() . '<input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="' . (int) $l['id'] . '">'
                            . '<button class="icon-btn" aria-label="Löschen">' . icon('x') . '</button></form>',
                    ];
                }
            }
            $focusDay = (int) date('N', $focus);   // from 17:00 the next school day
            echo timetable_html($days, $items, isset($days[$focusDay]) ? $focusDay : (int) (array_key_first($items) ?? 1));
            ?>
            </div>
        <?php endif; ?>

        <div id="add">
            <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="add">
                <div class="form-row">
                    <div class="field"><label for="subject">Fach</label><input type="text" id="subject" name="subject" maxlength="64" list="subjects" required></div>
                    <div class="field"><label for="weekday">Tag</label>
                        <select id="weekday" name="weekday"><?php foreach (WEEKDAYS as $n => $d): ?><option value="<?= $n ?>" <?= $n === min($today, 5) ? 'selected' : '' ?>><?= e($d) ?></option><?php endforeach; ?></select></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="start_time">Beginn</label><input type="time" id="start_time" name="start_time" value="08:00" required></div>
                    <div class="field"><label for="end_time">Ende</label><input type="time" id="end_time" name="end_time" value="08:50" required></div>
                </div>
                <div class="form-row">
                    <div class="field"><label for="room">Raum</label><input type="text" id="room" name="room" maxlength="32" placeholder="z. B. 204"></div>
                    <div class="field"><label for="teacher">Lehrkraft</label><input type="text" id="teacher" name="teacher" maxlength="64"></div>
                </div>
                <?php if ($myBooks): ?><div class="field"><label for="book_id">Schulbuch <span class="muted">(optional)</span></label><?= book_select($myBooks, null) ?></div><?php endif; ?>
                <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
                <button class="btn"><?= icon('plus') ?> Eintragen</button>
            </form>
        </div>
    </div>
</details>
<?php layout_end();
