<?php
/**
 * Admin: Lehrgänge — the 4 Lehrgänge with their dates, which class belongs to which Lehrgang,
 * and the switch that keeps the Lehrgänge apart (see includes/courses.php).
 */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();

if (is_post()) {
    $do = input('do');
    if ($do === 'save') {
        $err = null;
        foreach (courses() as $c) {
            $name = input('name_' . $c['id']);
            $from = input('from_' . $c['id']);
            $to = input('to_' . $c['id']);
            $date = fn(string $d) => $d === '' || (preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false);
            if (str_len($name) < 2 || str_len($name) > 60) {
                $err = 'Jeder Lehrgang braucht einen Namen (2–60 Zeichen).';
            } elseif (!$date($from) || !$date($to)) {
                $err = 'Ungültiges Datum bei „' . $name . '“.';
            } elseif ($from !== '' && $to !== '' && $from > $to) {
                $err = 'Bei „' . $name . '“ liegt das Ende vor dem Beginn.';
            }
            if ($err) {
                break;
            }
            q_exec('UPDATE courses SET name = ?, starts_on = ?, ends_on = ? WHERE id = ?', [$name, $from, $to, $c['id']]);
        }
        if ($err) {
            flash('error', $err);
            redirect(url('/home/app/admin/lehrgaenge/'));
        }
        $ids = array_column(courses(), 'id');
        $assigned = 0;
        db_tx(function () use ($ids, &$assigned) {
            q_exec('DELETE FROM class_courses');
            foreach ((array) ($_POST['class'] ?? []) as $class => $course) {
                $class = strtoupper(trim((string) $class));
                $course = (int) $course;
                if ($class !== '' && str_len($class) <= 32 && in_array($course, $ids, true)) {
                    q_exec('INSERT INTO class_courses (class_name, course_id) VALUES (?, ?)', [$class, $course]);
                    $assigned++;
                }
            }
        });
        $was = courses_enabled();
        set_setting('courses_enabled', empty($_POST['enabled']) ? '0' : '1');
        admin_log('courses', null, $assigned . ' Klassen zugeordnet, Trennung ' . (empty($_POST['enabled']) ? 'aus' : 'an'));
        flash('success', 'Lehrgänge gespeichert.' . (!$was && !empty($_POST['enabled']) ? ' Die Trennung ist jetzt eingeschaltet.' : ''));
    }
    if ($do === 'backfill') {
        $n = course_backfill();
        admin_log('courses', null, "Bestehende Inhalte zugeordnet ($n)");
        flash('success', $n === 1 ? '1 Inhalt zugeordnet.' : "$n Inhalte zugeordnet.");
    }
    redirect(url('/home/app/admin/lehrgaenge/'));
}

// Every class anyone knows: the admin's list, the profiles, and earlier assignments.
$classes = school_classes();
foreach (array_merge(known_classes(), array_keys(class_course_map())) as $c) {
    if (!in_array(strtoupper($c), $classes, true)) {
        $classes[] = strtoupper($c);
    }
}
natcasesort($classes);
$students = [];
foreach (q_all("SELECT class_name, COUNT(*) AS n FROM users WHERE role = 'user' AND banned = 0 GROUP BY class_name") as $r) {
    $students[strtoupper((string) $r['class_name'])] = (int) $r['n'];
}
$map = class_course_map();
$perCourse = [];
foreach ($students as $class => $n) {
    $perCourse[$class === '' ? COURSE_NONE : ($map[$class] ?? COURSE_NONE)] = ($perCourse[$class === '' ? COURSE_NONE : ($map[$class] ?? COURSE_NONE)] ?? 0) + $n;
}
$unassigned = array_values(array_filter($classes, fn($c) => !isset($map[$c]) && ($students[$c] ?? 0) > 0));
$unsorted = 0;
foreach (COURSE_CONTENT as $table => $col) {
    $unsorted += (int) q_val("SELECT COUNT(*) FROM $table t JOIN users u ON u.id = t.$col WHERE u.role = 'user' AND t.course_id IN (0, -1)" . ($table === 'events' ? " AND t.class_name = ''" : ''));
}

layout_start('Lehrgänge', ['active' => 'apps', 'back' => url('/home/app/admin/'), 'narrow' => true]);
?>
<div class="page-head"><div><h1>Lehrgänge</h1><p>Jede Klasse gehört zu einem Lehrgang. Mit eingeschalteter Trennung sehen Schüler:innen nur ihren eigenen Lehrgang.</p></div></div>

