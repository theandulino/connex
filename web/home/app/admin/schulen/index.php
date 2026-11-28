<?php
/**
 * Schools on this CONNEX (only for admins of the platform owner's school):
 * approve requests, send the start link for the first admin account, pause or reject schools.
 */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();
if (!platform_admin()) {
    redirect(url('/home/app/admin/'));
}

$statusLabel = ['pending' => 'Angefragt', 'active' => 'Aktiv', 'paused' => 'Pausiert', 'rejected' => 'Abgelehnt'];
$newLink = null;   // [school name, link] shown once after creating it

/** Fresh one-time link for the first admin account of a school (valid 14 days). */
function school_invite(array $school): string
{
    $token = bin2hex(random_bytes(24));
    platform_db()->run('UPDATE schools SET invite_hash = ?, invite_until = ? WHERE slug = ?', [hash('sha256', $token), time() + 14 * 86400, $school['slug']]);
    return school_url($school) . '/account/register/?invite=' . $token;
}

function school_user_count(array $school): int
{
    $file = school_data_dir($school) . '/connex.sqlite';
    if (!is_file($file)) {
        return 0;
    }
    try {
        return (int) ((new Database($file))->run('SELECT COUNT(*) AS n FROM users')[0]['n'] ?? 0);
    } catch (Throwable) {
        return 0;
    }
}

if (is_post()) {
    $school = school_by_slug(input('slug'));
    $do = input('do');
    if (!$school) {
        flash('error', 'Diese Schule gibt es nicht.');
    } elseif ($school['slug'] === school_defaults()['slug']) {
        flash('error', 'Die erste Schule kann hier nicht geändert werden.');
    } elseif ($do === 'approve' && in_array($school['status'], ['pending', 'rejected'], true)) {
        $dir = 'schools/' . $school['slug'];
        @mkdir(DATA_ROOT . '/' . $dir, 0770, true);
        platform_db()->run("UPDATE schools SET status = 'active', dir = ?, approved_at = ? WHERE slug = ?", [$dir, time(), $school['slug']]);
        $school = school_by_slug($school['slug']);
        $link = school_invite($school);
        $mailed = send_mail($school['contact_email'], 'CONNEX für ' . $school['name'] . ' ist bereit', "Hallo {$school['contact_name']},\n\n"
            . "CONNEX für die {$school['name']} ist freigeschaltet: " . school_url($school) . "\n\n"
            . "Mit diesem Link legst du das erste Konto an – es wird Admin der Schule (gültig 14 Tage, nur einmal verwendbar):\n\n$link\n\n"
            . "Danach können sich Schüler:innen und Lehrkräfte selbst registrieren. Unter Admin → Einstellungen kannst du einen Schul-Code festlegen, "
            . "damit nur eure Schule beitreten kann.\n\nDein CONNEX-Team");
        $newLink = [$school['name'], $link, $mailed];
    } elseif ($do === 'invite' && $school['status'] === 'active') {
        $link = school_invite($school);
        $newLink = [$school['name'], $link, false];
    } elseif ($do === 'reject' && $school['status'] === 'pending') {
        platform_db()->run("UPDATE schools SET status = 'rejected', invite_hash = NULL WHERE slug = ?", [$school['slug']]);
        flash('success', $school['name'] . ' abgelehnt.');
    } elseif ($do === 'pause' && $school['status'] === 'active') {
        platform_db()->run("UPDATE schools SET status = 'paused' WHERE slug = ?", [$school['slug']]);
        flash('success', $school['name'] . ' pausiert – die Adresse ist nicht mehr erreichbar, die Daten bleiben erhalten.');
    } elseif ($do === 'resume' && $school['status'] === 'paused') {
        platform_db()->run("UPDATE schools SET status = 'active' WHERE slug = ?", [$school['slug']]);
        flash('success', $school['name'] . ' ist wieder aktiv.');
    } elseif ($do === 'delete' && in_array($school['status'], ['pending', 'rejected'], true)) {
        platform_db()->run('DELETE FROM schools WHERE slug = ?', [$school['slug']]);
        flash('success', 'Anfrage von ' . $school['name'] . ' gelöscht.');
    }
    if (!$newLink) {
        redirect(url('/home/app/admin/schulen/'));
    }
}

$all = platform_db()->run("SELECT * FROM schools ORDER BY CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 WHEN 'paused' THEN 2 ELSE 3 END, created_at DESC");

layout_start('Schulen', ['active' => 'apps', 'back' => url('/home/app/admin/'), 'live' => false]);
?>
<div class="page-head"><div><h1>Schulen</h1><p>Alle Schulen auf <?= e(platform_domain()) ?> – Anfragen freigeben und verwalten.</p></div></div>

