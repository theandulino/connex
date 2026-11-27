<?php
/** Bereiche — hub for all app areas. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/materials.php';

$me = require_login();
$meId = (int) $me['id'];

$today = q_all('SELECT * FROM lessons WHERE user_id = ? AND weekday = ? ORDER BY start_time', [$meId, (int) date('N')]);
$now = date('H:i');
$next = null;
foreach ($today as $l) {
    if ($l['end_time'] > $now) {
        $next = $l;
        break;
    }
}
$newMaterials = q_all(
    'SELECT ' . MATERIAL_LIST_COLUMNS . ' FROM materials m JOIN users u ON u.id = m.user_id ORDER BY m.id DESC LIMIT 4'
);
$openRooms = (int) q_val('SELECT COUNT(*) FROM help_rooms WHERE starts_at IS NULL OR starts_at > ?', [time() - 7200]);

$tiles = [
    ['/home/app/assets/', 'book', 'Lernmaterial', 'Unterlagen, Skripten und Übungen von Lehrkräften und Mitschüler:innen.'],
    ['/home/app/books/', 'library', 'Schulbücher', 'Deine digi4school-E-Books mit einem Tipp öffnen.'],
    ['/assets/lesson-material/class/', 'users', 'Nach Klasse', 'Alle Materialien für deine Klasse auf einen Blick.'],
    ['/home/app/lernhilfe/', 'video', 'Lernhilfe', $openRooms ? ($openRooms === 1 ? '1 offener Lernraum' : "$openRooms offene Lernräume") . ' per Videocall.' : 'Gemeinsam per Videocall lernen.'],
    ['/home/app/mylbs/mylessons/', 'calendar', 'Meine Stunden', 'Dein persönlicher Stundenplan.'],
    ['/home/app/mylbs/friends/chat/', 'chat', 'Chat', 'Schreib mit deinen Freund:innen.'],
    ['/home/app/mylbs/friends/', 'users', 'Freunde', 'Finde Mitschüler:innen und vernetze dich.'],
    ['/help/', 'info', 'Hilfe', 'Schritt-für-Schritt-Anleitungen für alles in CONNEX.'],
    ['/account/feedback/', 'feedback', 'Feedback', 'Ideen und Fehler an das CONNEX-Team.'],
];
if (is_admin($me)) {
    $tiles[] = ['/home/app/admin/', 'shield', 'Administration', 'Benutzer, Meldungen und Einstellungen.'];
}

layout_start('Bereiche', ['active' => 'apps']);
?>
<div class="page-head"><div><h1>Bereiche</h1><p>Alles, was CONNEX für deinen Schulalltag kann.</p></div></div>

<?php if ($next): ?>
    <a class="panel" href="<?= e(url('/home/app/mylbs/mylessons/')) ?>" style="display:flex;gap:14px;align-items:center;border-left:4px solid var(--brand)">
        <span class="tile-icon" style="margin:0"><?= icon('calendar') ?></span>
        <span style="flex:1">
            <span class="muted small"><?= $next['start_time'] <= $now ? 'Jetzt' : 'Als Nächstes' ?> · <?= e($next['start_time']) ?>–<?= e($next['end_time']) ?></span><br>
            <strong><?= e($next['subject']) ?></strong><?= $next['room'] !== '' ? ' <span class="muted">· Raum ' . e($next['room']) . '</span>' : '' ?>
        </span>
        <?= icon('chevron', 'chev') ?>
    </a>
<?php endif; ?>

<section class="section">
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

<?php if ($newMaterials): ?>
    <section class="section">
        <h2 class="section-title">Neu im Lernbereich <a href="<?= e(url('/home/app/assets/')) ?>">Alle ansehen</a></h2>
        <div class="list">
            <?php foreach ($newMaterials as $m) { echo render_material_item($m); } ?>
        </div>
    </section>
<?php endif; ?>
<?php layout_end();
