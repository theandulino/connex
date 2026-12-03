<?php
/**
 * Noten — gradebooks after the idea of Easymark (see includes/grades.php).
 *   (no parameters)       teachers: their gradebooks + new one; students: their subjects with the current grade
 *   ?gb=ID                teachers: overview (students × Leistungen); students: their entries + calculator
 *   ?gb=ID&item=ID        Listenbewertung: one Leistung for the whole class
 *   ?gb=ID&student=UID    Einzelbewertung: every Leistung of one student, with comments
 *   ?gb=ID&settings=1     categories + weights, Notenspiegel, visible, calculator, archive, delete
 *   ?gb=ID&export=csv     Excel list      ?gb=ID&print=1   print view (save as PDF in the browser)
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$teacher = is_teacher($me);
$base = url('/home/app/bewertung/');

$gb = input_int('gb') ? gb_find(input_int('gb')) : null;
$canEdit = $gb && gb_can_edit($gb, $me);
if ($gb && !$canEdit && !gb_student_can_see($gb, $me)) {
    flash('error', 'Diese Bewertung gibt es nicht (mehr).');
    redirect($base);
}
$gbUrl = $gb ? url('/home/app/bewertung/', ['gb' => $gb['id']]) : $base;

/** Saves values for [user id => [item id => [value, comment]]]; returns [errors, changed user ids => item titles]. */
function grades_save(array $gb, array $itemsById, array $rows): array
{
    $errors = [];
    $changed = [];
    foreach ($rows as $uid => $vals) {
        foreach ($vals as $iid => [$raw, $comment]) {
            $it = $itemsById[$iid] ?? null;
            if (!$it) {
                continue;
            }
            $v = grade_parse((string) $raw, (string) $gb['mode'], $it['max_points'] !== null ? (int) $it['max_points'] : null);
            if ($v === null) {
                $errors[] = '„' . str_cut((string) $raw, 12) . '“ bei ' . $it['title'] . ' ist kein gültiger Wert.';
                continue;
            }
            $comment = str_cut(trim((string) $comment), 290);
            $old = q_one('SELECT value, comment FROM grade_entries WHERE item_id = ? AND user_id = ?', [$iid, $uid]);
            if ($v === '' && $comment === '') {
                if ($old) {
                    q_exec('DELETE FROM grade_entries WHERE item_id = ? AND user_id = ?', [$iid, $uid]);
                }
                continue;
            }
            if ($old && $old['value'] === $v && $old['comment'] === $comment) {
                continue;
            }
            if ($old) {
                q_exec('UPDATE grade_entries SET value = ?, comment = ?, updated_at = ? WHERE item_id = ? AND user_id = ?', [$v, $comment, time(), $iid, $uid]);
            } else {
                q_exec('INSERT INTO grade_entries (item_id, user_id, value, comment, updated_at) VALUES (?, ?, ?, ?, ?)', [$iid, $uid, $v === '' ? 'nb' : $v, $comment, time()]);
            }
            if (!$old || $old['value'] !== $v) {
                $changed[(int) $uid][] = $it['title'];
            }
        }
    }
    return [$errors, $changed];
}

/** Push "Neue Bewertung" to the students whose entries changed (only for published gradebooks). */
function grades_notify(array $gb, array $changed): void
{
    if (!(int) $gb['published'] || !$changed) {
        return;
    }
    foreach ($changed as $uid => $titles) {
        push_queue([$uid], 'grades', [
            'title' => 'Neue Bewertung in ' . $gb['subject'],
            'body' => implode(', ', array_unique($titles)),
            'url' => url('/home/app/bewertung/', ['gb' => $gb['id']]),
            'tag' => 'grades-' . $gb['id'],
        ]);
    }
}

