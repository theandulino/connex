<?php
/** Admin: numbers per Lehrgang and class, and the user list as CSV (Excel). */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();

if (is_post() && input('do') === 'csv') {
    $rows = q_all('SELECT * FROM users ORDER BY class_name, display_name');
    admin_log('export', null, count($rows) . ' Konten als CSV');
    $file = 'connex-benutzer-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");   // BOM: Excel then reads the umlauts correctly
    // Excel in German uses ";" as separator. Cells starting with = + - @ are prefixed so Excel never runs them as formulas.
    $cell = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
    fputcsv($out, ['Benutzername', 'Name', 'E-Mail', 'Klasse', 'Lehrgang', 'Rolle', 'Microsoft', 'Zwei-Faktor', 'Gesperrt', 'Registriert', 'Zuletzt aktiv'], ';', '"', '');
    foreach ($rows as $u) {
        fputcsv($out, array_map($cell, [
            $u['username'], $u['display_name'], (string) $u['email'], $u['class_name'],
            $u['role'] === 'user' ? course_name(user_course($u)) : 'alle',
            ROLE_LABELS[$u['role']] ?? $u['role'],
            !empty($u['ms_id']) ? 'ja' : 'nein', totp_enabled($u) ? 'ja' : 'nein', (int) $u['banned'] ? 'ja' : 'nein',
            date('d.m.Y', (int) $u['created_at']), (int) $u['last_seen'] ? date('d.m.Y H:i', (int) $u['last_seen']) : '',
        ]), ';', '"', '');
    }
    fclose($out);
    exit;
}

$week = time() - 7 * 86400;
$users = q_all('SELECT id, role, class_name, last_seen, created_at, banned FROM users');
$byCourse = [];
$byClass = [];
foreach ($users as $u) {
    if ((int) $u['banned']) {
        continue;
    }
    $key = $u['role'] === 'user' ? user_course($u) : 'staff';
    $byCourse[$key] ??= ['n' => 0, 'active' => 0, 'new' => 0];
    $byCourse[$key]['n']++;
    $byCourse[$key]['active'] += (int) $u['last_seen'] > $week ? 1 : 0;
    $byCourse[$key]['new'] += (int) $u['created_at'] > $week ? 1 : 0;
    if ($u['role'] === 'user') {
        $c = $u['class_name'] !== '' ? $u['class_name'] : '–';
        $byClass[$c] ??= ['n' => 0, 'active' => 0, 'course' => user_course($u)];
        $byClass[$c]['n']++;
        $byClass[$c]['active'] += (int) $u['last_seen'] > $week ? 1 : 0;
    }
}
uksort($byClass, 'strnatcasecmp');
$content = [];
foreach (['posts' => 'Beiträge', 'materials' => 'Materialien', 'board_items' => 'Brett', 'help_rooms' => 'Lernräume'] as $t => $label) {
    foreach (q_all("SELECT course_id, COUNT(*) AS n FROM $t WHERE created_at > ? GROUP BY course_id", [time() - 30 * 86400]) as $r) {
        $content[(int) $r['course_id']][$label] = (int) $r['n'];
    }
}
$rowsCourse = array_merge(array_map(fn($c) => [$c['id'], $c['name'], course_dates($c), course_running($c)], courses()), [[COURSE_NONE, 'Ohne Lehrgang', '', false]]);

layout_start('Statistik', ['active' => 'apps', 'back' => url('/home/app/admin/')]);
?>
<div class="page-head"><div><h1>Statistik</h1><p>Schüler:innen pro Lehrgang und Klasse. „Aktiv“ = in den letzten 7 Tagen.</p></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="csv"><button class="btn btn-secondary"><?= icon('download') ?> Benutzerliste (CSV)</button></form></div>

<div class="panel">
    <h2>Lehrgänge</h2>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Lehrgang</th><th>Schüler:innen</th><th>Aktiv</th><th>Neu (7 Tage)</th><th class="hide-mobile">Inhalte (30 Tage)</th></tr></thead>
            <tbody>
            <?php foreach ($rowsCourse as [$id, $name, $dates, $running]): $s = $byCourse[$id] ?? ['n' => 0, 'active' => 0, 'new' => 0]; ?>
                <tr>
                    <td><strong><?= e($name) ?></strong><?= $running ? ' <span class="badge badge-ok">läuft</span>' : '' ?><?= $dates !== '' ? '<br><span class="muted small">' . e($dates) . '</span>' : '' ?></td>
                    <td><?= $s['n'] ?></td><td><?= $s['active'] ?></td><td><?= $s['new'] ?></td>
                    <td class="hide-mobile small muted"><?= e(implode(' · ', array_map(fn($k, $v) => "$v $k", array_keys($content[$id] ?? []), $content[$id] ?? []))) ?: '–' ?></td>
                </tr>
            <?php endforeach; ?>
            <?php $s = $byCourse['staff'] ?? ['n' => 0, 'active' => 0, 'new' => 0]; ?>
            <tr><td><strong>Lehrkräfte &amp; Admins</strong></td><td><?= $s['n'] ?></td><td><?= $s['active'] ?></td><td><?= $s['new'] ?></td>
                <td class="hide-mobile small muted"><?= e(implode(' · ', array_map(fn($k, $v) => "$v $k", array_keys($content[0] ?? []), $content[0] ?? []))) ?: '–' ?> <span class="muted">(für alle)</span></td></tr>
            </tbody>
        </table>
    </div>
</div>

<div class="panel">
    <h2>Klassen</h2>
    <?php if (!$byClass): ?><p class="muted">Noch keine Schüler:innen.</p><?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Klasse</th><th>Lehrgang</th><th>Schüler:innen</th><th>Aktiv</th></tr></thead>
            <tbody>
            <?php foreach ($byClass as $c => $s): ?>
                <tr><td><a class="text-link" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => $c === '–' ? '' : $c])) ?>"><?= e($c) ?></a></td><td class="small"><?= e(course_name($s['course'])) ?></td><td><?= $s['n'] ?></td><td><?= $s['active'] ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>
<?php layout_end();
