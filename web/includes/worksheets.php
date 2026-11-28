<?php
/**
 * Arbeitsblätter: a teacher uploads a worksheet (photos or a PDF), places answer fields on it,
 * students fill it in in the browser and hand it in; answers with a solution are checked automatically.
 * Fields are stored as JSON on the worksheet: [{id, p (page index), x, y, w, h (percent), k (text|area|check|table), s (solution), pt (points)}]
 * Tables also have r (rows), c (columns), hr/hc (first row/column is a heading, not filled in) and s = [[cell solution, …], …].
 */
declare(strict_types=1);

const WS_MAX_PAGES = 20;
const WS_MAX_FIELDS = 300;
const WS_KINDS = ['text', 'area', 'check', 'table'];
const WS_TABLE_MAX_ROWS = 20;
const WS_TABLE_MAX_COLS = 10;

function ws_find(int $id): ?array
{
    return q_one('SELECT w.*, u.display_name AS owner_name FROM worksheets w JOIN users u ON u.id = w.owner_id WHERE w.id = ?', [$id]);
}

function ws_pages(int $wsId): array
{
    return q_all('SELECT * FROM worksheet_pages WHERE worksheet_id = ? ORDER BY sort, id', [$wsId]);
}

function ws_page_url(int $pageId): string
{
    return url('/api/', ['action' => 'image', 'kind' => 'ws', 'id' => $pageId]);
}

function ws_fields(array $ws): array
{
    $f = json_decode((string) ($ws['fields'] ?? '[]'), true);
    return is_array($f) ? $f : [];
}

/** Cleans fields coming from the editor. */
function ws_clean_fields(mixed $raw, int $pages): array
{
    $out = [];
    $seen = [];
    foreach (is_array($raw) ? array_slice($raw, 0, WS_MAX_FIELDS) : [] as $f) {
        if (!is_array($f)) {
            continue;
        }
        $id = preg_replace('/[^a-z0-9]/i', '', (string) ($f['id'] ?? ''));
        $id = $id !== '' && !isset($seen[$id]) ? substr($id, 0, 12) : bin2hex(random_bytes(4));
        $seen[$id] = true;
        $num = fn($v, $min, $max) => round(max($min, min($max, (float) $v)), 2);
        $x = $num($f['x'] ?? 0, 0, 99);
        $y = $num($f['y'] ?? 0, 0, 99);
        $kind = in_array($f['k'] ?? '', WS_KINDS, true) ? $f['k'] : 'text';
        $field = [
            'id' => $id,
            'p' => (int) max(0, min($pages - 1, (int) ($f['p'] ?? 0))),
            'x' => $x,
            'y' => $y,
            'w' => $num($f['w'] ?? 10, 1, 100 - $x),
            'h' => $num($f['h'] ?? 3, 0.8, 100 - $y),
            'k' => $kind,
            's' => $kind === 'table' ? '' : str_cut(trim((string) (is_scalar($f['s'] ?? '') ? $f['s'] ?? '' : '')), 300),
            'pt' => (int) max(0, min(100, (int) ($f['pt'] ?? 1))),
        ];
        if ($kind === 'table') {
            $rows = (int) max(1, min(WS_TABLE_MAX_ROWS, (int) ($f['r'] ?? 3)));
            $cols = (int) max(1, min(WS_TABLE_MAX_COLS, (int) ($f['c'] ?? 3)));
            $sol = [];
            for ($r = 0; $r < $rows; $r++) {
                for ($c = 0; $c < $cols; $c++) {
                    $v = $f['s'][$r][$c] ?? '';
                    $sol[$r][$c] = str_cut(trim(is_scalar($v) ? (string) $v : ''), 100);
                }
            }
            $field += ['r' => $rows, 'c' => $cols, 'hr' => empty($f['hr']) ? 0 : 1, 'hc' => empty($f['hc']) ? 0 : 1,
                'cw' => ws_shares($f['cw'] ?? null, $cols), 'rh' => ws_shares($f['rh'] ?? null, $rows)];
            $field['s'] = $sol;
        }
        $out[] = $field;
    }
    return $out;
}