/* ======================= actions ======================= */
if (is_post()) {
    live_topic('grades');
    $do = input('do');

    if ($do === 'create' && $teacher) {
        $class = strtoupper(input('class_name'));
        $subject = input('subject');
        $mode = input('mode') === 'points' ? 'points' : 'grades';
        if ($class === '' || str_len($class) > 32 || ($subject === '' || str_len($subject) > 64)) {
            flash('error', 'Bitte Klasse und Fach angeben.');
            redirect($base);
        }
        q_exec('INSERT INTO gradebooks (owner_id, class_name, subject, title, mode, categories, scheme, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$meId, $class, $subject, str_cut(input('title'), 115), $mode, json_encode(GRADE_DEFAULT_CATEGORIES, JSON_UNESCAPED_UNICODE), '', time()]);
        flash('success', 'Notenbuch für ' . $subject . ' (' . $class . ') angelegt. Leg jetzt die erste Leistung an.');
        redirect(url('/home/app/bewertung/', ['gb' => db_last_id()]));
    }

    if (!$canEdit) {
        redirect($gbUrl);
    }
    $gbId = (int) $gb['id'];
    $cats = array_column(gb_categories($gb), null, 'k');
    live_scope(array_merge([$meId, (int) $gb['owner_id']], array_map(fn($s) => (int) $s['id'], gb_students($gb))));

    if ($do === 'add_item' || $do === 'edit_item') {
        $item = $do === 'edit_item' ? q_one('SELECT * FROM grade_items WHERE id = ? AND gradebook_id = ?', [input_int('item'), $gbId]) : null;
        $cat = input('category');
        $title = input('title');
        $day = input('day');
        $max = $gb['mode'] === 'points' ? input_int('max_points') : null;
        $factor = str_replace(',', '.', input('factor', '1'));
        $err = match (true) {
            !isset($cats[$cat]) => 'Bitte eine Kategorie wählen.',
            str_len($title) < 1 || str_len($title) > 120 => 'Bitte eine Bezeichnung angeben (max. 120 Zeichen).',
            $day !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) => 'Ungültiges Datum.',
            $gb['mode'] === 'points' && ($max < 1 || $max > 1000) => 'Bitte die maximale Punktezahl angeben (1–1000).',
            !is_numeric($factor) || (float) $factor < 0.25 || (float) $factor > 10 => 'Die Gewichtung muss zwischen 0,25 und 10 liegen.',
            $do === 'add_item' && (int) q_val('SELECT COUNT(*) FROM grade_items WHERE gradebook_id = ?', [$gbId]) >= GRADE_MAX_ITEMS => 'Zu viele Leistungen in diesem Notenbuch.',
            default => null,
        };
        if ($err) {
            flash('error', $err);
            redirect($item ? url('/home/app/bewertung/', ['gb' => $gbId, 'item' => $item['id']]) : $gbUrl);
        }
        $factor = rtrim(rtrim(number_format((float) $factor, 2, '.', ''), '0'), '.');
        if ($item) {
            q_exec('UPDATE grade_items SET category = ?, title = ?, day = ?, max_points = ?, factor = ? WHERE id = ?', [$cat, $title, $day, $max, $factor, $item['id']]);
            flash('success', 'Leistung gespeichert.');
            redirect(url('/home/app/bewertung/', ['gb' => $gbId, 'item' => $item['id']]));
        }
        q_exec('INSERT INTO grade_items (gradebook_id, category, title, day, max_points, factor, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [$gbId, $cat, $title, $day, $max, $factor, time()]);
        redirect(url('/home/app/bewertung/', ['gb' => $gbId, 'item' => db_last_id()]));
    }

    if ($do === 'delete_item') {
        q_exec('DELETE FROM grade_items WHERE id = ? AND gradebook_id = ?', [input_int('item'), $gbId]);
        flash('success', 'Leistung samt Bewertungen gelöscht.');
        redirect($gbUrl);
    }

    if ($do === 'save_item' || $do === 'save_student') {
        $itemsById = array_column(gb_items($gbId), null, 'id');
        $rows = [];
        if ($do === 'save_item') {
            $iid = input_int('item');
            foreach ((array) ($_POST['v'] ?? []) as $uid => $raw) {
                $rows[(int) $uid][$iid] = [is_string($raw) ? $raw : '', $_POST['c'][$uid] ?? ''];
            }
        } else {
            $uid = input_int('student');
            foreach ((array) ($_POST['v'] ?? []) as $iid => $raw) {
                $rows[$uid][(int) $iid] = [is_string($raw) ? $raw : '', $_POST['c'][$iid] ?? ''];
            }
        }
        // only students of this gradebook
        $allowed = array_flip(array_map(fn($s) => (int) $s['id'], gb_students($gb)));
        $rows = array_intersect_key($rows, $allowed);
        [$errors, $changed] = grades_save($gb, $itemsById, $rows);
        grades_notify($gb, $changed);
        flash($errors ? 'error' : 'success', $errors ? implode(' ', array_slice($errors, 0, 3)) . ' Alles andere ist gespeichert.' : 'Gespeichert.');
        redirect($do === 'save_item' ? url('/home/app/bewertung/', ['gb' => $gbId, 'item' => input_int('item')]) : url('/home/app/bewertung/', ['gb' => $gbId, 'student' => input_int('student')]));
    }

    if ($do === 'settings') {
        $newCats = [];
        $names = (array) ($_POST['cat_name'] ?? []);
        $weights = (array) ($_POST['cat_w'] ?? []);
        $keys = (array) ($_POST['cat_k'] ?? []);
        foreach ($names as $i => $name) {
            $name = trim((string) $name);
            if ($name === '') {
                continue;
            }
            $k = preg_match('/^[a-z0-9]{1,16}$/', (string) ($keys[$i] ?? '')) ? (string) $keys[$i] : substr(bin2hex(random_bytes(4)), 0, 8);
            $newCats[] = ['k' => $k, 'name' => str_cut($name, 40), 'w' => max(0, min(100, (float) str_replace(',', '.', (string) ($weights[$i] ?? '0'))))];
        }
        $used = array_column(q_all('SELECT DISTINCT category FROM grade_items WHERE gradebook_id = ?', [$gbId]), 'category');
        $missing = array_diff($used, array_column($newCats, 'k'));
        $scheme = array_map(fn($x) => (float) str_replace(',', '.', (string) $x), (array) ($_POST['scheme'] ?? []));
        $schemeOk = count($scheme) === 4 && $scheme[0] <= 100 && $scheme[0] > $scheme[1] && $scheme[1] > $scheme[2] && $scheme[2] > $scheme[3] && $scheme[3] >= 0;
        if (!$newCats || count($newCats) > 8) {
            flash('error', 'Bitte 1 bis 8 Kategorien angeben.');
        } elseif ($missing) {
            flash('error', 'Eine Kategorie mit Leistungen kann nicht gelöscht werden – zuerst die Leistungen löschen oder umstellen.');
        } elseif ($gb['mode'] === 'points' && !$schemeOk) {
            flash('error', 'Der Notenspiegel muss von „Sehr gut“ nach „Genügend“ kleiner werden (z. B. 87,5 / 75 / 62,5 / 50 %).');
        } else {
            $mode = input('mode') === 'points' ? 'points' : 'grades';
            if ($mode !== $gb['mode'] && q_val('SELECT 1 FROM grade_entries e JOIN grade_items i ON i.id = e.item_id WHERE i.gradebook_id = ?', [$gbId])) {
                $mode = $gb['mode'];   // switching needs an empty gradebook
                flash('error', 'Noten ↔ Punkte lässt sich nur umstellen, solange noch nichts bewertet ist.');
            }
            q_exec('UPDATE gradebooks SET title = ?, subject = ?, mode = ?, categories = ?, scheme = ?, published = ?, calculator = ? WHERE id = ?', [
                str_cut(input('title'), 115), str_cut(input('subject', $gb['subject']), 60) ?: $gb['subject'], $mode,
                json_encode($newCats, JSON_UNESCAPED_UNICODE), $schemeOk ? implode(';', $scheme) : (string) $gb['scheme'],
                empty($_POST['published']) ? 0 : 1, empty($_POST['calculator']) ? 0 : 1, $gbId,
            ]);
            flash('success', 'Einstellungen gespeichert.');
        }
        redirect(url('/home/app/bewertung/', ['gb' => $gbId, 'settings' => 1]));
    }

    if ($do === 'archive') {
        q_exec('UPDATE gradebooks SET archived = 1 - archived WHERE id = ?', [$gbId]);
        flash('success', (int) $gb['archived'] ? 'Wieder aktiv.' : 'Archiviert – Schüler:innen sehen es nicht mehr.');
        redirect($gbUrl);
    }
    if ($do === 'delete' && input('confirm') === $gb['subject']) {
        q_exec('DELETE FROM gradebooks WHERE id = ?', [$gbId]);
        if (is_admin($me)) {
            admin_log('delete_content', null, 'Notenbuch ' . $gb['subject'] . ' ' . $gb['class_name']);
        }
        flash('success', 'Notenbuch gelöscht.');
        redirect($base);
    }
    if ($do === 'takeover' && is_admin($me)) {
        q_exec('UPDATE gradebooks SET owner_id = ? WHERE id = ?', [$meId, $gbId]);
        admin_log('settings', null, 'Notenbuch übernommen: ' . $gb['subject'] . ' ' . $gb['class_name']);
        flash('success', 'Du führst dieses Notenbuch jetzt.');
        redirect($gbUrl);
    }
    redirect($gbUrl);
}

/* ======================= CSV export ======================= */
if ($canEdit && input('export') === 'csv') {
    $items = gb_items((int) $gb['id']);
    $entries = gb_entries((int) $gb['id']);
    $cats = array_column(gb_categories($gb), 'name', 'k');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="noten-' . preg_replace('/[^A-Za-z0-9_-]+/', '_', $gb['class_name'] . '-' . $gb['subject']) . '-' . date('Y-m-d') . '.csv"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    fputcsv($out, array_map($cell, array_merge(['Schüler:in', 'Klasse'], array_map(fn($it) => $it['title'] . ' (' . ($cats[$it['category']] ?? '') . ($it['day'] ? ', ' . date('d.m.Y', strtotime($it['day'])) : '') . ($it['max_points'] ? ', max ' . $it['max_points'] : '') . ')', $items), ['Zwischenstand', 'Note'])), ';', '"', '');
    foreach (gb_students($gb) as $s) {
        $mine = $entries[(int) $s['id']] ?? [];
        $st = gb_standing($gb, $items, $mine);
        fputcsv($out, array_map($cell, array_merge([$s['display_name'], $s['class_name']],
            array_map(fn($it) => isset($mine[(int) $it['id']]) ? grade_display((string) $mine[(int) $it['id']]['value']) : '', $items),
            [$st['pct'] !== null ? number_format($st['pct'], 1, ',', '') . ' %' : ($st['avg'] !== null ? number_format($st['avg'], 2, ',', '') : ''), $st['grade'] ?? ''])), ';', '"', '');
    }
    fclose($out);
    exit;
}

/* ======================= views ======================= */
$valueHint = fn(array $gb) => $gb['mode'] === 'points'
    ? 'Punkte, oder Mitarbeit + / o+ / o / o− / − (100 / 75 / 50 / 25 / 0 % der Punkte), NB = nicht beurteilt, FEHLT = muss nachgebracht werden (zählt 0 Punkte)'
    : 'Note 1–5 (auch 2,5), oder Mitarbeit + / o+ / o / o− / − (zählt 1 / 2 / 3 / 4 / 5), NB = nicht beurteilt, FEHLT = muss nachgebracht werden (zählt 5)';

$badge = function (?array $entry, array $gb, array $item): string {
    if (!$entry) {
        return '<span class="gv gv-none">–</span>';
    }
    $v = (string) $entry['value'];
    $max = $item['max_points'] !== null ? (int) $item['max_points'] : null;
    return '<span class="gv gv-' . grade_tone($v, (string) $gb['mode'], $max) . '"' . ($entry['comment'] !== '' ? ' title="' . e($entry['comment']) . '"' : '') . '>'
        . e(grade_display($v)) . ($gb['mode'] === 'points' && is_numeric($v) ? '<small>/' . $max . '</small>' : '') . '</span>';
};

/* ----- list of gradebooks ----- */
if (!$gb) {
    layout_start('Noten', ['active' => 'apps', 'back' => url('/home/app/'), 'topics' => ['grades']]);
    echo '<div class="page-head"><div><h1>Noten</h1><p>' . ($teacher ? 'Deine Notenbücher – Leistungen erfassen, gewichten, Noten berechnen.' : 'Deine Bewertungen in allen Fächern – nachvollziehbar und mit Notenkalkulator.') . '</p></div></div>';
    $open = grades_open_tasks($me);
    if ($open) {
        echo '<div class="panel"><h2>Offene Aufgaben</h2><div class="list">';
        foreach (array_slice($open, 0, 12) as $o) {
            if ($teacher) {
                echo '<a class="list-item" href="' . e(url('/home/app/bewertung/', ['gb' => $o['gb']['id'], 'item' => $o['item']['id']])) . '"><div class="grow"><div class="title">' . e($o['gb']['subject'] . ': ' . $o['item']['title']) . '</div><div class="sub">Klasse ' . e($o['gb']['class_name']) . ($o['item']['day'] ? ' · ' . e(date('d.m.Y', strtotime($o['item']['day']))) : '') . '</div></div><span class="meta">' . $o['done'] . '/' . $o['of'] . ' Einträge</span></a>';
            } else {
                echo '<a class="list-item" href="' . e(url('/home/app/bewertung/', ['gb' => $o['gb_id']])) . '"><div class="grow"><div class="title">' . e($o['subject'] . ': ' . $o['title']) . '</div><div class="sub">' . ($o['day'] ? e(date('d.m.Y', strtotime($o['day']))) : '') . '</div></div><span class="gv gv-bad">FEHLT</span></a>';
            }
        }
        echo '</div><p class="hint">NB = nicht beurteilt (kann nachgebracht werden) · FEHLT = muss nachgebracht werden</p></div>';
    }
    if ($teacher) {
        $mine = q_all('SELECT g.*, (SELECT COUNT(*) FROM grade_items i WHERE i.gradebook_id = g.id) AS items FROM gradebooks g WHERE g.owner_id = ? ORDER BY g.archived, g.class_name, g.subject', [$meId]);
        echo '<div class="list">';
        foreach ($mine as $g) {
            echo '<a class="list-item" href="' . e(url('/home/app/bewertung/', ['gb' => $g['id']])) . '"' . ((int) $g['archived'] ? ' style="opacity:.55"' : '') . '><span class="tile-icon" style="margin:0">' . icon('grade') . '</span><div class="grow"><div class="title">' . e($g['subject']) . ($g['title'] !== '' ? ' – ' . e($g['title']) : '') . '</div><div class="sub">Klasse ' . e($g['class_name']) . ' · ' . ($g['mode'] === 'points' ? 'Punkte' : 'Noten') . ' · ' . (int) $g['items'] . ' Leistungen' . ((int) $g['published'] ? '' : ' · für Schüler:innen verborgen') . ((int) $g['archived'] ? ' · archiviert' : '') . '</div></div>' . icon('chevron', 'chev') . '</a>';
        }
        echo '</div>';
        if (!$mine) {
            echo empty_state('grade', 'Noch kein Notenbuch', 'Leg unten eines pro Klasse und Fach an.');
        }
        if (is_admin($me)) {
            $orphans = q_all('SELECT * FROM gradebooks WHERE owner_id IS NULL OR owner_id != ? ORDER BY class_name, subject', [$meId]);
            if ($orphans) {
                echo '<h2 class="section-title">Alle Notenbücher (Admin)</h2><div class="list">';
                foreach ($orphans as $g) {
                    $who = $g['owner_id'] ? q_val('SELECT display_name FROM users WHERE id = ?', [$g['owner_id']]) : null;
                    echo '<a class="list-item" href="' . e(url('/home/app/bewertung/', ['gb' => $g['id']])) . '"><div class="grow"><div class="title">' . e($g['subject']) . ' · ' . e($g['class_name']) . '</div><div class="sub">' . ($who ? 'von ' . e($who) : '<strong>ohne Lehrkraft</strong> (Konto gelöscht)') . '</div></div>' . icon('chevron', 'chev') . '</a>';
                }
                echo '</div>';
            }
        }
        $classes = school_classes() ?: known_classes(); ?>
        <form method="post" class="panel form" style="margin-top:16px">
            <?= csrf_field() ?><input type="hidden" name="do" value="create">
            <h2>Neues Notenbuch</h2>
            <div class="form-row">
                <div class="field"><label for="nb-class">Klasse</label><input type="text" id="nb-class" name="class_name" list="nb-classes" maxlength="32" required autocapitalize="characters"><datalist id="nb-classes"><?php foreach ($classes as $c): ?><option value="<?= e($c) ?>"><?php endforeach; ?></datalist></div>
                <div class="field"><label for="nb-subject">Fach</label><input type="text" id="nb-subject" name="subject" list="nb-subjects" maxlength="64" required><datalist id="nb-subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist></div>
            </div>
            <div class="field"><label for="nb-title">Zusatz <span class="muted">(optional, z. B. „1. Lehrgang 2026/27“)</span></label><input type="text" id="nb-title" name="title" maxlength="115"></div>
            <div class="segmented">
                <label><input type="radio" name="mode" value="grades" checked><span>Notendurchschnitt (1–5)</span></label>
                <label><input type="radio" name="mode" value="points"><span>Punkteschema (Notenspiegel)</span></label>
            </div>
            <button class="btn"><?= icon('plus') ?> Anlegen</button>
        </form>
        <?php
    } else {
        $books = gb_for_student($me);
        if (!$books) {
            echo empty_state('grade', 'Noch keine Bewertungen', 'Sobald eine Lehrkraft für deine Klasse ein Notenbuch führt, siehst du hier deine Noten.');
        }
        echo '<div class="list">';
        foreach ($books as $g) {
            $st = gb_standing($g, gb_items((int) $g['id']), gb_entries((int) $g['id'], $meId)[$meId] ?? []);
            echo '<a class="list-item" href="' . e(url('/home/app/bewertung/', ['gb' => $g['id']])) . '"><span class="grade-big grade-' . ($st['grade'] ?? 0) . '">' . ($st['grade'] ?? '–') . '</span><div class="grow"><div class="title">' . e($g['subject']) . '</div><div class="sub">' . e($g['teacher_name'] ?? '') . ($st['grade'] !== null ? ' · ' . e(grade_standing_text($st)) : ' · noch keine Bewertung') . '</div></div>' . icon('chevron', 'chev') . '</a>';
        }
        echo '</div><p class="hint" style="margin-top:12px">Eigene Noten nur für dich (ohne Lehrkraft): <a class="text-link" href="' . e(url('/home/app/noten/')) . '">Notenrechner</a></p>';
    }
    layout_end();
    exit;
}

$gbId = (int) $gb['id'];
$items = gb_items($gbId);
$cats = gb_categories($gb);
$catNames = array_column($cats, 'name', 'k');
$title = $gb['subject'] . ' · ' . $gb['class_name'];

/* ----- student view ----- */
if (!$canEdit) {
    $entries = gb_entries($gbId, $meId)[$meId] ?? [];
    $st = gb_standing($gb, $items, $entries);
    layout_start($gb['subject'], ['active' => 'apps', 'back' => $base, 'narrow' => true, 'topics' => ['grades']]);
    $teacherName = $gb['owner_id'] ? (string) q_val('SELECT display_name FROM users WHERE id = ?', [$gb['owner_id']]) : ''; ?>
    <div class="page-head"><div><h1><?= e($gb['subject']) ?></h1><p><?= e($teacherName) ?><?= $gb['title'] !== '' ? ' · ' . e($gb['title']) : '' ?></p></div></div>
    <div class="panel grade-summary">
        <span class="grade-big grade-<?= $st['grade'] ?? 0 ?>"><?= $st['grade'] ?? '–' ?></span>
        <div>
            <strong><?= $st['grade'] !== null ? e(GRADE_LABELS[$st['grade']]) : 'Noch keine Bewertung' ?></strong>
            <div class="muted small"><?= $st['grade'] !== null ? 'Zwischenstand: ' . e(grade_standing_text($st)) : '' ?></div>
            <div class="grade-cats">
                <?php foreach ($cats as $c): $cs = $st['cats'][$c['k']] ?? null; ?>
                    <span class="gcat"><?= e($c['name']) ?> (<?= (float) $c['w'] ?> %): <strong><?= $cs && $cs['n'] ? ($cs['pct'] !== null ? number_format($cs['pct'], 0, ',', '') . ' %' : number_format((float) $cs['avg'], 1, ',', '')) : '–' ?></strong></span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php foreach ($cats as $c): $catItems = array_filter($items, fn($it) => $it['category'] === $c['k']); if (!$catItems) { continue; } ?>
        <div class="panel">
            <h2><?= e($c['name']) ?> <span class="muted small">· zählt <?= (float) $c['w'] ?> %</span></h2>
            <div class="list">
            <?php foreach ($catItems as $it): $en = $entries[(int) $it['id']] ?? null; ?>
                <div class="list-item">
                    <div class="grow"><div class="title"><?= e($it['title']) ?></div>
                        <div class="sub"><?= $it['day'] ? e(date('d.m.Y', strtotime($it['day']))) : '' ?><?= (float) $it['factor'] != 1.0 ? ' · zählt ' . e(str_replace('.', ',', $it['factor'])) . '-fach' : '' ?><?= $en && $en['comment'] !== '' ? ' · ' . e($en['comment']) : '' ?></div></div>
                    <?= $badge($en, $gb, $it) ?>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
    <?php endforeach; ?>
    <?php if (!$items): ?><?= empty_state('grade', 'Noch keine Leistungen eingetragen') ?><?php endif; ?>
    <?php if ($gb['mode'] === 'points'): $sch = gb_scheme($gb); ?>
        <p class="muted small">Notenspiegel: Sehr gut ab <?= str_replace('.', ',', (string) $sch[0]) ?> %, Gut ab <?= str_replace('.', ',', (string) $sch[1]) ?> %, Befriedigend ab <?= str_replace('.', ',', (string) $sch[2]) ?> %, Genügend ab <?= str_replace('.', ',', (string) $sch[3]) ?> %.</p>
    <?php endif; ?>
    <p class="muted small">NB = nicht beurteilt (kann nachgebracht werden, zählt nicht) · FEHLT = muss nachgebracht werden (zählt <?= $gb['mode'] === 'points' ? '0 Punkte' : 'als 5' ?>) · Mitarbeit + / o+ / o / o− / − zählt <?= $gb['mode'] === 'points' ? '100 / 75 / 50 / 25 / 0 % der Punkte' : '1 / 2 / 3 / 4 / 5' ?>.</p>

    <?php if ((int) $gb['calculator'] && $items): ?>
    <div class="panel grade-calc" data-gradecalc="<?= e(gb_calc_json($gb, $items, $entries)) ?>">
        <h2>🧮 Notenkalkulator</h2>
        <p class="muted small">Was wäre, wenn …? Trag erwartete <?= $gb['mode'] === 'points' ? 'Punkte' : 'Noten' ?> für kommende Leistungen ein – nur zum Ausprobieren, nichts wird gespeichert.</p>
        <div data-calc-rows></div>
        <button type="button" class="btn btn-secondary btn-sm" data-calc-add>+ Leistung dazurechnen</button>
        <div class="calc-result" data-calc-result></div>
    </div>
    <noscript><p class="muted small">Der Notenkalkulator braucht JavaScript.</p></noscript>
    <?php endif;
    layout_end();
    exit;
}

/* ----- teacher: print view ----- */
$students = gb_students($gb);
$entries = gb_entries($gbId);
$owner = $gb['owner_id'] ? q_one('SELECT display_name FROM users WHERE id = ?', [$gb['owner_id']]) : null;
$tabs = '<div class="chips">'
    . '<a class="chip' . (!input('settings') && !input_int('item') && !input_int('student') ? ' active' : '') . '" href="' . e($gbUrl) . '">Übersicht</a>'
    . '<a class="chip' . (input('settings') ? ' active' : '') . '" href="' . e(url('/home/app/bewertung/', ['gb' => $gbId, 'settings' => 1])) . '">Einstellungen</a>'
    . '<a class="chip" href="' . e(url('/home/app/bewertung/', ['gb' => $gbId, 'export' => 'csv'])) . '">' . icon('download') . ' Excel</a>'
    . '<a class="chip" href="' . e(url('/home/app/bewertung/', ['gb' => $gbId, 'print' => 1])) . '">Drucken / PDF</a></div>';
$itemHead = function (array $it) use ($catNames): string {
    return e($it['title']) . '<small>' . e($catNames[$it['category']] ?? '') . ($it['day'] ? ' · ' . e(date('d.m.', strtotime($it['day']))) : '') . ($it['max_points'] ? ' · ' . (int) $it['max_points'] . ' P' : '') . ((float) $it['factor'] != 1.0 ? ' · ×' . e(str_replace('.', ',', $it['factor'])) : '') . '</small>';
};
$catSelect = function (string $current) use ($cats): string {
    $h = '<select name="category" required>';
    foreach ($cats as $c) {
        $h .= '<option value="' . e($c['k']) . '"' . ($c['k'] === $current ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    }
    return $h . '</select>';
};

if (input('print') === '1') {
    layout_start('Notenliste ' . $title, ['back' => $gbUrl, 'body_class' => 'print-page', 'live' => false]); ?>
    <div class="page-head"><div><h1><?= e($gb['subject']) ?> · Klasse <?= e($gb['class_name']) ?></h1><p><?= e($owner['display_name'] ?? '') ?> · Stand <?= e(date('d.m.Y')) ?><?= $gb['title'] !== '' ? ' · ' . e($gb['title']) : '' ?></p></div></div>
    <p class="no-print"><button type="button" class="btn" data-print><?= icon('download') ?> Drucken oder als PDF speichern</button></p>
    <div class="table-wrap"><table class="grade-table">
        <thead><tr><th>Schüler:in</th><?php foreach ($items as $it): ?><th><?= $itemHead($it) ?></th><?php endforeach; ?><th>Stand</th><th>Note</th></tr></thead>
        <tbody><?php foreach ($students as $s): $mine = $entries[(int) $s['id']] ?? []; $st = gb_standing($gb, $items, $mine); ?>
            <tr><td><?= e($s['display_name']) ?></td><?php foreach ($items as $it): ?><td><?= $badge($mine[(int) $it['id']] ?? null, $gb, $it) ?></td><?php endforeach; ?>
                <td><?= $st['pct'] !== null ? number_format($st['pct'], 1, ',', '') . ' %' : ($st['avg'] !== null ? number_format($st['avg'], 2, ',', '') : '–') ?></td><td><strong><?= $st['grade'] ?? '–' ?></strong></td></tr>
        <?php endforeach; ?></tbody>
    </table></div>
    <p class="muted small">Gewichtung: <?= e(implode(', ', array_map(fn($c) => $c['name'] . ' ' . (float) $c['w'] . ' %', $cats))) ?></p>
    <?php layout_end();
    exit;
}

layout_start($title, ['active' => 'apps', 'back' => $base, 'topics' => ['grades']]); ?>
<div class="page-head"><div><h1><?= e($gb['subject']) ?> · Klasse <?= e($gb['class_name']) ?></h1>
    <p><?= $gb['mode'] === 'points' ? 'Punkteschema' : 'Notendurchschnitt' ?> · <?= count($students) ?> Schüler:innen · <?= count($items) ?> Leistungen<?= (int) $gb['published'] ? '' : ' · <strong>für Schüler:innen verborgen</strong>' ?><?= (int) $gb['archived'] ? ' · archiviert' : '' ?><?= $owner && (int) $gb['owner_id'] !== $meId ? ' · geführt von ' . e($owner['display_name']) : '' ?><?= !$owner ? ' · <strong>ohne Lehrkraft</strong>' : '' ?></p></div></div>
<?php if (is_admin($me) && (int) $gb['owner_id'] !== $meId): ?>
    <form method="post" class="panel" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="do" value="takeover"><span class="grow small">Als Admin kannst du dieses Notenbuch übernehmen (z. B. wenn die Lehrkraft nicht mehr da ist).</span><button class="btn btn-secondary btn-sm">Übernehmen</button></form>
<?php endif; ?>
<?= $tabs ?>

<?php
/* ----- teacher: Listenbewertung (one item) ----- */
if ($iid = input_int('item')):
    $item = q_one('SELECT * FROM grade_items WHERE id = ? AND gradebook_id = ?', [$iid, $gbId]);
    if (!$item) {
        echo empty_state('grade', 'Diese Leistung gibt es nicht mehr.');
        layout_end();
        exit;
    } ?>
    <form method="post" class="panel form">
        <?= csrf_field() ?><input type="hidden" name="do" value="save_item"><input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
        <h2><?= e($item['title']) ?> <span class="muted small">· <?= e($catNames[$item['category']] ?? '') ?><?= $item['day'] ? ' · ' . e(date('d.m.Y', strtotime($item['day']))) : '' ?><?= $item['max_points'] ? ' · max. ' . (int) $item['max_points'] . ' Punkte' : '' ?></span></h2>
        <p class="hint"><?= e($valueHint($gb)) ?></p>
        <div class="table-wrap"><table class="grade-entry">
            <thead><tr><th>Schüler:in</th><th><?= $gb['mode'] === 'points' ? 'Punkte' : 'Note' ?></th><th>Kommentar <span class="muted">(sieht die Person)</span></th></tr></thead>
            <tbody>
            <?php foreach ($students as $s): $en = $entries[(int) $s['id']][(int) $item['id']] ?? null; ?>
                <tr><td><a href="<?= e(url('/home/app/bewertung/', ['gb' => $gbId, 'student' => $s['id']])) ?>"><?= e($s['display_name']) ?></a><?= strcasecmp($s['class_name'], $gb['class_name']) !== 0 ? ' <span class="muted small">(jetzt ' . e($s['class_name'] ?: 'ohne Klasse') . ')</span>' : '' ?></td>
                    <td><input type="text" name="v[<?= (int) $s['id'] ?>]" value="<?= $en ? e(grade_display((string) $en['value'])) : '' ?>" class="grade-input" inputmode="decimal" autocomplete="off" aria-label="Bewertung <?= e($s['display_name']) ?>" list="grade-tokens"></td>
                    <td><input type="text" name="c[<?= (int) $s['id'] ?>]" value="<?= e($en['comment'] ?? '') ?>" maxlength="290" autocomplete="off" aria-label="Kommentar <?= e($s['display_name']) ?>"></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
        <datalist id="grade-tokens"><option value="+"><option value="o+"><option value="o"><option value="o−"><option value="−"><option value="NB"><option value="FEHLT"></datalist>
        <?php if (!$students): ?><p class="muted">In Klasse <?= e($gb['class_name']) ?> ist noch niemand.</p><?php endif; ?>
        <button class="btn"><?= icon('check') ?> Speichern</button>
    </form>
    <details class="panel">
        <summary><strong>Leistung bearbeiten oder löschen</strong></summary>
        <form method="post" class="form" style="margin-top:12px">
            <?= csrf_field() ?><input type="hidden" name="do" value="edit_item"><input type="hidden" name="item" value="<?= (int) $item['id'] ?>">
            <div class="form-row">
                <div class="field"><label>Kategorie</label><?= $catSelect((string) $item['category']) ?></div>
                <div class="field"><label for="ei-title">Bezeichnung</label><input type="text" id="ei-title" name="title" value="<?= e($item['title']) ?>" maxlength="120" required></div>
            </div>
            <div class="form-row">
                <div class="field"><label for="ei-day">Datum</label><input type="date" id="ei-day" name="day" value="<?= e($item['day']) ?>"></div>
                <?php if ($gb['mode'] === 'points'): ?><div class="field"><label for="ei-max">Max. Punkte</label><input type="number" id="ei-max" name="max_points" min="1" max="1000" value="<?= (int) $item['max_points'] ?>" required></div><?php endif; ?>
                <div class="field"><label for="ei-f">Gewichtung</label><input type="text" id="ei-f" name="factor" value="<?= e(str_replace('.', ',', $item['factor'])) ?>" inputmode="decimal"></div>
            </div>
            <button class="btn btn-secondary">Speichern</button>
        </form>
        <form method="post" style="margin-top:12px" data-confirm="Leistung „<?= e($item['title']) ?>“ samt allen Bewertungen löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete_item"><input type="hidden" name="item" value="<?= (int) $item['id'] ?>"><button class="btn btn-ghost btn-sm" style="color:var(--danger)"><?= icon('trash') ?> Löschen</button></form>
    </details>
<?php
/* ----- teacher: Einzelbewertung (one student) ----- */
elseif ($sid = input_int('student')):
    $s = null;
    foreach ($students as $x) {
        if ((int) $x['id'] === $sid) {
            $s = $x;
        }
    }
    if (!$s) {
        echo empty_state('user', 'Diese Person ist nicht in diesem Notenbuch.');
        layout_end();
        exit;
    }
    $mine = $entries[$sid] ?? [];
    $st = gb_standing($gb, $items, $mine); ?>
    <div class="panel grade-summary">
        <span class="grade-big grade-<?= $st['grade'] ?? 0 ?>"><?= $st['grade'] ?? '–' ?></span>
        <div><strong><?= e($s['display_name']) ?></strong><div class="muted small"><?= e(grade_standing_text($st)) ?></div>
            <div class="grade-cats"><?php foreach ($cats as $c): $cs = $st['cats'][$c['k']] ?? null; ?><span class="gcat"><?= e($c['name']) ?>: <strong><?= $cs && $cs['n'] ? ($cs['pct'] !== null ? number_format($cs['pct'], 0, ',', '') . ' %' : number_format((float) $cs['avg'], 1, ',', '')) : '–' ?></strong></span><?php endforeach; ?></div></div>
    </div>
    <form method="post" class="panel form">
        <?= csrf_field() ?><input type="hidden" name="do" value="save_student"><input type="hidden" name="student" value="<?= $sid ?>">
        <p class="hint"><?= e($valueHint($gb)) ?></p>
        <div class="table-wrap"><table class="grade-entry">
            <thead><tr><th>Leistung</th><th><?= $gb['mode'] === 'points' ? 'Punkte' : 'Note' ?></th><th>Kommentar</th></tr></thead>
            <tbody><?php foreach ($items as $it): $en = $mine[(int) $it['id']] ?? null; ?>
                <tr><td><?= $itemHead($it) ?></td>
                    <td><input type="text" name="v[<?= (int) $it['id'] ?>]" value="<?= $en ? e(grade_display((string) $en['value'])) : '' ?>" class="grade-input" inputmode="decimal" autocomplete="off" list="grade-tokens" aria-label="Bewertung <?= e($it['title']) ?>"></td>
                    <td><input type="text" name="c[<?= (int) $it['id'] ?>]" value="<?= e($en['comment'] ?? '') ?>" maxlength="290" autocomplete="off" aria-label="Kommentar <?= e($it['title']) ?>"></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
        <datalist id="grade-tokens"><option value="+"><option value="o+"><option value="o"><option value="o−"><option value="−"><option value="NB"><option value="FEHLT"></datalist>
        <?php if (!$items): ?><p class="muted">Noch keine Leistungen.</p><?php endif; ?>
        <button class="btn"><?= icon('check') ?> Speichern</button>
    </form>
<?php
/* ----- teacher: settings ----- */
elseif (input('settings')):
    $sch = gb_scheme($gb); ?>
    <form method="post" class="panel form">
        <?= csrf_field() ?><input type="hidden" name="do" value="settings">
        <h2>Allgemein</h2>
        <div class="form-row">
            <div class="field"><label for="st-subject">Fach</label><input type="text" id="st-subject" name="subject" value="<?= e($gb['subject']) ?>" maxlength="60" required></div>
            <div class="field"><label for="st-title">Zusatz</label><input type="text" id="st-title" name="title" value="<?= e($gb['title']) ?>" maxlength="115"></div>
        </div>
        <div class="segmented">
            <label><input type="radio" name="mode" value="grades"<?= $gb['mode'] !== 'points' ? ' checked' : '' ?>><span>Notendurchschnitt</span></label>
            <label><input type="radio" name="mode" value="points"<?= $gb['mode'] === 'points' ? ' checked' : '' ?>><span>Punkteschema</span></label>
        </div>
        <label class="check"><input type="checkbox" name="published" value="1"<?= (int) $gb['published'] ? ' checked' : '' ?>> <span>Schüler:innen sehen ihre Bewertungen</span></label>
        <label class="check"><input type="checkbox" name="calculator" value="1"<?= (int) $gb['calculator'] ? ' checked' : '' ?>> <span>Notenkalkulator erlauben („Was wäre, wenn …?“)</span></label>

        <h2 style="margin-top:12px">Kategorien &amp; Gewichtung</h2>
        <p class="hint">Jede Kategorie bekommt einen Durchschnitt; die Gesamtnote ist der gewichtete Durchschnitt der Kategorien (Gewichte in %, Kategorien ohne Bewertung zählen nicht). Leeres Namensfeld = Kategorie entfernen.</p>
        <?php foreach (array_merge($cats, [['k' => '', 'name' => '', 'w' => '']]) as $c): ?>
            <div class="form-row">
                <input type="hidden" name="cat_k[]" value="<?= e($c['k']) ?>">
                <div class="field"><label>Kategorie</label><input type="text" name="cat_name[]" value="<?= e($c['name']) ?>" maxlength="40"<?= $c['k'] === '' ? ' placeholder="Neue Kategorie …"' : '' ?>></div>
                <div class="field"><label>Gewicht (%)</label><input type="text" name="cat_w[]" value="<?= e((string) $c['w']) ?>" inputmode="decimal"></div>
            </div>
        <?php endforeach; ?>

        <h2 style="margin-top:12px">Notenspiegel <span class="muted small">(Punkteschema)</span></h2>
        <div class="form-row">
            <?php foreach ([1, 2, 3, 4] as $i => $g): ?>
                <div class="field"><label><?= e(GRADE_LABELS[$g]) ?> ab %</label><input type="text" name="scheme[]" value="<?= e(str_replace('.', ',', (string) $sch[$i])) ?>" inputmode="decimal"></div>
            <?php endforeach; ?>
        </div>
        <p class="hint">Darunter: Nicht genügend.</p>
        <button class="btn"><?= icon('check') ?> Speichern</button>
    </form>
    <div class="panel" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="archive"><button class="btn btn-secondary"><?= (int) $gb['archived'] ? 'Wieder aktivieren' : 'Archivieren' ?></button></form>
        <form method="post" class="form" style="display:flex;gap:8px;align-items:flex-end;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="do" value="delete">
            <div class="field" style="margin:0"><label for="del-confirm">Zum Löschen „<?= e($gb['subject']) ?>“ eintippen</label><input type="text" id="del-confirm" name="confirm" autocomplete="off"></div>
            <button class="btn btn-danger"><?= icon('trash') ?> Notenbuch löschen</button></form>
    </div>
<?php
/* ----- teacher: overview ----- */
else: ?>

    <?php if ($items && $students): ?>
    <div class="table-wrap"><table class="grade-table">
        <thead><tr><th>Schüler:in</th>
            <?php foreach ($items as $it): ?><th><a href="<?= e(url('/home/app/bewertung/', ['gb' => $gbId, 'item' => $it['id']])) ?>"><?= $itemHead($it) ?></a></th><?php endforeach; ?>
            <th>Stand</th><th>Note</th></tr></thead>
        <tbody>
        <?php foreach ($students as $s): $mine = $entries[(int) $s['id']] ?? []; $st = gb_standing($gb, $items, $mine); ?>
            <tr><td><a href="<?= e(url('/home/app/bewertung/', ['gb' => $gbId, 'student' => $s['id']])) ?>"><?= e($s['display_name']) ?></a></td>
                <?php foreach ($items as $it): ?><td><?= $badge($mine[(int) $it['id']] ?? null, $gb, $it) ?></td><?php endforeach; ?>
                <td class="small"><?= $st['pct'] !== null ? number_format($st['pct'], 1, ',', '') . ' %' : ($st['avg'] !== null ? number_format($st['avg'], 2, ',', '') : '–') ?></td>
                <td><span class="grade-big grade-sm grade-<?= $st['grade'] ?? 0 ?>"><?= $st['grade'] ?? '–' ?></span></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="muted small">Tippe auf eine Leistung, um sie für die ganze Klasse einzutragen (Listenbewertung), oder auf einen Namen für alle Leistungen dieser Person (Einzelbewertung).</p>
    <?php elseif (!$students): ?>
        <?= empty_state('users', 'Noch niemand in Klasse ' . $gb['class_name'], 'Sobald sich Schüler:innen mit dieser Klasse registrieren, erscheinen sie hier.') ?>
    <?php else: ?>
        <?= empty_state('grade', 'Noch keine Leistungen', 'Leg unten die erste an – z. B. einen Test oder „Mitarbeit“.') ?>
    <?php endif; ?>
    <details class="panel" id="neue-leistung"<?= $items ? '' : ' open' ?>>
    <summary><strong><?= icon('plus') ?> Neue Leistung</strong></summary>
    <form method="post" class="form" style="margin-top:12px">
        <?= csrf_field() ?><input type="hidden" name="do" value="add_item">
        <div class="form-row">
            <div class="field"><label>Kategorie</label><?= $catSelect((string) ($cats[0]['k'] ?? '')) ?></div>
            <div class="field"><label for="ni-title">Bezeichnung</label><input type="text" id="ni-title" name="title" maxlength="120" required placeholder="z. B. Test Kapitel 3, Mitarbeit KW 48"></div>
        </div>
        <div class="form-row">
            <div class="field"><label for="ni-day">Datum</label><input type="date" id="ni-day" name="day" value="<?= e(date('Y-m-d')) ?>"></div>
            <?php if ($gb['mode'] === 'points'): ?><div class="field"><label for="ni-max">Max. Punkte</label><input type="number" id="ni-max" name="max_points" min="1" max="1000" required></div><?php endif; ?>
            <div class="field"><label for="ni-f">Gewichtung <span class="muted">(1 = normal)</span></label><input type="text" id="ni-f" name="factor" value="1" inputmode="decimal"></div>
        </div>
        <button class="btn"><?= icon('plus') ?> Anlegen und bewerten</button>
    </form>
    </details>
<?php endif;
layout_end();
