<?php
/**
 * Notenverwaltung (after the idea of Easymark): a teacher keeps a gradebook per class and subject,
 * students see their entries, the current standing and a grade calculator ("Was wäre, wenn …?").
 *
 *   gradebooks     class + subject, mode 'grades' (1–5) or 'points', categories with weights (JSON),
 *                  Notenspiegel (percent thresholds for 1–4, points mode), published to the students or not
 *   grade_items    one Leistung (test, Mitarbeit, Hausübung …): category, date, max points, factor
 *   grade_entries  the value per student: a grade (1–5, also 1.5), points, the Mitarbeit marks
 *                  "+", "o+", "o", "o-", "-" (= 1 … 5, or 100/75/50/25/0 % of the points),
 *                  "nb" (nicht beurteilt – can be handed in later, does not count) or
 *                  "fehlt" (must be handed in, counts as 5 / 0 points until it is) — the same terms as Easymark
 *
 * The same calculation runs in the browser for the calculator (assets/js/app.js, [data-gradecalc]).
 */
declare(strict_types=1);

const GRADE_LABELS = [1 => 'Sehr gut', 2 => 'Gut', 3 => 'Befriedigend', 4 => 'Genügend', 5 => 'Nicht genügend'];
const GRADE_DEFAULT_CATEGORIES = [
    ['k' => 'test', 'name' => 'Schularbeiten & Tests', 'w' => 50],
    ['k' => 'ma', 'name' => 'Mitarbeit', 'w' => 30],
    ['k' => 'hue', 'name' => 'Hausübungen & Aufgaben', 'w' => 20],
];
/** Percent needed for grade 1, 2, 3, 4 (below the last: 5). */
const GRADE_DEFAULT_SCHEME = [87.5, 75, 62.5, 50];
const GRADE_MAX_ITEMS = 200;

function gb_find(int $id): ?array
{
    return q_one('SELECT * FROM gradebooks WHERE id = ?', [$id]);
}

/** @return list<array{k:string, name:string, w:float}> */
function gb_categories(array $gb): array
{
    $c = json_decode((string) $gb['categories'], true);
    return is_array($c) && $c ? $c : GRADE_DEFAULT_CATEGORIES;
}

/** @return array{0:float,1:float,2:float,3:float} */
function gb_scheme(array $gb): array
{
    $s = array_map('floatval', array_filter(explode(';', (string) $gb['scheme']), 'is_numeric'));
    return count($s) === 4 ? array_values($s) : GRADE_DEFAULT_SCHEME;
}

/** May $user manage this gradebook? The teacher who keeps it, and admins. */
function gb_can_edit(array $gb, array $user): bool
{
    return is_admin($user) || ((int) $gb['owner_id'] === (int) $user['id'] && is_teacher($user));
}

/** May $user (a student) see their own grades in it? */
function gb_student_can_see(array $gb, array $user): bool
{
    return (int) $gb['published'] === 1 && strcasecmp((string) $gb['class_name'], (string) $user['class_name']) === 0;
}

/** Students of the gradebook: the class now, plus anybody who already has entries (left the class). */
function gb_students(array $gb): array
{
    return q_all(
        "SELECT u.id, u.username, u.display_name, u.avatar_color, u.avatar, u.class_name, u.last_seen, u.role FROM users u
         WHERE u.role = 'user' AND u.banned = 0 AND (u.class_name = ?
            OR u.id IN (SELECT e.user_id FROM grade_entries e JOIN grade_items i ON i.id = e.item_id WHERE i.gradebook_id = ?))
         ORDER BY u.display_name",
        [$gb['class_name'], $gb['id']]
    );
}

function gb_items(int $gbId): array
{
    return q_all("SELECT * FROM grade_items WHERE gradebook_id = ? ORDER BY CASE WHEN day = '' THEN 1 ELSE 0 END, day, id", [$gbId]);
}

/** Entries of a gradebook: [user id][item id] => row. $userId limits to one person. */
function gb_entries(int $gbId, ?int $userId = null): array
{
    $rows = q_all(
        'SELECT e.* FROM grade_entries e JOIN grade_items i ON i.id = e.item_id WHERE i.gradebook_id = ?' . ($userId ? ' AND e.user_id = ?' : ''),
        $userId ? [$gbId, $userId] : [$gbId]
    );
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['user_id']][(int) $r['item_id']] = $r;
    }
    return $out;
}

