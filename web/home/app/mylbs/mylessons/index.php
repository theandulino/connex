<?php
/** Meine Stunden — personal weekly timetable. */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$error = '';

if (is_post()) {
    if (input('do') === 'delete') {
        q_exec('DELETE FROM lessons WHERE id = ? AND user_id = ?', [input_int('id'), $meId]);
        redirect(url('/home/app/mylbs/mylessons/'));
    }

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
        redirect(url('/home/app/mylbs/mylessons/'));
    }
}

$lessons = q_all('SELECT * FROM lessons WHERE user_id = ? ORDER BY weekday, start_time', [$meId]);
$myBooks = books_for($me);
$bookById = array_column($myBooks, null, 'id');
$byDay = [];
foreach ($lessons as $l) {
    $byDay[(int) $l['weekday']][] = $l;
}
$today = (int) date('N');
$now = date('H:i');
$days = array_slice(WEEKDAYS, 0, isset($byDay[6]) ? 6 : 5, true);

layout_start('Meine Stunden', [
    'active' => 'me',
    'back' => url('/home/app/mylbs/'),
    'action' => '<a class="appbar-btn" href="#add" data-focus="#subject" aria-label="Stunde hinzufügen">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Meine Stunden</h1><p>Dein persönlicher Stundenplan für die Berufsschulwoche.</p></div></div>

<?php if (!$lessons): ?>
    <?= empty_state('calendar', 'Noch kein Stundenplan', 'Trag deine Stunden unten ein – sie erscheinen dann auch im Feed unter „Heute“.') ?>
    <br>
<?php else: ?>
    <div class="timetable" style="--days:<?= count($days) ?>">
        <?php foreach ($days as $num => $name):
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

<div class="panel" id="add" style="margin-top:20px">
    <h2>Stunde hinzufügen</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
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
<?php layout_end();