<form method="post" class="form">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="save">

    <div class="panel">
        <h2>Trennung</h2>
        <label class="check"><input type="checkbox" name="enabled" value="1" <?= courses_enabled() ? 'checked' : '' ?>>
            <span><strong>Lehrgänge voneinander trennen</strong><br><span class="muted small">Schüler:innen sehen dann nur Personen, Feed, Chats, Schwarzes Brett, Lernhilfe, Lernmaterial und Schultermine ihres Lehrgangs. Lehrkräfte und Admins sehen alles und können beim Posten wählen, für welchen Lehrgang etwas ist.</span></span></label>
        <?php if ($unassigned): ?>
            <div class="alert" style="margin-top:12px">Diese Klassen haben noch keinen Lehrgang: <strong><?= e(implode(', ', $unassigned)) ?></strong>. Ihre Schüler:innen sehen bei eingeschalteter Trennung nur sich gegenseitig und die Lehrkräfte.</div>
        <?php endif; ?>
        <?php if (($perCourse[COURSE_NONE] ?? 0) > 0): ?>
            <p class="hint"><?= (int) $perCourse[COURSE_NONE] ?> Schüler:innen haben keine Klasse oder eine Klasse ohne Lehrgang.</p>
        <?php endif; ?>
    </div>

    <div class="panel">
        <h2>Termine</h2>
        <p class="muted small">Die Termine stehen auf der Website der LBS1. Sie dienen der Übersicht (z. B. „läuft gerade“) – die Trennung gilt immer, auch außerhalb der Lehrgangszeit.</p>
        <?php foreach (courses() as $c): ?>
            <fieldset class="course-box">
                <legend><?= e($c['name']) ?> · <?= (int) ($perCourse[$c['id']] ?? 0) ?> Schüler:innen<?= course_running($c) ? ' <span class="badge badge-ok">läuft gerade</span>' : '' ?></legend>
                <div class="form-row">
                    <div class="field"><label for="name_<?= $c['id'] ?>">Name</label><input type="text" id="name_<?= $c['id'] ?>" name="name_<?= $c['id'] ?>" value="<?= e($c['name']) ?>" maxlength="60" required></div>
                    <div class="field"><label for="from_<?= $c['id'] ?>">Beginn</label><input type="date" id="from_<?= $c['id'] ?>" name="from_<?= $c['id'] ?>" value="<?= e($c['starts_on']) ?>"></div>
                    <div class="field"><label for="to_<?= $c['id'] ?>">Ende</label><input type="date" id="to_<?= $c['id'] ?>" name="to_<?= $c['id'] ?>" value="<?= e($c['ends_on']) ?>"></div>
                </div>
            </fieldset>
        <?php endforeach; ?>
    </div>

    <div class="panel">
        <h2>Klassen</h2>
        <?php if (!$classes): ?>
            <p class="muted">Noch keine Klassen. Leg sie unter <a class="text-link" href="<?= e(url('/home/app/admin/settings/')) ?>">Einstellungen → Klassen</a> an.</p>
        <?php else: ?>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Klasse</th><th>Schüler:innen</th><th>Lehrgang</th></tr></thead>
                    <tbody>
                    <?php foreach ($classes as $class): ?>
                        <tr>
                            <td><strong><?= e($class) ?></strong></td>
                            <td><?= (int) ($students[$class] ?? 0) ?></td>
                            <td><select name="class[<?= e($class) ?>]" aria-label="Lehrgang von <?= e($class) ?>">
                                <option value="">– kein Lehrgang –</option>
                                <?php foreach (courses() as $c): ?><option value="<?= $c['id'] ?>"<?= ($map[$class] ?? 0) === $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
                            </select></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    <button class="btn"><?= icon('check') ?> Speichern</button>
</form>

<form method="post" class="panel form" style="margin-top:16px" data-confirm="Alle bisherigen Beiträge, Brett-Einträge, Lernräume, Materialien und Schultermine von Schüler:innen dem Lehrgang ihrer jetzigen Klasse zuordnen?">
    <?= csrf_field() ?>
    <input type="hidden" name="do" value="backfill">
    <h2>Bestehende Inhalte zuordnen</h2>
    <p class="muted small">Inhalte von Schüler:innen, die vor der Trennung entstanden sind, sehen bisher alle. Hier bekommen sie den Lehrgang der jetzigen Klasse ihrer Verfasser:innen. Neue Inhalte bekommen den Lehrgang automatisch.</p>
    <p class="small"><?= $unsorted ?> Inhalte ohne Lehrgang.</p>
    <button class="btn btn-secondary"<?= $unsorted ? '' : ' disabled' ?>>Jetzt zuordnen</button>
</form>
<?php layout_end();