/**
 * Normalises what a teacher typed. Returns the value to store ('' = delete), or null if invalid.
 * Grades: 1–5 in steps of 0.5 ("2,5" ok); points: 0 … max (decimals ok); always: + o+ o o- - nb fehlt.
 */
function grade_parse(string $raw, string $mode, ?int $max): ?string
{
    $v = strtolower(str_replace([' ', '−', '–'], ['', '-', '-'], trim(str_replace(',', '.', $raw))));
    if ($v === '') {
        return '';
    }
    // Mitarbeit marks: + o+ o o- -  (also typed as ~, 0+, 0-, +o, -o; a plain "0" stays zero points)
    $marks = ['+' => '+', 'o+' => 'o+', '0+' => 'o+', '+o' => 'o+', 'o' => 'o', '~' => 'o', '+/-' => 'o', '+-' => 'o', 'o-' => 'o-', '0-' => 'o-', '-o' => 'o-', '-' => '-'];
    if (isset($marks[$v])) {
        return $marks[$v];
    }
    if (in_array($v, ['nb', 'abw', 'a', 'x'], true)) {
        return 'nb';
    }
    if (in_array($v, ['fehlt', 'f', 'n'], true)) {
        return 'fehlt';
    }
    if (!is_numeric($v)) {
        return null;
    }
    $n = (float) $v;
    if ($mode === 'points') {
        return $n >= 0 && ($max === null || $n <= $max) ? rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.') : null;
    }
    return $n >= 1 && $n <= 5 && fmod($n * 2, 1.0) == 0.0 ? rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.') : null;
}

/**
 * Value of one entry as [score, out of] for the calculation, or null when it does not count.
 * Grades mode: score = the grade (1 … 5), out of = 1. Points mode: points of max.
 */
function grade_value(string $value, string $mode, ?int $max): ?array
{
    if ($value === 'nb' || $value === '') {
        return null;
    }
    if ($mode === 'points') {
        $m = (float) ($max ?: 0);
        if ($m <= 0) {
            return null;
        }
        return [match ($value) { '+' => $m, 'o+' => $m * 0.75, 'o', '~' => $m / 2, 'o-' => $m * 0.25, '-', 'fehlt' => 0.0, default => (float) $value }, $m];
    }
    return [match ($value) { '+' => 1.0, 'o+' => 2.0, 'o', '~' => 3.0, 'o-' => 4.0, '-', 'fehlt' => 5.0, default => (float) $value }, 1.0];
}

/** Grade for a percentage (points mode) after the Notenspiegel. */
function grade_from_percent(float $pct, array $scheme): int
{
    foreach ($scheme as $i => $min) {
        if ($pct >= $min) {
            return $i + 1;
        }
    }
    return 5;
}

/**
 * Standing of one student: per category and overall.
 * Returns ['cats' => [k => ['avg' => float|null, 'pct' => float|null, 'n' => int]], 'avg' => ?float, 'pct' => ?float, 'grade' => ?int]
 * Grades mode: weighted average of the category averages (1 best). Points mode: weighted percent → Notenspiegel.
 */
function gb_standing(array $gb, array $items, array $entries): array
{
    $mode = (string) $gb['mode'];
    $sum = [];
    foreach ($items as $it) {
        $e = $entries[(int) $it['id']] ?? null;
        $v = $e ? grade_value((string) $e['value'], $mode, $it['max_points'] !== null ? (int) $it['max_points'] : null) : null;
        if ($v === null) {
            continue;
        }
        $f = max(0.0, (float) $it['factor']) ?: 1.0;
        $k = (string) $it['category'];
        $sum[$k] ??= [0.0, 0.0, 0];
        $sum[$k][0] += $v[0] * $f;
        $sum[$k][1] += $v[1] * $f;
        $sum[$k][2]++;
    }
    $cats = [];
    $wSum = 0.0;
    $acc = 0.0;
    foreach (gb_categories($gb) as $c) {
        $s = $sum[$c['k']] ?? null;
        if (!$s || $s[1] <= 0) {
            $cats[$c['k']] = ['avg' => null, 'pct' => null, 'n' => 0];
            continue;
        }
        $val = $s[0] / $s[1];   // grades: average grade; points: share 0…1
        $cats[$c['k']] = $mode === 'points' ? ['avg' => null, 'pct' => $val * 100, 'n' => $s[2]] : ['avg' => $val, 'pct' => null, 'n' => $s[2]];
        $w = (float) $c['w'];
        if ($w > 0) {
            $acc += ($mode === 'points' ? $val * 100 : $val) * $w;
            $wSum += $w;
        }
    }
    if ($wSum <= 0) {
        return ['cats' => $cats, 'avg' => null, 'pct' => null, 'grade' => null];
    }
    $total = $acc / $wSum;
    return $mode === 'points'
        ? ['cats' => $cats, 'avg' => null, 'pct' => $total, 'grade' => grade_from_percent($total, gb_scheme($gb))]
        : ['cats' => $cats, 'avg' => $total, 'pct' => null, 'grade' => (int) min(5, max(1, round($total)))];
}

