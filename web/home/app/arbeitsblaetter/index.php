<?php
/**
 * Arbeitsblätter — teachers upload a worksheet (photos or PDF) and place answer fields on it;
 * students fill it in in the browser and hand it in.
 *   ?id=ID&edit=1     editor (owner)          ?id=ID           fill in / preview
 *   ?id=ID&results=1  hand-ins (owner)        ?id=ID&view=UID  one student's answers (owner)
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$teacher = is_teacher($me);
$myClass = (string) $me['class_name'];
$base = url('/home/app/arbeitsblaetter/');
$id = input_int('id');
$ws = $id ? ws_find($id) : null;
if ($id && !$ws) {
    flash('error', 'Dieses Arbeitsblatt gibt es nicht mehr.');
    redirect($base);
}
$own = $ws && ((int) $ws['owner_id'] === $meId || is_admin($me));
$forMe = $ws && (int) $ws['published'] && $ws['class_name'] !== '' && strcasecmp($ws['class_name'], $myClass) === 0;
if ($ws && !$own && !$forMe) {
    flash('error', 'Dieses Arbeitsblatt ist nicht für deine Klasse.');
    redirect($base);
}
$wsUrl = fn(array $q = []) => url('/home/app/arbeitsblaetter/', ['id' => $id] + $q);

/** Stores uploaded pages (images and/or one PDF). Returns error message or null. */
function ws_add_uploads(int $wsId): ?string
{
    $files = uploaded_files('pages');
    if (!$files) {
        return 'Bitte wähle Fotos oder ein PDF des Arbeitsblatts.';
    }
    $sort = (int) q_val('SELECT COALESCE(MAX(sort), -1) FROM worksheet_pages WHERE worksheet_id = ?', [$wsId]) + 1;
    $count = (int) q_val('SELECT COUNT(*) FROM worksheet_pages WHERE worksheet_id = ?', [$wsId]);
    foreach ($files as $f) {
        if (($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
            return 'Der Upload ist fehlgeschlagen.';
        }
        if ((int) $f['size'] > 25 * 1024 * 1024) {
            return 'Eine Datei ist zu groß (max. 25 MB).';
        }
        $isPdf = str_starts_with((string) file_get_contents($f['tmp_name'], false, null, 0, 5), '%PDF');
        $paths = $isPdf ? ws_pdf_pages($f['tmp_name']) : [$f['tmp_name']];
        if (is_string($paths)) {
            return $paths;
        }
        foreach ($paths as $path) {
            if ($count >= WS_MAX_PAGES) {
                break 2;
            }
            $page = ws_store_page_file($path);
            if ($isPdf) {
                @unlink($path);
            }
            if (is_string($page)) {
                return $page;
            }
            q_exec('INSERT INTO worksheet_pages (worksheet_id, stored_name, width, height, sort) VALUES (?, ?, ?, ?, ?)', [$wsId, $page[0], $page[1], $page[2], $sort++]);
            $count++;
        }
        if ($isPdf && $paths) {
            @rmdir(dirname($paths[0]));
        }
    }
    return null;
}

/* ================= POST ================= */
if (is_post()) {
    live_topic('worksheets');
    $do = input('do');

    if ($do === 'create' && $teacher) {
        $title = input('title');
        $class = input('class');
        if (str_len($title) < 2 || str_len($title) > 120) {
            flash('error', 'Der Titel muss 2–120 Zeichen haben.');
            redirect($base . '#new');
        }
        q_exec('INSERT INTO worksheets (owner_id, title, subject, class_name, fields, created_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$meId, $title, str_cut(input('subject'), 60), in_array($class, known_classes(), true) ? $class : '', '[]', time()]);
        $newId = db_last_id();
        if ($err = ws_add_uploads($newId)) {
            ws_delete_files($newId);
            q_exec('DELETE FROM worksheets WHERE id = ?', [$newId]);
            flash('error', $err);
            redirect($base . '#new');
        }
        flash('success', 'Hochgeladen – jetzt ziehst du die Antwortfelder auf das Blatt.');
        redirect(url('/home/app/arbeitsblaetter/', ['id' => $newId, 'edit' => 1]));
    }

    if ($ws && $own) {
        if ($do === 'save_fields') {
            $fields = ws_clean_fields(json_decode(input('fields'), true), max(1, count(ws_pages($ws['id']))));
            q_exec('UPDATE worksheets SET fields = ? WHERE id = ?', [json_encode($fields, JSON_UNESCAPED_UNICODE), $ws['id']]);
            json_out(['ok' => true, 'count' => count($fields)]);
        }
        if ($do === 'settings') {
            $title = input('title');
            $class = input('class');
            $due = input('due') !== '' ? strtotime(input('due')) : null;
            if (str_len($title) >= 2 && str_len($title) <= 120) {
                q_exec('UPDATE worksheets SET title = ?, subject = ?, class_name = ?, instructions = ?, due_at = ?, show_solutions = ? WHERE id = ?', [
                    $title, str_cut(input('subject'), 60), in_array($class, known_classes(), true) ? $class : '',
                    str_cut(input('instructions'), 2000) ?: null, $due ?: null, input('show_solutions') === '1' ? 1 : 0, $ws['id'],
                ]);
                ws_sync_event(ws_find($ws['id']));
                flash('success', 'Gespeichert.');
            }
            redirect($wsUrl(['edit' => 1]));
        }
        if ($do === 'publish') {
            $on = input('on') === '1';
            if ($on && $ws['class_name'] === '') {
                flash('error', 'Wähle zuerst eine Klasse (Einstellungen).');
                redirect($wsUrl(['edit' => 1]));
            }
            if ($on && !ws_fields($ws)) {
                flash('error', 'Zieh zuerst mindestens ein Antwortfeld auf das Blatt.');
                redirect($wsUrl(['edit' => 1]));
            }
            q_exec('UPDATE worksheets SET published = ? WHERE id = ?', [$on ? 1 : 0, $ws['id']]);
            $fresh = ws_find($ws['id']);
            ws_sync_event($fresh);
            if ($on && !(int) $ws['published']) {
                $class = array_map(fn($r) => (int) $r['id'], q_all('SELECT id FROM users WHERE banned = 0 AND class_name = ? AND id != ?', [$ws['class_name'], $meId]));
                push_queue($class, 'termine', [
                    'title' => '📄 Neues Arbeitsblatt: ' . $ws['title'],
                    'body' => $me['display_name'] . ($ws['due_at'] ? ' · Abgabe ' . event_when(['starts_at' => $ws['due_at'], 'all_day' => 0]) : ''),
                    'url' => url('/home/app/arbeitsblaetter/', ['id' => $ws['id']]),
                    'tag' => 'ws-' . $ws['id'],
                ]);
                live_scope(array_merge($class, [$meId]));
                flash('success', 'Veröffentlicht – die Klasse ' . $ws['class_name'] . ' wurde benachrichtigt.');
            }
            redirect($wsUrl(['edit' => 1]));
        }
        if ($do === 'replace_page') {
            // A photo straightened in the browser (automatic detection) replaces the tilted page.
            $old = q_one('SELECT * FROM worksheet_pages WHERE id = ? AND worksheet_id = ?', [input_int('page'), $ws['id']]);
            $f = $_FILES['file'] ?? null;
            if (!$old || !$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name']) || (int) $f['size'] > 25 * 1024 * 1024) {
                json_out(['ok' => false, 'error' => 'Die Seite konnte nicht ersetzt werden.'], 422);
            }
            $page = ws_store_page_file($f['tmp_name']);
            if (is_string($page)) {
                json_out(['ok' => false, 'error' => $page], 422);
            }
            // new row = new address, so no browser shows the old (cached) picture
            q_exec('INSERT INTO worksheet_pages (worksheet_id, stored_name, width, height, sort) VALUES (?, ?, ?, ?, ?)', [$ws['id'], $page[0], $page[1], $page[2], (int) $old['sort']]);
            $newId = db_last_id();
            q_exec('DELETE FROM worksheet_pages WHERE id = ?', [$old['id']]);
            delete_image_file(IMAGE_DIR, $old['stored_name']);
            json_out(['ok' => true, 'id' => $newId, 'url' => ws_page_url($newId), 'w' => $page[1], 'h' => $page[2]]);
        }
        if ($do === 'add_pages') {
            if ($err = ws_add_uploads($ws['id'])) {
                flash('error', $err);
            }
            redirect($wsUrl(['edit' => 1]));
        }
        if ($do === 'delete_page') {
            $pages = ws_pages($ws['id']);
            $idx = array_search(input_int('page'), array_map(fn($p) => (int) $p['id'], $pages), true);
            if ($idx !== false && count($pages) > 1) {
                delete_image_file(IMAGE_DIR, $pages[$idx]['stored_name']);
                q_exec('DELETE FROM worksheet_pages WHERE id = ?', [$pages[$idx]['id']]);
                // Fields on later pages move up one page; fields on the deleted page go.
                $fields = array_values(array_filter(array_map(function ($f) use ($idx) {
                    if ($f['p'] === $idx) {
                        return null;
                    }
                    $f['p'] -= $f['p'] > $idx ? 1 : 0;
                    return $f;
                }, ws_fields($ws))));
                q_exec('UPDATE worksheets SET fields = ? WHERE id = ?', [json_encode($fields, JSON_UNESCAPED_UNICODE), $ws['id']]);
            }
            redirect($wsUrl(['edit' => 1]));
        }
        if ($do === 'grade') {
            $uid = input_int('user');
            $row = ws_answer($ws['id'], $uid);
            $returned = input('return') === '1';
            q_exec('DELETE FROM worksheet_answers WHERE worksheet_id = ? AND user_id = ?', [$ws['id'], $uid]);
            q_exec('INSERT INTO worksheet_answers (worksheet_id, user_id, answers, submitted_at, updated_at, score, feedback, returned) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
                $ws['id'], $uid, json_encode($row['data'], JSON_UNESCAPED_UNICODE), $returned ? null : ($row['submitted_at'] ?: time()), time(),
                str_cut(input('score'), 18) ?: null, str_cut(input('feedback'), 2000) ?: null, $returned ? 1 : 0,
            ]);
            push_queue([$uid], 'termine', [
                'title' => $returned ? '📄 Arbeitsblatt zurückgegeben' : '📄 Arbeitsblatt korrigiert',
                'body' => $ws['title'] . ($returned ? ' – bitte überarbeiten und nochmal abgeben.' : (input('score') !== '' ? ' · ' . input('score') : '')),
                'url' => url('/home/app/arbeitsblaetter/', ['id' => $ws['id']]),
                'tag' => 'ws-' . $ws['id'],
            ]);
            live_scope([$uid, $meId]);
            flash('success', $returned ? 'Zum Überarbeiten zurückgegeben.' : 'Bewertung gespeichert.');
            redirect($wsUrl(['results' => 1]));
        }
        if ($do === 'delete') {
            ws_delete_files($ws['id']);
            if ($ws['event_id']) {
                q_exec('DELETE FROM events WHERE id = ?', [$ws['event_id']]);
            }
            q_exec('DELETE FROM worksheets WHERE id = ?', [$ws['id']]);
            flash('success', 'Arbeitsblatt gelöscht.');
            redirect($base);
        }
    }

    // Students: save a draft (also automatically while typing) or hand in.
    if ($ws && $forMe && in_array($do, ['save', 'submit'], true)) {
        $row = ws_answer($ws['id'], $meId);
        if ($row['submitted_at'] && !(int) $row['returned']) {
            if (wants_json()) {
                json_out(['ok' => false, 'error' => 'Schon abgegeben.'], 409);
            }
            redirect($wsUrl());
        }
        $raw = json_decode(input('answers'), true);
        $answers = ws_clean_answers(is_array($raw) ? $raw : ($_POST['a'] ?? []), ws_fields($ws));
        $submit = $do === 'submit';
        q_exec('DELETE FROM worksheet_answers WHERE worksheet_id = ? AND user_id = ?', [$ws['id'], $meId]);
        q_exec('INSERT INTO worksheet_answers (worksheet_id, user_id, answers, submitted_at, updated_at, score, feedback, returned) VALUES (?, ?, ?, ?, ?, ?, ?, ?)', [
            $ws['id'], $meId, json_encode($answers, JSON_UNESCAPED_UNICODE), $submit ? time() : null, time(), $row['score'], $row['feedback'], $submit ? 0 : (int) $row['returned'],
        ]);
        if ($submit) {
            live_scope([$meId, (int) $ws['owner_id']]);
        } else {
            live_scope([$meId]);
        }
        if (wants_json()) {
            json_out(['ok' => true, 'saved' => date('H:i:s')]);
        }
        flash('success', $submit ? 'Abgegeben! ✅' : 'Zwischengespeichert.');
        redirect($wsUrl());
    }
    redirect($ws ? $wsUrl() : $base);
}

/* ================= rendering helpers ================= */

/**
 * Pages with fields. $mode: 'fill' (inputs), 'readonly' (answers shown), 'review' (answers + right/wrong).
 */
function ws_render(array $pages, array $fields, array $answers, string $mode, bool $solutions): string
{
    $h = '';
    foreach ($pages as $i => $p) {
        $h .= '<div class="ws-page" data-page="' . $i . '" style="aspect-ratio:' . max(1, (int) $p['width']) . '/' . max(1, (int) $p['height']) . '">'
            . '<img src="' . e(ws_page_url((int) $p['id'])) . '" alt="Seite ' . ($i + 1) . '" draggable="false" loading="' . ($i ? 'lazy' : 'eager') . '">';
        $aspect = max(1, (int) $p['height']) / max(1, (int) $p['width']);
        // text size follows the height of the field, so the answer fits even on a phone
        $fs = fn(float $hPct, float $k, float $min, float $max) => round(max($min, min($max, $hPct * $aspect * $k)), 2);
        foreach ($fields as $f) {
            if ($f['p'] !== $i) {
                continue;
            }
            $style = sprintf('left:%s%%;top:%s%%;width:%s%%;height:%s%%', $f['x'], $f['y'], $f['w'], $f['h'])
                . ';--fs:' . match ($f['k']) {
                    'area' => min(2.0, $fs($f['h'], 0.6, 1.2, 2.0)),
                    'check' => $fs($f['h'], 0.8, 1.2, 3.2),
                    'table' => $fs($f['h'] / max(1, $f['r'] ?? 1), 0.55, 1.0, 2.2),
                    default => $fs($f['h'], 0.58, 1.0, 2.4),
                } . 'cqw';
            if ($f['k'] === 'table') {
                $h .= '<div class="ws-table" style="' . $style . ';grid-template-columns:' . ws_tracks($f['cw'] ?? ws_shares(null, $f['c'])) . ';grid-template-rows:' . ws_tracks($f['rh'] ?? ws_shares(null, $f['r'])) . '">';
                for ($r = 0; $r < $f['r']; $r++) {
                    for ($c = 0; $c < $f['c']; $c++) {
                        if (!ws_cell_open($f, $r, $c)) {
                            $h .= '<div class="ws-cell head"></div>';
                            continue;
                        }
                        $cv = (string) ($answers[$f['id']][$r][$c] ?? '');
                        $ok = $mode === 'review' ? ws_check_cell($f, $r, $c, $cv) : null;
                        $h .= '<div class="ws-cell"><input type="text" class="ws-field' . ($ok === true ? ' ok' : ($ok === false ? ' bad' : '')) . '" name="a[' . e($f['id']) . '][' . $r . '][' . $c . ']" data-fid="' . e($f['id']) . '" data-r="' . $r . '" data-c="' . $c . '" maxlength="500" autocomplete="off" value="' . e($cv) . '"' . ($mode !== 'fill' ? ' readonly disabled' : '') . ' aria-label="Zeile ' . ($r + 1) . ', Spalte ' . ($c + 1) . '">';
                        if ($ok === false && $solutions) {
                            $h .= '<span class="ws-cell-sol">' . e(explode('|', (string) $f['s'][$r][$c])[0]) . '</span>';
                        }
                        $h .= '</div>';
                    }
                }
                $h .= '</div>';
                continue;
            }
            $val = $answers[$f['id']] ?? ($f['k'] === 'check' ? false : '');
            $ok = $mode === 'review' ? ws_check($f, $val) : null;
            $cls = 'ws-field k-' . $f['k'] . ($ok === true ? ' ok' : ($ok === false ? ' bad' : ''));
            $ro = $mode !== 'fill' ? ' readonly disabled' : '';
            $name = 'a[' . e($f['id']) . ']';
            if ($f['k'] === 'check') {
                $h .= '<label class="' . $cls . '" style="' . $style . '"><input type="checkbox" name="' . $name . '" value="1" data-fid="' . e($f['id']) . '"' . ($val ? ' checked' : '') . $ro . '><span></span></label>';
            } elseif ($f['k'] === 'area') {
                $h .= '<textarea class="' . $cls . '" style="' . $style . '" name="' . $name . '" data-fid="' . e($f['id']) . '" maxlength="2000"' . $ro . '>' . e((string) $val) . '</textarea>';
            } else {
                $h .= '<input type="text" class="' . $cls . '" style="' . $style . '" name="' . $name . '" data-fid="' . e($f['id']) . '" maxlength="2000" autocomplete="off" value="' . e((string) $val) . '"' . $ro . '>';
            }
            if ($ok === false && $solutions && $f['k'] !== 'check') {
                $h .= '<span class="ws-sol" style="left:' . $f['x'] . '%;top:' . min(97, $f['y'] + $f['h']) . '%">' . e(explode('|', $f['s'])[0]) . '</span>';
            }
        }
        $h .= '</div>';
    }
    return $h;
}

/* ================= editor ================= */
if ($ws && $own && input('edit') === '1') {
    $pages = ws_pages($ws['id']);
    $fields = ws_fields($ws);
    $classes = known_classes();
    $handedIn = (int) q_val('SELECT COUNT(*) FROM worksheet_answers WHERE worksheet_id = ? AND submitted_at IS NOT NULL', [$ws['id']]);
    layout_start('Bearbeiten: ' . $ws['title'], ['active' => 'apps', 'back' => $base, 'live' => false, 'body_class' => 'ws-edit-page']);
    ?>
    <div class="page-head"><div><h1><?= e($ws['title']) ?></h1>
        <p><?= (int) $ws['published'] ? '✅ Veröffentlicht für ' . e($ws['class_name']) : '📝 Entwurf – nur du siehst es' ?><?= $handedIn ? ' · ' . $handedIn . ' abgegeben' : '' ?></p></div>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
            <a class="btn btn-sm btn-secondary" href="<?= e($wsUrl()) ?>">Vorschau</a>
            <?php if ((int) $ws['published']): ?><a class="btn btn-sm btn-secondary" href="<?= e($wsUrl(['results' => 1])) ?>">Abgaben</a><?php endif; ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="publish"><input type="hidden" name="on" value="<?= (int) $ws['published'] ? '0' : '1' ?>">
                <button class="btn btn-sm<?= (int) $ws['published'] ? ' btn-ghost' : '' ?>"><?= (int) $ws['published'] ? 'Zurückziehen' : 'Veröffentlichen' ?></button></form>
        </div>
    </div>

    <div class="alert ws-help">
        <div class="ws-detect"><button type="button" class="btn btn-sm" data-ws-detect>✨ Automatisch erkennen</button><span class="small" data-ws-detect-msg aria-live="polite">Erkennt Tabellen, Kästen mit Fragen, Antwortlinien (auch gepunktet), Antwortkreise „o“ und Kästchen.</span></div>
        <strong>So geht's:</strong> Zieh mit dem Finger oder der Maus ein Rechteck dort auf, wo die Antwort hinkommt. Tippe ein Feld an, um Art, Lösung und Punkte festzulegen; ziehen verschiebt es, die Ecke ändert die Größe. Für eine Tabelle: Rechteck über die ganze Tabelle ziehen, „Tabelle“ wählen und die Trennlinien an die gedruckten Linien schieben. Alles wird automatisch gespeichert.
    </div>

    <div class="ws-editor" id="ws-editor" data-fields="<?= e((string) json_encode($fields, JSON_UNESCAPED_UNICODE)) ?>" data-url="<?= e($wsUrl()) ?>">
        <?php foreach ($pages as $i => $p): ?>
            <div class="ws-page-wrap">
                <div class="ws-page-bar"><span class="muted small">Seite <?= $i + 1 ?> von <?= count($pages) ?></span>
                    <?php if (count($pages) > 1): ?><form method="post" data-confirm="Seite <?= $i + 1 ?> mit ihren Feldern löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete_page"><input type="hidden" name="page" value="<?= (int) $p['id'] ?>"><button class="icon-btn" aria-label="Seite löschen"><?= icon('trash') ?></button></form><?php endif; ?></div>
                <div class="ws-page" data-page="<?= $i ?>" data-page-id="<?= (int) $p['id'] ?>" style="aspect-ratio:<?= max(1, (int) $p['width']) ?>/<?= max(1, (int) $p['height']) ?>"><img src="<?= e(ws_page_url((int) $p['id'])) ?>" alt="Seite <?= $i + 1 ?>" draggable="false"></div>
            </div>
        <?php endforeach; ?>
        <div class="ws-panel" data-ws-panel hidden>
            <div class="segmented" data-kind>
                <label><input type="radio" name="ws-kind" value="text"><span>Textfeld</span></label>
                <label><input type="radio" name="ws-kind" value="area"><span>Mehrzeilig</span></label>
                <label><input type="radio" name="ws-kind" value="check"><span>Ankreuzen</span></label>
                <label><input type="radio" name="ws-kind" value="table"><span>Tabelle</span></label>
            </div>
            <div class="ws-table-opts" data-table-opts hidden>
                <div class="ws-panel-row">
                    <label style="width:84px"><span class="muted small">Zeilen</span><input type="number" data-rows min="1" max="<?= WS_TABLE_MAX_ROWS ?>"></label>
                    <label style="width:84px"><span class="muted small">Spalten</span><input type="number" data-cols min="1" max="<?= WS_TABLE_MAX_COLS ?>"></label>
                    <label style="width:76px"><span class="muted small">Punkte/Zelle</span><input type="number" data-tpt min="0" max="100"></label>
                </div>
                <div class="ws-panel-row" style="flex-wrap:wrap;gap:4px 14px">
                    <label class="poll-multi"><input type="checkbox" data-hr> 1. Zeile ist Überschrift</label>
                    <label class="poll-multi"><input type="checkbox" data-hc> 1. Spalte ist Beschriftung</label>
                </div>
                <details class="ws-table-sol-box"><summary class="small text-link">Lösungen pro Zelle eintragen (optional)</summary>
                    <span class="muted small">Alternativen mit | trennen, z. B. „Volt|V“.</span>
                    <div class="ws-table-sol" data-table-sol></div>
                </details>
            </div>
            <div class="ws-panel-row" data-sol-row>
                <label class="grow"><span class="muted small" data-sol-label>Lösung (optional, Alternativen mit | trennen)</span><input type="text" data-sol maxlength="300" placeholder="z. B. Volt|V"></label>
                <label style="width:76px"><span class="muted small">Punkte</span><input type="number" data-pt min="0" max="100"></label>
            </div>
            <div class="ws-panel-row">
                <button type="button" class="btn btn-sm btn-secondary" data-dup>Duplizieren</button>
                <button type="button" class="btn btn-sm btn-danger" data-del><?= icon('trash') ?> Löschen</button>
                <span class="grow"></span>
                <button type="button" class="btn btn-sm" data-done>Fertig</button>
            </div>
        </div>
        <div class="ws-status" data-ws-status><?= count($fields) ?> Felder · gespeichert</div>
    </div>

    <div class="panel" style="margin-top:16px">
        <h2>Seiten hinzufügen</h2>
        <form method="post" enctype="multipart/form-data" class="form" style="grid-template-columns:1fr auto;align-items:end">
            <?= csrf_field() ?><input type="hidden" name="do" value="add_pages">
            <input type="file" name="pages[]" accept="image/*,application/pdf" multiple required>
            <button class="btn btn-secondary"><?= icon('upload') ?> Hochladen</button>
        </form>
    </div>

    <div class="panel">
        <h2>Einstellungen</h2>
        <form method="post" class="form">
            <?= csrf_field() ?><input type="hidden" name="do" value="settings">
            <div class="form-row">
                <div class="field"><label>Titel</label><input type="text" name="title" maxlength="120" required value="<?= e($ws['title']) ?>"></div>
                <div class="field"><label>Fach</label><input type="text" name="subject" maxlength="60" list="subjects" value="<?= e($ws['subject']) ?>"></div>
            </div>
            <div class="form-row">
                <div class="field"><label>Klasse</label><select name="class"><option value="">– wählen –</option><?php foreach ($classes as $c): ?><option value="<?= e($c) ?>" <?= $c === $ws['class_name'] ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?></select></div>
                <div class="field"><label>Abgabe bis <span class="muted">(optional, erscheint in Termine)</span></label><input type="datetime-local" name="due" value="<?= $ws['due_at'] ? e(date('Y-m-d\TH:i', (int) $ws['due_at'])) : '' ?>"></div>
            </div>
            <div class="field"><label>Arbeitsauftrag <span class="muted">(optional)</span></label><textarea name="instructions" rows="2" maxlength="2000"><?= e((string) $ws['instructions']) ?></textarea></div>
            <label class="poll-multi"><input type="checkbox" name="show_solutions" value="1" <?= (int) $ws['show_solutions'] ? 'checked' : '' ?>> Nach der Abgabe richtig/falsch und die Lösungen zeigen</label>
            <div style="display:flex;gap:8px"><button class="btn btn-secondary">Speichern</button>
                <button class="btn btn-danger" name="do" value="delete" formnovalidate data-confirm="Arbeitsblatt mit allen Abgaben löschen?"><?= icon('trash') ?> Löschen</button></div>
        </form>
        <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
    </div>
    <script src="<?= e(url('/assets/js/worksheet.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
    <?php
    layout_end();
    exit;
}

/* ================= hand-ins (teacher) ================= */
if ($ws && $own && (input('results') === '1' || input_int('view'))) {
    $fields = ws_fields($ws);
    $viewId = input_int('view');
    if ($viewId) {
        $student = q_one('SELECT * FROM users WHERE id = ?', [$viewId]);
        $row = ws_answer($ws['id'], $viewId);
        [$got, $max] = ws_score($fields, $row['data']);
        layout_start(($student['display_name'] ?? 'Abgabe') . ' · ' . $ws['title'], ['active' => 'apps', 'back' => $wsUrl(['results' => 1]), 'live' => false]);
        ?>
        <div class="page-head"><div><h1><?= e($student['display_name'] ?? '?') ?></h1>
            <p><?= e($ws['title']) ?> · <?= $row['submitted_at'] ? 'abgegeben ' . e(time_ago((int) $row['submitted_at'])) : ((int) $row['returned'] ? 'zum Überarbeiten zurückgegeben' : 'noch nicht abgegeben') ?><?= $max ? " · automatisch: $got / $max Punkte" : '' ?></p></div></div>
        <div class="ws-sheet"><?= ws_render(ws_pages($ws['id']), $fields, $row['data'], 'review', true) ?></div>
        <div class="panel" style="margin-top:16px">
            <h2>Bewertung</h2>
            <form method="post" class="form">
                <?= csrf_field() ?><input type="hidden" name="do" value="grade"><input type="hidden" name="user" value="<?= (int) $viewId ?>">
                <div class="form-row" style="grid-template-columns:160px 1fr">
                    <div class="field"><label>Note / Punkte</label><input type="text" name="score" maxlength="18" value="<?= e((string) ($row['score'] ?? ($max ? "$got/$max" : ''))) ?>" placeholder="z. B. 2 oder 14/16"></div>
                    <div class="field"><label>Rückmeldung <span class="muted">(optional)</span></label><textarea name="feedback" rows="2" maxlength="2000"><?= e((string) $row['feedback']) ?></textarea></div>
                </div>
                <div style="display:flex;gap:8px;flex-wrap:wrap"><button class="btn"><?= icon('check') ?> Bewertung speichern</button>
                    <button class="btn btn-secondary" name="return" value="1">Zum Überarbeiten zurückgeben</button></div>
            </form>
        </div>
        <?php
        layout_end();
        exit;
    }
    $students = q_all('SELECT u.*, a.submitted_at, a.updated_at, a.score, a.answers, a.returned FROM users u LEFT JOIN worksheet_answers a ON a.user_id = u.id AND a.worksheet_id = ? WHERE u.banned = 0 AND u.class_name = ? AND u.id != ? ORDER BY u.display_name', [$ws['id'], $ws['class_name'], (int) $ws['owner_id']]);
    $done = count(array_filter($students, fn($s) => $s['submitted_at']));
    layout_start('Abgaben · ' . $ws['title'], ['active' => 'apps', 'narrow' => true, 'back' => $wsUrl(['edit' => 1]), 'topics' => ['worksheets']]);
    ?>
    <div class="page-head"><div><h1>Abgaben</h1><p><?= e($ws['title']) ?> · Klasse <?= e($ws['class_name']) ?> · <?= $done ?> von <?= count($students) ?> abgegeben</p></div></div>
    <div class="list">
        <?php foreach ($students as $s):
            [$got, $max] = $s['answers'] ? ws_score($fields, json_decode((string) $s['answers'], true) ?: []) : [0, 0]; ?>
            <a class="list-item" href="<?= e($wsUrl(['view' => $s['id']])) ?>">
                <?= avatar($s, 'sm') ?>
                <div class="grow"><div class="title"><?= e($s['display_name']) ?></div>
                    <div class="sub"><?= $s['submitted_at'] ? '✅ abgegeben ' . e(time_ago((int) $s['submitted_at'])) : ((int) $s['returned'] ? '↩️ zurückgegeben' : ($s['updated_at'] ? '✏️ angefangen' : '– noch nichts')) ?><?= $s['score'] !== null ? ' · Bewertung: ' . e($s['score']) : ($max && $s['submitted_at'] ? " · automatisch $got/$max" : '') ?></div></div>
                <?= icon('chevron', 'chev') ?>
            </a>
        <?php endforeach; ?>
    </div>
    <?php
    layout_end();
    exit;
}

/* ================= fill in (students) / preview ================= */
if ($ws) {
    $fields = ws_fields($ws);
    $row = ws_answer($ws['id'], $meId);
    $locked = $own || ($row['submitted_at'] && !(int) $row['returned']);
    $graded = $row['submitted_at'] && $row['score'] !== null;
    $review = !$own && $row['submitted_at'] && (int) $ws['show_solutions'];
    [$got, $max] = ws_score($fields, $row['data']);
    layout_start($ws['title'], ['active' => 'apps', 'back' => $base, 'live' => false, 'body_class' => 'ws-fill-page']);
    ?>
    <div class="page-head"><div><h1><?= e($ws['title']) ?></h1>
        <p><?= $ws['subject'] !== '' ? e($ws['subject']) . ' · ' : '' ?>von <?= e($ws['owner_name']) ?><?= $ws['due_at'] ? ' · Abgabe ' . e(event_when(['starts_at' => $ws['due_at'], 'all_day' => 0])) : '' ?></p></div>
        <?php if ($own): ?><a class="btn btn-sm btn-secondary" href="<?= e($wsUrl(['edit' => 1])) ?>"><?= icon('edit') ?> Bearbeiten</a><?php endif; ?>
    </div>
    <?php if ($own): ?><div class="alert">Vorschau – so sieht die Klasse das Blatt. Du kannst hier nichts eintragen.</div><?php endif; ?>
    <?php if (!empty($ws['instructions'])): ?><div class="panel"><?= rich_text($ws['instructions']) ?></div><?php endif; ?>
    <?php if ($row['submitted_at'] && !$own): ?>
        <div class="alert alert-success">✅ Abgegeben <?= e(time_ago((int) $row['submitted_at'])) ?><?= $review && $max ? " · $got von $max Punkten richtig" : '' ?><?= $graded ? ' · Bewertung: <strong>' . e($row['score']) . '</strong>' : '' ?></div>
    <?php elseif ((int) $row['returned'] && !$own): ?>
        <div class="alert">↩️ Deine Lehrkraft hat das Blatt zum Überarbeiten zurückgegeben.</div>
    <?php endif; ?>
    <?php if (!empty($row['feedback']) && !$own): ?><div class="panel"><strong>Rückmeldung:</strong><br><?= rich_text($row['feedback']) ?></div><?php endif; ?>

    <div class="ws-zoom" data-ws-zoom><span class="muted small">Blatt</span>
        <button type="button" class="chip active" data-zoom="1">100 %</button><button type="button" class="chip" data-zoom="1.6">160 %</button><button type="button" class="chip" data-zoom="2.2">220 %</button></div>
    <form method="post" class="ws-sheet ws-fill" id="ws-fill" data-url="<?= e($wsUrl()) ?>"<?= $locked ? ' data-locked' : '' ?>>
        <?= csrf_field() ?>
        <div class="ws-scroll" data-ws-scroll><?= ws_render(ws_pages($ws['id']), $fields, $row['data'], $review ? 'review' : ($locked ? 'readonly' : 'fill'), $review) ?></div>
        <?php if (!$locked): ?>
            <div class="ws-actions">
                <span class="muted small grow" data-ws-saved><?= $row['updated_at'] ? 'Zwischengespeichert ' . e(date('H:i', (int) $row['updated_at'])) : 'Wird beim Tippen automatisch gespeichert' ?></span>
                <button class="btn btn-secondary" name="do" value="save">Speichern</button>
                <button class="btn" name="do" value="submit" data-confirm="Jetzt abgeben? Danach kannst du nichts mehr ändern."><?= icon('send') ?> Abgeben</button>
            </div>
        <?php endif; ?>
    </form>
    <script src="<?= e(url('/assets/js/worksheet.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
    <?php
    layout_end();
    exit;
}

/* ================= list ================= */
if ($teacher) {
    $mine = q_all('SELECT w.*, (SELECT COUNT(*) FROM worksheet_answers a WHERE a.worksheet_id = w.id AND a.submitted_at IS NOT NULL) AS handed, (SELECT COUNT(*) FROM worksheet_pages p WHERE p.worksheet_id = w.id) AS pages FROM worksheets w WHERE w.owner_id = ? ORDER BY w.id DESC', [$meId]);
}
$forClass = $myClass !== '' ? q_all(
    'SELECT w.*, u.display_name AS owner_name, a.submitted_at, a.updated_at, a.score, a.returned FROM worksheets w JOIN users u ON u.id = w.owner_id
     LEFT JOIN worksheet_answers a ON a.worksheet_id = w.id AND a.user_id = ?
     WHERE w.published = 1 AND w.class_name = ? AND w.owner_id != ? ORDER BY CASE WHEN a.submitted_at IS NULL THEN 0 ELSE 1 END, COALESCE(w.due_at, 9999999999), w.id DESC',
    [$meId, $myClass, $meId]
) : [];
layout_start('Arbeitsblätter', ['active' => 'apps', 'narrow' => true, 'back' => url('/home/app/'), 'topics' => ['worksheets'],
    'action' => $teacher ? '<a class="appbar-btn" href="#new" data-focus="#ws-title" aria-label="Neues Arbeitsblatt">' . icon('plus') . '</a>' : '']);
?>
<div class="page-head"><div><h1>Arbeitsblätter</h1><p><?= $teacher ? 'Blätter hochladen, Antwortfelder setzen, Abgaben ansehen.' : 'Arbeitsblätter deiner Lehrkräfte – direkt im Browser ausfüllen und abgeben.' ?></p></div></div>

<?php if ($forClass || !$teacher): ?>
    <?php if ($teacher): ?><h2 class="section-title">Für meine Klasse</h2><?php endif; ?>
    <?php if (!$forClass): ?>
        <?= empty_state('sheet', 'Keine Arbeitsblätter', $myClass === '' ? 'Trag deine Klasse in den Einstellungen ein, dann siehst du die Blätter deiner Lehrkräfte.' : 'Sobald eine Lehrkraft ein Blatt für ' . $myClass . ' veröffentlicht, erscheint es hier.') ?>
    <?php else: ?>
        <div class="list">
            <?php foreach ($forClass as $w): ?>
                <a class="list-item" href="<?= e(url('/home/app/arbeitsblaetter/', ['id' => $w['id']])) ?>">
                    <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('sheet') ?></span>
                    <div class="grow"><div class="title"><?= e($w['title']) ?></div>
                        <div class="sub"><?= $w['submitted_at'] ? ($w['score'] !== null ? '✅ bewertet: ' . e($w['score']) : '✅ abgegeben') : ((int) $w['returned'] ? '↩️ überarbeiten' : ($w['updated_at'] ? '✏️ angefangen' : '🆕 offen')) ?> · <?= e($w['owner_name']) ?><?= $w['due_at'] ? ' · bis ' . e(event_when(['starts_at' => $w['due_at'], 'all_day' => 0])) : '' ?></div></div>
                    <?= icon('chevron', 'chev') ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<?php if ($teacher): ?>
    <h2 class="section-title">Meine Arbeitsblätter</h2>
    <?php if (!$mine): ?>
        <?= empty_state('sheet', 'Noch keine Arbeitsblätter', 'Lade unten ein Blatt hoch – als Foto oder PDF.') ?>
    <?php else: ?>
        <div class="list">
            <?php foreach ($mine as $w): ?>
                <a class="list-item" href="<?= e(url('/home/app/arbeitsblaetter/', ['id' => $w['id'], 'edit' => 1])) ?>">
                    <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('sheet') ?></span>
                    <div class="grow"><div class="title"><?= e($w['title']) ?></div>
                        <div class="sub"><?= (int) $w['published'] ? '✅ ' . e($w['class_name']) . ' · ' . (int) $w['handed'] . ' abgegeben' : '📝 Entwurf' ?> · <?= (int) $w['pages'] ?> S. · <?= count(ws_fields($w)) ?> Felder</div></div>
                    <?= icon('chevron', 'chev') ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    <div class="panel" id="new" style="margin-top:16px">
        <h2>Neues Arbeitsblatt</h2>
        <form method="post" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?><input type="hidden" name="do" value="create">
            <div class="form-row">
                <div class="field"><label for="ws-title">Titel</label><input type="text" id="ws-title" name="title" maxlength="120" required placeholder="z. B. Ohmsches Gesetz – Übung 3"></div>
                <div class="field"><label>Fach</label><input type="text" name="subject" maxlength="60" list="subjects"></div>
            </div>
            <div class="field"><label>Klasse</label><select name="class"><option value="">– später wählen –</option><?php foreach (known_classes() as $c): ?><option value="<?= e($c) ?>"><?= e($c) ?></option><?php endforeach; ?></select></div>
            <div class="field"><label>Blatt <span class="muted">(Fotos der Seiten oder ein PDF, max. <?= WS_MAX_PAGES ?> Seiten)</span></label><input type="file" name="pages[]" accept="image/*,application/pdf" multiple required></div>
            <button class="btn"><?= icon('upload') ?> Hochladen & Felder setzen</button>
        </form>
        <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
    </div>
<?php endif; ?>
<?php layout_end();
