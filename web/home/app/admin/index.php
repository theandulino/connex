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
    <a class="card" href="<?= e(url('/home/app/admin/settings/')) ?>"><span class="tile-icon"><?= icon('settings') ?></span><h3>Einstellungen</h3><p>Ankündigung, Registrierung und Schul-Code.</p><span class="link">Öffnen &rarr;</span></a>
    <?php if (platform_admin()): $pending = (int) (platform_db()->run("SELECT COUNT(*) AS n FROM schools WHERE status = 'pending'")[0]['n'] ?? 0); ?>
    <a class="card" href="<?= e(url('/home/app/admin/schulen/')) ?>"><span class="tile-icon"><?= icon('home') ?></span><h3>Schulen<?= $pending ? ' <span class="count">' . $pending . '</span>' : '' ?></h3><p>Anfragen von Schulen freigeben, Start-Links senden, Schulen pausieren.</p><span class="link">Öffnen &rarr;</span></a>
    <?php endif; ?>
</div>

<div class="panel" style="margin-top:16px">
    <h2>System</h2>
    <p class="small muted">CONNEX v<?= e(APP_VERSION) ?> · PHP <?= e(PHP_VERSION) ?> · Datenbank: <?= e($dbInfo) ?> · Uploads: <?= e(format_bytes($storage)) ?></p>
</div>
<?php layout_end();