/** "2,35 → Gut (2)" or "78 % → Gut (2)" or "–". */
function grade_standing_text(array $st): string
{
    if ($st['grade'] === null) {
        return '–';
    }
    $base = $st['pct'] !== null ? number_format($st['pct'], 1, ',', '') . ' %' : number_format((float) $st['avg'], 2, ',', '');
    return $base . ' → ' . GRADE_LABELS[$st['grade']] . ' (' . $st['grade'] . ')';
}

/** A stored value for display: "2,5", "+", "abw." … */
function grade_display(string $value): string
{
    return match ($value) {
        'nb' => 'NB',
        'fehlt' => 'FEHLT',
        '~' => 'o',
        'o-' => 'o−',
        '-' => '−',
        default => str_replace('.', ',', $value),
    };
}

/** Gradebooks a student sees (published, their class). */
function gb_for_student(array $user): array
{
    if ((string) $user['class_name'] === '') {
        return [];
    }
    return q_all('SELECT g.*, u.display_name AS teacher_name FROM gradebooks g LEFT JOIN users u ON u.id = g.owner_id
                  WHERE g.class_name = ? AND g.published = 1 AND g.archived = 0 ORDER BY g.subject, g.id', [$user['class_name']]);
}

/** JSON the grade calculator in the browser works with. */
function gb_calc_json(array $gb, array $items, array $entries): string
{
    return (string) json_encode([
        'mode' => $gb['mode'],
        'labels' => GRADE_LABELS,
        'scheme' => gb_scheme($gb),
        'cats' => gb_categories($gb),
        'items' => array_map(fn($it) => [
            'c' => $it['category'], 'max' => $it['max_points'] !== null ? (int) $it['max_points'] : null, 'f' => (float) $it['factor'],
            'v' => (string) ($entries[(int) $it['id']]['value'] ?? ''),
        ], $items),
    ], JSON_UNESCAPED_UNICODE);
}

/** CSS class for a value badge (green / neutral / red). */
function grade_tone(string $value, string $mode, ?int $max): string
{
    if ($value === 'fehlt' || $value === '-') {
        return 'bad';
    }
    if ($value === 'nb') {
        return 'muted';
    }
    $v = grade_value($value, $mode, $max);
    if ($v === null) {
        return 'muted';
    }
    $q = $mode === 'points' ? $v[0] / $v[1] : (5 - $v[0]) / 4;   // 1 = best
    return $q >= 0.75 ? 'good' : ($q >= 0.4 ? 'mid' : 'bad');
}

/**
 * Open tasks (like Easymark's start page): for a teacher the Leistungen of their gradebooks that are
 * not graded for everybody yet; for a student their entries marked FEHLT.
 */
function grades_open_tasks(array $user): array
{
    if (is_teacher($user)) {
        $out = [];
        foreach (q_all('SELECT * FROM gradebooks WHERE owner_id = ? AND archived = 0', [$user['id']]) as $gb) {
            $n = count(array_filter(gb_students($gb), fn($s) => strcasecmp($s['class_name'], $gb['class_name']) === 0));
            foreach (q_all('SELECT i.*, (SELECT COUNT(*) FROM grade_entries e WHERE e.item_id = i.id) AS done FROM grade_items i WHERE i.gradebook_id = ? AND i.created_at > ?', [$gb['id'], time() - 60 * 86400]) as $it) {
                if ((int) $it['done'] < $n) {
                    $out[] = ['gb' => $gb, 'item' => $it, 'done' => (int) $it['done'], 'of' => $n];
                }
            }
        }
        return $out;
    }
    return q_all("SELECT i.*, g.subject, g.class_name, g.id AS gb_id FROM grade_entries e JOIN grade_items i ON i.id = e.item_id JOIN gradebooks g ON g.id = i.gradebook_id
                  WHERE e.user_id = ? AND e.value = 'fehlt' AND g.published = 1 AND g.archived = 0 ORDER BY i.day", [$user['id']]);
}