/** Column widths / row heights in percent (sum 100, each at least 3); equal if missing or broken. */
function ws_shares(mixed $raw, int $n): array
{
    $v = is_array($raw) && count($raw) === $n ? array_map(fn($x) => max(3.0, (float) $x), array_values($raw)) : array_fill(0, $n, 1.0);
    $sum = array_sum($v) ?: 1;
    return array_map(fn($x) => round($x / $sum * 100, 2), $v);
}

/** CSS grid tracks for a table: "30fr 35fr 35fr" */
function ws_tracks(array $shares): string
{
    return implode(' ', array_map(fn($x) => $x . 'fr', $shares));
}

/** Can a table cell be filled in? (heading row/column cannot) */
function ws_cell_open(array $f, int $r, int $c): bool
{
    return !(!empty($f['hr']) && $r === 0) && !(!empty($f['hc']) && $c === 0);
}

/** Is an answer right? null = this field has no solution (not graded). Tables: see ws_check_cell(). */
function ws_check(array $field, mixed $answer): ?bool
{
    if ($field['k'] === 'table') {
        return null;
    }
    return ws_check_value($field['k'], (string) $field['s'], $answer);
}

function ws_check_cell(array $field, int $r, int $c, mixed $answer): ?bool
{
    return ws_cell_open($field, $r, $c) ? ws_check_value('text', (string) ($field['s'][$r][$c] ?? ''), $answer) : null;
}

function ws_check_value(string $kind, string $sol, mixed $answer): ?bool
{
    if ($sol === '') {
        return null;
    }
    if ($kind === 'check') {
        return (bool) $answer === in_array(mb_strtolower($sol), ['1', 'x', 'ja', 'true', '✓'], true);
    }
    $norm = fn(string $s) => preg_replace('/\s+/u', ' ', mb_strtolower(trim(str_replace(',', '.', $s))));
    $given = $norm((string) $answer);
    foreach (explode('|', $sol) as $alt) {   // alternatives: "Volt|V"
        if ($given !== '' && $given === $norm($alt)) {
            return true;
        }
    }
    return false;
}

/** Points reached / possible from the fields that have a solution. */
function ws_score(array $fields, array $answers): array
{
    $got = 0;
    $max = 0;
    foreach ($fields as $f) {
        if ($f['k'] === 'table') {
            // every cell with a solution counts on its own
            for ($r = 0; $r < $f['r']; $r++) {
                for ($c = 0; $c < $f['c']; $c++) {
                    $ok = ws_check_cell($f, $r, $c, $answers[$f['id']][$r][$c] ?? '');
                    if ($ok !== null) {
                        $max += $f['pt'];
                        $got += $ok ? $f['pt'] : 0;
                    }
                }
            }
            continue;
        }
        $ok = ws_check($f, $answers[$f['id']] ?? '');
        if ($ok === null) {
            continue;
        }
        $max += $f['pt'];
        if ($ok) {
            $got += $f['pt'];
        }
    }
    return [$got, $max];
}

/** Answers of one student (or a fresh empty row). */
function ws_answer(int $wsId, int $userId): array
{
    $row = q_one('SELECT * FROM worksheet_answers WHERE worksheet_id = ? AND user_id = ?', [$wsId, $userId]);
    $row ??= ['worksheet_id' => $wsId, 'user_id' => $userId, 'answers' => '{}', 'submitted_at' => null, 'updated_at' => 0, 'score' => null, 'feedback' => null, 'returned' => 0];
    $row['data'] = json_decode((string) $row['answers'], true) ?: [];
    return $row;
}

/** Answers from the browser: only known fields, strings up to 2000 chars, checkboxes as bool. */
function ws_clean_answers(mixed $raw, array $fields): array
{
    $raw = is_array($raw) ? $raw : [];
    $out = [];
    foreach ($fields as $f) {
        if (!array_key_exists($f['id'], $raw)) {
            continue;
        }
        $v = $raw[$f['id']];
        if ($f['k'] === 'table') {
            $cells = [];
            for ($r = 0; $r < $f['r']; $r++) {
                for ($c = 0; $c < $f['c']; $c++) {
                    $cell = is_array($v) ? ($v[$r][$c] ?? '') : '';
                    $cells[$r][$c] = ws_cell_open($f, $r, $c) ? str_cut(is_scalar($cell) ? (string) $cell : '', 500) : '';
                }
            }
            $out[$f['id']] = $cells;
            continue;
        }
        $out[$f['id']] = $f['k'] === 'check' ? (bool) $v : str_cut((string) (is_scalar($v) ? $v : ''), 2000);
    }
    return $out;
}

