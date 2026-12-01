<?php
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_admin();

$stats = [
    'Mitglieder'     => (int) q_val('SELECT COUNT(*) FROM users'),
    'Aktiv (7 Tage)' => (int) q_val('SELECT COUNT(*) FROM users WHERE last_seen > ?', [time() - 86400 * 7]),
    'Beiträge'       => (int) q_val('SELECT COUNT(*) FROM posts'),
    'Nachrichten'    => (int) q_val('SELECT COUNT(*) FROM messages'),
    'Materialien'    => (int) q_val('SELECT COUNT(*) FROM materials'),
    'Lernräume'      => (int) q_val('SELECT COUNT(*) FROM help_rooms'),
    'Offene Meldungen' => reports_open_count(),
    'Offenes Feedback' => (int) q_val("SELECT COUNT(*) FROM feedback WHERE status = 'open'"),
    'Neu (7 Tage)'   => (int) q_val('SELECT COUNT(*) FROM users WHERE created_at > ?', [time() - 86400 * 7]),
];
$storage = 0;
foreach (glob(UPLOAD_DIR . '/*') ?: [] as $f) {
    $storage += (int) filesize($f);
}
$dbInfo = db()->driver === 'mysql' ? 'MySQL' : 'SQLite';

layout_start('Administration', ['active' => 'apps', 'back' => url('/home/app/')]);
?>
<div class="page-head"><div><h1>Administration</h1><p>Überblick über CONNEX</p></div></div>

<div class="stats">
    <?php foreach ($stats as $label => $n): ?>
        <div class="stat"><strong><?= number_format($n, 0, ',', '.') ?></strong><span><?= e($label) ?></span></div>
    <?php endforeach; ?>
</div>

<div class="grid grid-2">
    <a class="card" href="<?= e(url('/home/app/admin/overview/')) ?>"><span class="tile-icon"><?= icon('users') ?></span><h3>Benutzer &amp; Moderation</h3><p>Rollen vergeben, Konten sperren, Passwort-Links erstellen, Feedback und Beiträge prüfen.</p><span class="link">Öffnen &rarr;</span></a>
    <a class="card" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'reports'])) ?>"><span class="tile-icon"><?= icon('shield') ?></span><h3>Meldungen<?= reports_open_count() ? ' (' . reports_open_count() . ')' : '' ?></h3><p>Gemeldete Beiträge, Kommentare und Nachrichten prüfen und entfernen.</p><span class="link">Öffnen &rarr;</span></a>
    <a class="card" href="<?= e(url('/home/app/admin/lehrgaenge/')) ?>"><span class="tile-icon"><?= icon('calendar') ?></span><h3>Lehrgänge</h3><p><?= courses_enabled() ? 'Getrennt' : 'Noch nicht getrennt' ?> · Termine und welche Klasse in welchem Lehrgang ist.</p><span class="link">Öffnen &rarr;</span></a>
    <a class="card" href="<?= e(url('/home/app/admin/statistik/')) ?>"><span class="tile-icon"><?= icon('chart') ?></span><h3>Statistik &amp; Export</h3><p>Zahlen pro Lehrgang und Klasse, Benutzerliste als CSV.</p><span class="link">Öffnen &rarr;</span></a>
    <a class="card" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'log'])) ?>"><span class="tile-icon"><?= icon('file') ?></span><h3>Protokoll</h3><p>Wer hat wann was in der Administration geändert.</p><span class="link">Öffnen &rarr;</span></a>
    <a class="card" href="<?= e(url('/home/app/admin/settings/')) ?>"><span class="tile-icon"><?= icon('settings') ?></span><h3>Einstellungen</h3><p>Ankündigung, Registrierung, Schul-Code, Klassen, Microsoft, Android-App.</p><span class="link">Öffnen &rarr;</span></a>
</div>

<div class="panel" style="margin-top:16px">
    <h2>System</h2>
    <p class="small muted">CONNEX v<?= e(APP_VERSION) ?> (<a class="text-link" href="<?= e(url('/help/neu/')) ?>">was ist neu</a>) · PHP <?= e(PHP_VERSION) ?> · Datenbank: <?= e($dbInfo) ?> · Uploads: <?= e(format_bytes($storage)) ?></p>
</div>
<?php layout_end();
