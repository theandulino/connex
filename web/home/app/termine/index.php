<?php
/** Termine — school dates (admins/teachers) and class dates (homework, tests, exams) for everyone in the class. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$myClass = (string) $me['class_name'];
$teacher = is_teacher($me);
$error = '';

// Teachers can look at (and add to) any class; students see their own.
$class = $teacher ? input('class', $myClass) : $myClass;
if ($class !== '' && !in_array($class, known_classes(), true) && strcasecmp($class, $myClass) !== 0) {
    $class = $myClass;
}
$back = url('/home/app/termine/', $class !== $myClass ? ['class' => $class] : []);

if (is_post()) {
    live_topic('events');
    $do = input('do');

    if ($do === 'done') {
        $id = input_int('id');
        if (q_val('SELECT id FROM events WHERE id = ?', [$id])) {
            if (!q_exec('DELETE FROM event_done WHERE event_id = ? AND user_id = ?', [$id, $meId])) {
                q_exec('INSERT INTO event_done (event_id, user_id) VALUES (?, ?)', [$id, $meId]);
            }
        }
        live_scope([$meId]);
        if (wants_json()) {
            json_out(['ok' => true, 'done' => (bool) q_val('SELECT 1 FROM event_done WHERE event_id = ? AND user_id = ?', [$id, $meId])]);
        }
        redirect($back);
    }

    if ($do === 'delete') {
        $ev = q_one('SELECT * FROM events WHERE id = ?', [input_int('id')]);
        if ($ev && ((int) $ev['created_by'] === $meId || $teacher)) {
            q_exec('DELETE FROM events WHERE id = ?', [$ev['id']]);
            flash('success', 'Termin gelöscht.');
        }
        redirect($back);
    }

    if ($do === 'add') {
        $kind = input('kind');
        $target = $teacher ? input('target', $class) : $myClass;
        // "@2" = whole Lehrgang 2 (teachers); '' = whole school
        $evCourse = $teacher ? 0 : user_course($me);
        if ($teacher && preg_match('/^@(\d+)$/', $target, $mm) && course_by_id((int) $mm[1])) {
            $evCourse = (int) $mm[1];
            $target = '';
        }
        $title = input('title');
        $desc = input('description');
        $date = input('date');
        $time = input('time');
        $ts = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? strtotime($date . ' ' . ($time !== '' ? $time : '00:00')) : false;

        if (!isset(EVENT_KINDS[$kind])) {
            $error = 'Bitte wähle, was für ein Termin es ist.';
        } elseif (EVENT_KINDS[$kind][2] === 'school' && !$teacher) {
            $error = 'Schultermine können nur Lehrkräfte und Admins eintragen.';
        } elseif ($target === '' && !$teacher) {
            $error = 'Trag zuerst deine Klasse in den Einstellungen ein.';
        } elseif (!can_edit_events($me, $target)) {
            $error = 'Du kannst nur Termine für deine Klasse eintragen.';
        } elseif (str_len($title) < 2 || str_len($title) > 160) {
            $error = 'Bitte gib einen Titel mit 2–160 Zeichen an.';
        } elseif (str_len($desc) > 1000) {
            $error = 'Die Beschreibung ist zu lang (max. 1000 Zeichen).';
        } elseif ($ts === false || ($time !== '' && !preg_match('/^\d{2}:\d{2}$/', $time))) {
            $error = 'Bitte wähle ein gültiges Datum.';
        } elseif ($ts < strtotime('today') - 86400 * 30 || $ts > time() + 86400 * 400) {
            $error = 'Das Datum liegt zu weit in der Vergangenheit oder Zukunft.';
        } elseif ((int) q_val('SELECT COUNT(*) FROM events WHERE created_by = ? AND created_at > ?', [$meId, time() - 86400]) >= 40) {
            $error = 'Du hast heute schon sehr viele Termine eingetragen.';
        } else {
            q_exec(
                'INSERT INTO events (class_name, kind, title, description, starts_at, all_day, created_by, created_at, reminded, course_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$target, $kind, $title, $desc === '' ? null : $desc, $ts, $time === '' ? 1 : 0, $meId, time(), $ts < strtotime('tomorrow') ? 1 : 0, $target === '' ? $evCourse : user_course($me)]
            );
            $ev = q_one('SELECT * FROM events WHERE id = ?', [db_last_id()]);
            [$label, $emoji] = event_kind($kind);
            // Teachers' entries and whole-school dates are announced right away; classmates' entries
            // only come with the reminder the day before (no push storm when a class plans its week).
            if ($teacher || $target === '') {
                push_queue(array_diff(event_audience($ev), [$meId]), 'termine', [
                    'title' => "$emoji $label: $title",
                    'body' => event_when($ev) . ($target !== '' ? " · Klasse $target" : ($evCourse > 0 ? ' · ' . course_name($evCourse) : ' · ganze Schule')),
                    'url' => url('/home/app/termine/'),
                    'tag' => 'event-' . $ev['id'],
                ]);
            }
            flash('success', 'Termin eingetragen.');
            redirect($back);
        }
    }
}

$past = input('past') === '1';
$from = $past ? strtotime('today') - 86400 * 60 : strtotime('today');
$to = $past ? strtotime('today') : strtotime('today') + 86400 * 120;
$events = events_for($me, $from, $to, $class);
if ($past) {
    $events = array_reverse($events);
}
$classes = $teacher ? known_classes() : [];
$open = count(array_filter($events, fn($e) => in_array($e['kind'], ['homework', 'due'], true) && !$e['done']));

layout_start('Termine', [
    'topics' => ['events'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'narrow' => true,
    'action' => '<a class="appbar-btn" href="#new" data-focus="#ev-title" aria-label="Termin eintragen">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Termine</h1><p><?= $class !== '' ? 'Klasse ' . e($class) . ' und ganze Schule' : 'Termine der ganzen Schule' ?><?= !$past && $open ? ' · ' . $open . ' offen' : '' ?></p></div></div>

<?php if ($teacher && $classes): ?>
    <form class="chips wrap" method="get" style="margin-bottom:12px">
        <a class="chip <?= $class === $myClass ? 'active' : '' ?>" href="<?= e(url('/home/app/termine/')) ?>"><?= $myClass !== '' ? e($myClass) : 'Ganze Schule' ?></a>
        <select name="class" class="chip" data-autosubmit-select aria-label="Klasse wählen">
            <option value="">Klasse wählen …</option>
            <?php foreach ($classes as $c): ?><option value="<?= e($c) ?>" <?= $c === $class ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
        </select>
    </form>
<?php elseif ($myClass === ''): ?>
    <div class="alert">Trag deine Klasse in den <a href="<?= e(url('/home/app/mylbs/settings/')) ?>"><u>Einstellungen</u></a> ein, dann siehst du hier auch die Termine deiner Klasse.</div>
<?php endif; ?>

<div class="chips">
    <a class="chip <?= !$past ? 'active' : '' ?>" href="<?= e(url('/home/app/termine/', $class !== $myClass ? ['class' => $class] : [])) ?>">Kommend</a>
    <a class="chip <?= $past ? 'active' : '' ?>" href="<?= e(url('/home/app/termine/', ['past' => 1] + ($class !== $myClass ? ['class' => $class] : []))) ?>">Vergangen</a>
</div>

<?php if (!$events): ?>
    <?= empty_state('calendar', $past ? 'Keine vergangenen Termine' : 'Keine Termine', $past ? '' : 'Trag Hausaufgaben, Tests und Schularbeiten ein – alle in der Klasse sehen sie und werden am Vortag erinnert.') ?>
<?php else: ?>
    <?php $day = ''; foreach ($events as $ev):
        [$label, $emoji] = event_kind($ev['kind']);
        $d = date('Y-m-d', (int) $ev['starts_at']);
        $checkable = in_array($ev['kind'], ['homework', 'due', 'test', 'exam'], true);
        $mayDelete = (int) $ev['created_by'] === $meId || $teacher;
        if ($d !== $day): if ($day !== ''): ?></div><?php endif; $day = $d; ?>
            <?php $lbl = event_day_label((int) $ev['starts_at']); ?>
            <h2 class="section-title event-day"><?= e($lbl) ?><?php if ($lbl !== day_label((int) $ev['starts_at'])): ?><span class="muted small"><?= e(day_label((int) $ev['starts_at'])) ?></span><?php endif; ?></h2>
            <div class="list">
        <?php endif; ?>
        <div class="list-item event<?= $ev['done'] ? ' done' : '' ?>" id="event-<?= (int) $ev['id'] ?>">
            <span class="event-emoji" aria-hidden="true"><?= $emoji ?></span>
            <div class="grow">
                <div class="title"><?= e($ev['title']) ?></div>
                <div class="sub"><?= e($label) ?><?= (int) $ev['all_day'] ? '' : ' · ' . e(date('H:i', (int) $ev['starts_at'])) . ' Uhr' ?> · <?= $ev['class_name'] === '' ? ((int) $ev['course_id'] > 0 ? e(course_name((int) $ev['course_id'])) : 'ganze Schule') : 'Klasse ' . e($ev['class_name']) ?><?= $ev['display_name'] ? ' · von ' . e($ev['display_name']) : '' ?></div>
                <?php if (!empty($ev['description'])): ?><div class="event-desc"><?= rich_text($ev['description']) ?></div><?php endif; ?>
            </div>
            <?php if ($checkable): ?>
                <form method="post" data-event-done>
                    <?= csrf_field() ?><input type="hidden" name="do" value="done"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                    <button class="check-btn<?= $ev['done'] ? ' on' : '' ?>" aria-pressed="<?= $ev['done'] ? 'true' : 'false' ?>" aria-label="<?= $ev['done'] ? 'Als offen markieren' : 'Als erledigt markieren' ?>"><?= icon('check') ?></button>
                </form>
            <?php endif; ?>
            <?php if ($mayDelete): ?>
                <form method="post" data-confirm="Termin „<?= e($ev['title']) ?>“ löschen?">
                    <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
                    <button class="icon-btn" aria-label="Löschen"><?= icon('trash') ?></button>
                </form>
            <?php endif; ?>
        </div>
    <?php endforeach; ?></div>
<?php endif; ?>

<?php if ($myClass !== '' || $teacher): ?>
<div class="panel" id="new" style="margin-top:20px">
    <h2>Termin eintragen</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="add">
        <div class="field">
            <span class="label">Was?</span>
            <div class="chips wrap" role="radiogroup">
                <?php foreach (EVENT_KINDS as $k => [$label, $emoji, $who]): if ($who === 'school' && !$teacher) continue; ?>
                    <label class="segmented" style="padding:0;background:none;position:relative"><input type="radio" name="kind" value="<?= e($k) ?>" <?= $k === (input('kind') ?: 'homework') ? 'checked' : '' ?>><span class="chip"><?= $emoji ?> <?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <?php if ($teacher): ?>
            <div class="field">
                <label for="ev-target">Für</label>
                <select id="ev-target" name="target">
                    <option value="">Ganze Schule<?= courses_enabled() ? ' (alle Lehrgänge)' : '' ?></option>
                    <?php if (courses_enabled()): foreach (courses() as $co): ?><option value="@<?= $co['id'] ?>"><?= e($co['name']) ?> (ganzer Lehrgang)</option><?php endforeach; endif; ?>
                    <?php foreach ($classes as $c): ?><option value="<?= e($c) ?>" <?= $c === $class ? 'selected' : '' ?>>Klasse <?= e($c) ?></option><?php endforeach; ?>
                </select>
            </div>
        <?php endif; ?>
        <div class="field"><label for="ev-title">Titel</label><input type="text" id="ev-title" name="title" maxlength="160" required placeholder="z. B. Mathe S. 42 Nr. 3–7" value="<?= e(is_post() ? input('title') : (input('title') !== '' ? input('title') . ' ' : '')) ?>"<?= !is_post() && input('title') !== '' ? ' autofocus' : '' ?>></div>
        <div class="form-row">
            <div class="field"><label for="ev-date">Datum</label><input type="date" id="ev-date" name="date" required value="<?= e(preg_match('/^\d{4}-\d{2}-\d{2}$/', input('date')) ? input('date') : date('Y-m-d', strtotime('tomorrow'))) ?>"></div>
            <div class="field"><label for="ev-time">Uhrzeit <span class="muted">(optional)</span></label><input type="time" id="ev-time" name="time" value="<?= e(input('time')) ?>"></div>
        </div>
        <div class="field"><label for="ev-desc">Details <span class="muted">(optional)</span></label><textarea id="ev-desc" name="description" rows="2" maxlength="1000" placeholder="Stoff, Seiten, was mitbringen …"><?= e($error ? input('description') : '') ?></textarea></div>
        <p class="muted small"><?= $teacher ? 'Alle Betroffenen bekommen sofort eine Benachrichtigung und am Vortag eine Erinnerung.' : 'Alle in deiner Klasse sehen den Termin und werden am Vortag erinnert.' ?></p>
        <button class="btn"><?= icon('calendar') ?> Eintragen</button>
    </form>
</div>
<?php endif; ?>
<?php layout_end();