/**
 * Stores one page image from a file path (re-encoded with GD like every upload).
 * Returns [stored, width, height] or an error message.
 */
function ws_store_page_file(string $path): array|string
{
    $info = @getimagesize($path);
    if ($info === false || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
        return 'Nur Bilder (JPG, PNG, WebP) oder PDF.';
    }
    if (!images_can_process()) {
        return 'Auf dem Server fehlt die Bildbearbeitung (GD).';
    }
    if (!is_dir(IMAGE_DIR) && !mkdir(IMAGE_DIR, 0770, true)) {
        return 'Bild-Ordner fehlt.';
    }
    @ini_set('memory_limit', '384M');
    $src = @imagecreatefromstring((string) file_get_contents($path));
    if (!$src) {
        return 'Die Seite konnte nicht gelesen werden.';
    }
    $src = image_fix_orientation($src, $path, $info[2]);
    $img = image_resize($src, 1800);
    $webp = function_exists('imagewebp');
    $name = bin2hex(random_bytes(16)) . ($webp ? '.webp' : '.jpg');
    image_save($img, IMAGE_DIR . '/' . $name, $webp);
    return [$name, imagesx($img), imagesy($img)];
}

/** PDF → page images (needs pdftoppm from poppler-utils). Returns list of temp PNG paths or an error. */
function ws_pdf_pages(string $pdf): array|string
{
    $bin = trim((string) @shell_exec('command -v pdftoppm 2>/dev/null'));
    if ($bin === '' || !function_exists('proc_open')) {
        return 'PDFs kann dieser Server nicht umwandeln – lade die Seiten bitte als Fotos/Bilder hoch.';
    }
    $dir = DATA_DIR . '/tmp/ws-' . bin2hex(random_bytes(6));   // inside open_basedir
    @mkdir($dir, 0700, true);
    $cmd = [$bin, '-r', '110', '-png', '-l', (string) WS_MAX_PAGES, $pdf, $dir . '/p'];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($proc)) {
        return 'Das PDF konnte nicht umgewandelt werden.';
    }
    stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    $code = proc_close($proc);
    $files = glob($dir . '/p*.png') ?: [];
    natsort($files);
    if ($code !== 0 || !$files) {
        return 'Das PDF konnte nicht gelesen werden (passwortgeschützt oder beschädigt?).';
    }
    return array_values($files);
}

function ws_delete_files(int $wsId): void
{
    foreach (ws_pages($wsId) as $p) {
        delete_image_file(IMAGE_DIR, $p['stored_name']);
    }
}

/** The worksheet as a Termine entry (due date for the class), kept in sync. */
function ws_sync_event(array $ws): void
{
    $live = (int) $ws['published'] && $ws['due_at'] && $ws['class_name'] !== '';
    if (!$live) {
        if ($ws['event_id']) {
            q_exec('DELETE FROM events WHERE id = ?', [$ws['event_id']]);
            q_exec('UPDATE worksheets SET event_id = NULL WHERE id = ?', [$ws['id']]);
        }
        return;
    }
    $title = 'Arbeitsblatt: ' . str_cut($ws['title'], 140);
    $desc = 'Ausfüllen und abgeben in CONNEX → Bereiche → Arbeitsblätter.';
    if ($ws['event_id'] && q_val('SELECT id FROM events WHERE id = ?', [$ws['event_id']])) {
        q_exec('UPDATE events SET class_name = ?, title = ?, starts_at = ?, all_day = 0, description = ? WHERE id = ?', [$ws['class_name'], $title, (int) $ws['due_at'], $desc, $ws['event_id']]);
        return;
    }
    q_exec('INSERT INTO events (class_name, kind, title, description, starts_at, all_day, created_by, created_at, reminded) VALUES (?, ?, ?, ?, ?, 0, ?, ?, 0)',
        [$ws['class_name'], 'due', $title, $desc, (int) $ws['due_at'], $ws['owner_id'], time()]);
    q_exec('UPDATE worksheets SET event_id = ? WHERE id = ?', [db_last_id(), $ws['id']]);
}
