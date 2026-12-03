<?php
/** Bereiche — hub for all app areas. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/materials.php';

$me = require_login();
$meId = (int) $me['id'];

$today = schedule_today($me);
$now = date('H:i');
$next = null;
$nextLabel = '';
foreach ($today as $l) {
    if ($l['end_time'] > $now && empty($l['cancelled'])) {
        $next = $l;
        $nextLabel = $l['start_time'] <= $now ? 'Jetzt' : 'Als Nächstes';
        break;
    }
}
// From 17:00 (and at the weekend): the first lesson of the next school day.
$focusDay = schedule_focus_day();
if (!$next && date('Y-m-d', $focusDay) !== date('Y-m-d')) {
    foreach (schedule_for_day($me, $focusDay) as $l) {
        if (empty($l['cancelled'])) {
            $next = $l;
            $nextLabel = schedule_day_label($focusDay);
            break;
        }
    }
}
[$cw, $cp] = course_filter('m.course_id');   // Lehrgänge
$newMaterials = q_all(
    'SELECT ' . MATERIAL_LIST_COLUMNS . " FROM materials m JOIN users u ON u.id = m.user_id WHERE $cw ORDER BY m.id DESC LIMIT 4", $cp
);
$upcoming = events_for($me, strtotime('today'), strtotime('today') + 86400 * 8);
$upcoming = array_slice(array_values(array_filter($upcoming, fn($e) => !$e['done'])), 0, 3);
[$hw, $hp] = course_filter('course_id');
$openRooms = (int) q_val("SELECT COUNT(*) FROM help_rooms WHERE (starts_at IS NULL OR starts_at > ?) AND $hw", array_merge([time() - 7200], $hp));

$lunch = menu_today();
$dueCards = (int) q_val(
    "SELECT COUNT(*) FROM cards c JOIN decks d ON d.id = c.deck_id LEFT JOIN card_progress p ON p.card_id = c.id AND p.user_id = ?
     WHERE (d.user_id = ? OR (d.class_name != '' AND d.class_name = ?)) AND p.due_at IS NOT NULL AND p.due_at <= ?",
    [$meId, $meId, (string) $me['class_name'], time()]
);
$openSheets = (string) $me['class_name'] === '' ? 0 : (int) q_val(
    'SELECT COUNT(*) FROM worksheets w LEFT JOIN worksheet_answers a ON a.worksheet_id = w.id AND a.user_id = ?
     WHERE w.published = 1 AND w.class_name = ? AND w.owner_id != ? AND (a.submitted_at IS NULL OR a.returned = 1)',
    [$meId, (string) $me['class_name'], $meId]
);
$sections = [
    'Schulalltag' => [
        ['/home/app/mylbs/mylessons/', 'calendar', 'Stundenplan', 'Dein Stundenplan – direkt aus WebUntis.'],
        ['/home/app/termine/', 'bell', 'Termine', 'Hausaufgaben, Tests, Schularbeiten und Schultermine – mit Erinnerung.'],
        ['/home/app/speiseplan/', 'food', 'Speiseplan', $lunch ? 'Heute: ' . str_cut(str_replace("\n", ', ', $lunch['text']), 70) : 'Was es diese Woche in Kantine und Internat gibt.'],
        ['/home/app/brett/', 'pin', 'Schwarzes Brett', 'Bücher & Werkzeug, Fundsachen, Fahrgemeinschaften zum Lehrgang.'],
    ],
    'Lernen' => [
        ['/home/app/assets/', 'book', 'Lernmaterial', 'Unterlagen, Skripten und Übungen von Lehrkräften und Mitschüler:innen.'],
        ['/home/app/books/', 'library', 'Schulbücher', 'Deine digi4school-E-Books mit einem Tipp öffnen.'],
        ['/home/app/lernhilfe/', 'video', 'Lernhilfe', $openRooms ? ($openRooms === 1 ? '1 offener Lernraum' : "$openRooms offene Lernräume") . ' per Videocall.' : 'Gemeinsam per Videocall lernen.'],
        ['/home/app/arbeitsblaetter/', 'sheet', 'Arbeitsblätter', $openSheets ? ($openSheets === 1 ? '1 offenes Arbeitsblatt' : "$openSheets offene Arbeitsblätter") . ' – direkt ausfüllen.' : 'Arbeitsblätter im Browser ausfüllen und abgeben.'],
        ['/home/app/karteikarten/', 'cards', 'Karteikarten', $dueCards ? "$dueCards Karten sind heute fällig." : 'Lernen mit Wiederholung im richtigen Abstand – auch mit der Klasse.'],
        ['/home/app/bewertung/', 'grade', is_teacher($me) ? 'Noten' : 'Meine Noten', is_teacher($me) ? 'Notenbuch pro Klasse und Fach: Leistungen erfassen, gewichten, Noten berechnen.' : 'Deine Bewertungen in allen Fächern – mit Notenkalkulator.'],
        ['/home/app/noten/', 'grade', 'Notenrechner', 'Deine Noten und dein Schnitt pro Fach – bleibt auf deinem Gerät.'],
        ['/home/app/timer/', 'timer', 'Lern-Timer', 'Konzentriert lernen mit Pausen (Pomodoro).'],
    ],
];
if (is_admin($me)) {
    $sections['Verwaltung'] = [['/home/app/admin/', 'shield', 'Administration', (reports_open_count() ? reports_open_count() . ' offene Meldungen · ' : '') . 'Benutzer, Lehrgänge und Einstellungen.']];
}

layout_start('Bereiche', ['active' => 'apps', 'topics' => ['materials', 'books', 'help', 'events', 'menu', 'cards', 'worksheets']]);
?>
<div class="page-head"><div><h1>Bereiche</h1><p>Alles, was CONNEX für deinen Schulalltag kann.</p></div></div>

<?php if ($next): ?>
    <a class="panel" href="<?= e(url('/home/app/mylbs/mylessons/')) ?>" style="display:flex;gap:14px;align-items:center;border-left:4px solid var(--brand)">
        <span class="tile-icon" style="margin:0"><?= icon('calendar') ?></span>
        <span style="flex:1">
            <span class="muted small"><?= e($nextLabel) ?> · <?= e($next['start_time']) ?>–<?= e($next['end_time']) ?></span><br>
            <strong><?= e($next['subject']) ?></strong><?= $next['room'] !== '' ? ' <span class="muted">· Raum ' . e($next['room']) . '</span>' : '' ?>
        </span>
        <?= icon('chevron', 'chev') ?>
    </a>
<?php endif; ?>

<?php if ($upcoming): ?>
    <section class="section">
        <h2 class="section-title">Demnächst <a href="<?= e(url('/home/app/termine/')) ?>">Alle Termine</a></h2>
        <div class="list">
            <?php foreach ($upcoming as $ev): [$label, $emoji] = event_kind($ev['kind']); ?>
                <a class="list-item event" href="<?= e(url('/home/app/termine/')) ?>#event-<?= (int) $ev['id'] ?>">
                    <span class="event-emoji" aria-hidden="true"><?= $emoji ?></span>
                    <div class="grow"><div class="title"><?= e($ev['title']) ?></div><div class="sub"><?= e(event_when($ev)) ?> · <?= e($label) ?></div></div>
                    <?= icon('chevron', 'chev') ?>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>

<?php foreach ($sections as $heading => $tiles): ?>
    <section class="section">
        <h2 class="section-title"><?= e($heading) ?></h2>
        <div class="grid">
            <?php foreach ($tiles as [$href, $ic, $title, $text]): ?>
                <a class="card" href="<?= e(url($href)) ?>">
                    <span class="tile-icon"><?= icon($ic) ?></span>
                    <h3><?= e($title) ?></h3>
                    <p><?= e($text) ?></p>
                    <span class="link">Öffnen &rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>

<?php if ($newMaterials): ?>
    <section class="section">
        <h2 class="section-title">Neu im Lernbereich <a href="<?= e(url('/home/app/assets/')) ?>">Alle ansehen</a></h2>
        <div class="list">
            <?php foreach ($newMaterials as $m) { echo render_material_item($m); } ?>
        </div>
    </section>
<?php endif; ?>
<?php layout_end();