<?php if ($newLink): ?>
    <div class="panel" style="border-color:var(--brand)">
        <h2>Start-Link für <?= e($newLink[0]) ?></h2>
        <p class="small"><?= $newLink[2] ? 'Er wurde per E-Mail an die Kontaktperson geschickt.' : 'Schick ihn der Kontaktperson – er wird nur jetzt angezeigt.' ?> Gültig 14 Tage, nur einmal verwendbar; das erste Konto wird Admin der Schule.</p>
        <div class="copy-row"><input type="text" readonly value="<?= e($newLink[1]) ?>" aria-label="Start-Link"></div>
    </div>
<?php endif; ?>

<?php foreach ($all as $s): $users = $s['status'] === 'active' || $s['status'] === 'paused' ? school_user_count($s) : 0; ?>
    <div class="panel school-row">
        <div class="school-head">
            <div>
                <h3><?= e($s['name']) ?><?= $s['city'] !== '' ? ' <span class="muted">· ' . e($s['city']) . '</span>' : '' ?></h3>
                <p class="small muted">
                    <?php if ($s['status'] === 'active'): ?><a href="<?= e(school_url($s)) ?>/" target="_blank" rel="noopener"><?= e($s['slug'] . '.' . platform_domain()) ?></a><?php else: ?><?= e($s['slug'] . '.' . platform_domain()) ?><?php endif; ?>
                    <?= $s['slug'] === school_defaults()['slug'] ? ' · erste Schule' : '' ?>
                    <?php if ($s['status'] === 'active' || $s['status'] === 'paused'): ?> · <?= $users ?> Mitglieder<?php endif; ?>
                </p>
            </div>
            <span class="badge status-<?= e($s['status']) ?>"><?= e($statusLabel[$s['status']] ?? $s['status']) ?></span>
        </div>
        <?php if ($s['contact_email'] !== ''): ?>
            <p class="small">Kontakt: <?= e($s['contact_name']) ?> · <a href="mailto:<?= e($s['contact_email']) ?>"><?= e($s['contact_email']) ?></a> · <?= e($s['contact_role']) ?> · angefragt <?= e(date('d.m.Y', (int) $s['created_at'])) ?></p>
        <?php endif; ?>
        <?php if ($s['untis_server'] !== ''): ?><p class="small muted">WebUntis: <?= e($s['untis_server'] . ($s['untis_school'] !== '' ? ' · ' . $s['untis_school'] : '')) ?></p><?php endif; ?>
        <?php if (!empty($s['message'])): ?><p class="small school-msg"><?= nl2br(e($s['message'])) ?></p><?php endif; ?>
        <?php if ($s['slug'] !== school_defaults()['slug']): ?>
        <form method="post" class="school-actions">
            <?= csrf_field() ?>
            <input type="hidden" name="slug" value="<?= e($s['slug']) ?>">
            <?php if ($s['status'] === 'pending' || $s['status'] === 'rejected'): ?>
                <button class="btn btn-sm" name="do" value="approve">Freigeben &amp; Start-Link senden</button>
            <?php endif; ?>
            <?php if ($s['status'] === 'pending'): ?>
                <button class="btn btn-sm btn-ghost" name="do" value="reject">Ablehnen</button>
            <?php endif; ?>
            <?php if ($s['status'] === 'active'): ?>
                <?php if ($users === 0): ?><button class="btn btn-sm btn-ghost" name="do" value="invite">Neuen Start-Link erstellen</button><?php endif; ?>
                <button class="btn btn-sm btn-ghost" name="do" value="pause" data-confirm="<?= e($s['name']) ?> pausieren? Die Adresse ist dann nicht erreichbar, die Daten bleiben erhalten.">Pausieren</button>
            <?php endif; ?>
            <?php if ($s['status'] === 'paused'): ?>
                <button class="btn btn-sm" name="do" value="resume">Wieder aktivieren</button>
            <?php endif; ?>
            <?php if ($s['status'] === 'pending' || $s['status'] === 'rejected'): ?>
                <button class="btn btn-sm btn-danger" name="do" value="delete" data-confirm="Anfrage von <?= e($s['name']) ?> löschen?">Löschen</button>
            <?php endif; ?>
        </form>
        <?php endif; ?>
    </div>
<?php endforeach; ?>

<style>
    .school-row { margin-bottom: 12px; }
    .school-head { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; }
    .school-head h3 { margin: 0 0 2px; font-size: 17px; }
    .school-head > div { min-width: 0; }
    .school-msg { background: var(--surface-2); border-radius: var(--radius-sm); padding: 8px 10px; white-space: normal; overflow-wrap: anywhere; }
    .school-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    .badge.status-pending { background: #fff3cd; color: #7a5600; }
    .badge.status-active { background: #dff3ea; color: var(--success); }
    .badge.status-paused, .badge.status-rejected { background: var(--surface-2); color: var(--muted); }
    .copy-row input { width: 100%; font-family: ui-monospace, monospace; font-size: 13px; }
</style>
<?php layout_end();
