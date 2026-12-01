<?php
/** Lernmaterial nach Klasse — ?c=1A shows one class, without ?c all classes. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/materials.php';

$me = require_login();
$class = strtoupper(input('c'));
[$cw, $cp] = course_filter('course_id');   // Lehrgänge

if ($class !== '') {
    $materials = q_all(
        'SELECT ' . MATERIAL_LIST_COLUMNS . " FROM materials m JOIN users u ON u.id = m.user_id WHERE m.class_name = ? AND $cw ORDER BY m.subject, m.id DESC",
        array_merge([$class], $cp)
    );
    $members = (int) q_val('SELECT COUNT(*) FROM users WHERE class_name = ? AND banned = 0', [$class]);
    $bySubject = [];
    foreach ($materials as $m) {
        $bySubject[$m['subject'] !== '' ? $m['subject'] : 'Allgemein'][] = $m;
    }

    layout_start('Klasse ' . $class, ['active' => 'apps', 'back' => url('/assets/lesson-material/class/')]);
    ?>
    <div class="page-head">
        <div><h1>Klasse <?= e($class) ?></h1><p><?= count($materials) ?> Materialien · <?= $members ?> Mitglieder</p></div>
        <a class="btn" href="<?= e(url('/home/app/assets/', ['upload' => 1])) ?>#upload"><?= icon('upload') ?> Hochladen</a>
    </div>
    <?php if (!$materials): ?>
        <?= empty_state('book', 'Noch kein Material für ' . $class, 'Lade Unterlagen hoch und trag „' . $class . '“ als Klasse ein.') ?>
    <?php endif; ?>
    <?php foreach ($bySubject as $subject => $items): ?>
        <div class="list">
            <div class="list-head"><?= e($subject) ?> (<?= count($items) ?>)</div>
            <?php foreach ($items as $m) { echo render_material_item($m); } ?>
        </div>
    <?php endforeach; ?>
    <?php
    layout_end();
    exit;
}

$classes = q_all(
    "SELECT class_name, COUNT(*) AS n, MAX(created_at) AS last FROM materials WHERE class_name != '' AND $cw GROUP BY class_name ORDER BY class_name", $cp
);
$general = (int) q_val("SELECT COUNT(*) FROM materials WHERE class_name = '' AND $cw", $cp);

layout_start('Nach Klasse', ['active' => 'apps', 'back' => url('/home/app/'), 'narrow' => true]);
?>
<div class="page-head"><div><h1>Lernmaterial nach Klasse</h1><p>Wähle eine Klasse.</p></div></div>

<?php if ($me['class_name'] !== ''): ?>
    <a class="panel" href="<?= e(url('/assets/lesson-material/class/', ['c' => $me['class_name']])) ?>" style="display:flex;gap:12px;align-items:center;border-left:4px solid var(--brand)">
        <span class="tile-icon" style="margin:0"><?= icon('users') ?></span>
        <span style="flex:1"><span class="muted small">Deine Klasse</span><br><strong><?= e($me['class_name']) ?></strong></span><?= icon('chevron', 'chev') ?>
    </a>
<?php endif; ?>

<div class="list">
    <?php foreach ($classes as $c): ?>
        <a class="list-item" href="<?= e(url('/assets/lesson-material/class/', ['c' => $c['class_name']])) ?>">
            <span class="tile-icon" style="margin:0;width:42px;height:42px;font-weight:800;font-size:13px"><?= e(str_cut($c['class_name'], 4)) ?></span>
            <div class="grow"><div class="title">Klasse <?= e($c['class_name']) ?></div><div class="sub"><?= (int) $c['n'] ?> Materialien · zuletzt <?= e(time_ago((int) $c['last'])) ?></div></div>
            <?= icon('chevron', 'chev') ?>
        </a>
    <?php endforeach; ?>
    <a class="list-item" href="<?= e(url('/home/app/assets/')) ?>">
        <span class="tile-icon" style="margin:0;width:42px;height:42px"><?= icon('book') ?></span>
        <div class="grow"><div class="title">Alle Materialien</div><div class="sub"><?= $general ?> ohne Klassenzuordnung</div></div><?= icon('chevron', 'chev') ?>
    </a>
</div>
<?php layout_end();
