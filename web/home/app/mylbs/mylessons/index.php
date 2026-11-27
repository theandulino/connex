<?php
/** Meine Stunden — timetable from WebUntis (personal iCal link) or entered by hand. */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$error = '';
$untisError = '';
$self = url('/home/app/mylbs/mylessons/');

if (is_post()) {
    $do = input('do');

    if ($do === 'untis_connect') {
        $link = untis_url(input('untis_url'));
        if ($link === null) {
            $untisError = 'Das ist kein WebUntis-iCal-Link. Er beginnt mit https://…webuntis.com/ (oder webcal://…webuntis.com/).';
        } else {
            $result = untis_sync(['id' => $meId, 'untis_ical' => $link], true);
            if ($result['ok']) {
                q_exec('UPDATE users SET untis_ical = ? WHERE id = ?', [$link, $meId]);
                flash('success', 'Mit WebUntis verbunden – ' . $result['count'] . ' Stunden geladen. 🎉');
                redirect($self);
            }
            q_exec('DELETE FROM untis_events WHERE user_id = ?', [$meId]);
            q_exec('UPDATE users SET untis_synced_at = NULL, untis_error = NULL WHERE id = ?', [$meId]);
            $untisError = $result['error'];
        }
    }

    if ($do === 'untis_sync' && !empty($me['untis_ical'])) {
        $result = untis_sync($me, true);
        flash($result['ok'] ? 'success' : 'error', $result['ok'] ? 'Stundenplan aktualisiert.' : $result['error']);
        redirect($self . (input('w') !== '' ? '?w=' . (int) input('w') : ''));
    }

    if ($do === 'untis_disconnect') {
        q_exec('UPDATE users SET untis_ical = NULL, untis_synced_at = NULL, untis_error = NULL WHERE id = ?', [$meId]);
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

$connected = !empty($me['untis_ical']);
if ($connected) {
    untis_sync($me);   // refreshes only when the cache is older than 30 minutes
}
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
$week = max(-4, min(6, (int) input('w', '0')));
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
    'back' => url('/home/app/mylbs/'),
    'action' => $connected
        ? '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="do" value="untis_sync"><input type="hidden" name="w" value="' . $week . '"><button class="appbar-btn" aria-label="Aus WebUntis aktualisieren">' . icon('download') . '</button></form>'
        : '<a class="appbar-btn" href="#add" data-focus="#subject" aria-label="Stunde hinzufügen">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Meine Stunden</h1><p><?= $connected ? 'Dein Stundenplan aus WebUntis.' : 'Dein persönlicher Stundenplan für die Berufsschulwoche.' ?></p></div></div>

<?php if ($connected): ?>
    <div class="untis-bar">
        <span class="untis-badge">WebUntis</span>
        <span class="muted small"><?= $status['untis_synced_at'] ? 'aktualisiert ' . e(time_ago((int) $status['untis_synced_at'])) : 'noch nicht geladen' ?></span>
        <span class="untis-actions">
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="untis_sync"><input type="hidden" name="w" value="<?= $week ?>">
                <button class="btn btn-sm btn-secondary"><?= icon('download') ?> Jetzt aktualisieren</button></form>
            <form method="post" class="inline-form" data-confirm="WebUntis trennen? Der Stundenplan wird dann nicht mehr geladen."><?= csrf_field() ?><input type="hidden" name="do" value="untis_disconnect">
                <button class="btn btn-sm btn-ghost">Trennen</button></form>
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
        <?= empty_state('calendar', 'Keine Stunden in dieser Woche', 'Vielleicht keine Schulwoche – blättere zur nächsten Woche.') ?>
    <?php else: ?>
        <div class="timetable" style="--days:<?= count($untisDays) ?>">
            <?php foreach ($untisDays as $num => $name):
                $date = $monday + ($num - 1) * 86400;
                $isToday = date('Y-m-d', $date) === date('Y-m-d'); ?>
                <section class="day<?= $isToday ? ' today' : '' ?>">
                    <h3><?= e($name) ?> <span class="muted"><?= e(date('d.m.', $date)) ?></span><?= $isToday ? ' · Heute' : '' ?></h3>
                    <?php foreach ($untisByDay[$num] ?? [] as $e):
                        $isNow = !$e['cancelled'] && time() >= (int) $e['start_at'] && time() < (int) $e['end_at']; ?>
                        <div class="lesson<?= $isNow ? ' now' : '' ?><?= $e['cancelled'] ? ' cancelled' : '' ?>">
                            <span class="time"><?= e(date('H:i', (int) $e['start_at'])) ?> – <?= e(date('H:i', (int) $e['end_at'])) ?><?= $isNow ? ' · jetzt' : '' ?></span>
                            <strong><?= e($e['subject']) ?></strong>
                            <?php if ($e['cancelled']): ?><span class="badge badge-cancel">Entfällt</span><?php endif; ?>
                            <?php if ($e['room'] !== '' || $e['info'] !== ''): ?><span class="where"><?= e(implode(' · ', array_filter([$e['room'], $e['info']]))) ?></span><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <?php if (!isset($untisByDay[$num])): ?><p class="muted small">Keine Stunden</p><?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php else: ?>
    <section class="panel untis-connect" id="untis">
        <div style="display:flex; gap:14px; align-items:center; margin-bottom:12px">
            <span class="untis-badge">WebUntis</span>
            <h2 style="margin:0">Stundenplan automatisch aus WebUntis</h2>
        </div>
        <p class="muted small" style="margin-bottom:14px">Einmal verbinden – dann siehst du hier immer deinen aktuellen Stundenplan, inklusive Entfall. Dein WebUntis-Passwort brauchst du dafür nicht.</p>
        <ol class="how-steps">
            <li><span class="how-num">1</span><div><strong>WebUntis öffnen und anmelden</strong><p class="muted small">Im Browser oder in der Untis-App, wie gewohnt.</p></div></li>
            <li><span class="how-num">2</span><div><strong>iCal-Link aktivieren</strong><p class="muted small">In deinem <strong>Profil</strong> unter <strong>Freigaben</strong> den Zugriff über <strong>iCal</strong> einschalten – oder in der Stundenplan-Ansicht im Menü <strong>⋮</strong> „Abonnieren / iCal“ wählen.</p></div></li>
            <li><span class="how-num">3</span><div><strong>Link kopieren und hier einfügen</strong><p class="muted small">Der Link zeigt nur deinen Stundenplan und lässt sich in WebUntis jederzeit wieder abschalten.</p></div></li>
        </ol>
        <?php if ($untisError): ?><div class="alert alert-error"><?= e($untisError) ?></div><?php endif; ?>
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
            <button class="btn"><?= icon('check') ?> Mit WebUntis verbinden</button>
        </form>
    </section>
<?php endif; ?>

<details class="panel" id="own" style="margin-top:16px" <?= $connected ? ($error ? 'open' : '') : 'open' ?>>
    <summary style="cursor:pointer;font-weight:700;font-size:17px;list-style:none;display:flex;gap:8px;align-items:center"><?= icon('calendar') ?> <?= $connected ? 'Eigene Einträge (zusätzlich)' : 'Oder Stunden selbst eintragen' ?></summary>
    <div style="margin-top:14px">
        <?php if ($lessons): ?>
            <div class="timetable" style="--days:<?= isset($byDay[6]) ? 6 : 5 ?>; margin-bottom:20px">
                <?php foreach (array_slice(WEEKDAYS, 0, isset($byDay[6]) ? 6 : 5, true) as $num => $name):
                    if (!isset($byDay[$num]) && $num !== $today) continue; ?>
                    <section class="day<?= $num === $today ? ' today' : '' ?>">
                        <h3><?= e($name) ?><?= $num === $today ? ' · Heute' : '' ?></h3>
                        <?php foreach ($byDay[$num] ?? [] as $l):
                            $isNow = $num === $today && $now >= $l['start_time'] && $now < $l['end_time']; ?>
                            <div class="lesson<?= $isNow ? ' now' : '' ?>">
                                <span class="time"><?= e($l['start_time']) ?> – <?= e($l['end_time']) ?><?= $isNow ? ' · jetzt' : '' ?></span>
                                <strong><?= e($l['subject']) ?></strong>
                                <?php if ($l['room'] !== '' || $l['teacher'] !== ''): ?><span class="where"><?= e(implode(' · ', array_filter([$l['room'], $l['teacher']]))) ?></span><?php endif; ?>
                                <?php if (!empty($l['book_id']) && isset($bookById[(int) $l['book_id']])): ?><div style="margin-top:6px"><?= book_ref($bookById[(int) $l['book_id']]) ?></div><?php endif; ?>
                                <form method="post" data-confirm="Diese Stunde löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $l['id'] ?>">
                                    <button class="icon-btn" aria-label="Löschen"><?= icon('x') ?></button></form>
                            </div>
                        <?php endforeach; ?>
                        <?php if (!isset($byDay[$num])): ?><p class="muted small">Keine Stunden</p><?php endif; ?>
                    </section>
                <?php endforeach; ?>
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
