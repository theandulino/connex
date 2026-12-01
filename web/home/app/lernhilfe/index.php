<?php
/** Lernhilfe — offer or request help; each entry gets its own video call inside CONNEX (call/). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$error = '';

if (is_post()) {
    live_topic('help');
    if (input('do') === 'delete') {
        $room = q_one('SELECT * FROM help_rooms WHERE id = ?', [input_int('id')]);
        if ($room && ((int) $room['user_id'] === $meId || is_admin($me))) {
            q_exec('DELETE FROM help_rooms WHERE id = ?', [$room['id']]);
            flash('success', 'Eintrag gelöscht.');
        }
        redirect(url('/home/app/lernhilfe/'));
    }

    $kind = input('kind') === 'request' ? 'request' : 'offer';
    $subject = input('subject');
    $title = input('title');
    $desc = input('description');
    $when = input('starts_at');
    $startsAt = null;
    if ($when !== '') {
        $ts = strtotime($when);
        $startsAt = $ts !== false ? $ts : null;
    }

    if ($subject === '' || str_len($subject) > 64) {
        $error = 'Bitte gib ein Fach an.';
    } elseif (str_len($title) < 3 || str_len($title) > 160) {
        $error = 'Bitte gib einen Titel mit 3–160 Zeichen an.';
    } elseif (str_len($desc) > 1000) {
        $error = 'Die Beschreibung ist zu lang.';
    } elseif ($when !== '' && ($startsAt === null || $startsAt < time() - 3600)) {
        $error = 'Bitte wähle einen Zeitpunkt in der Zukunft.';
    } elseif ((int) q_val('SELECT COUNT(*) FROM help_rooms WHERE user_id = ? AND created_at > ?', [$meId, time() - 86400]) >= 10) {
        $error = 'Du hast heute schon viele Einträge erstellt.';
    } else {
        $slug = 'CONNEX-LBS1-' . bin2hex(random_bytes(6));
        q_exec(
            'INSERT INTO help_rooms (user_id, kind, subject, title, description, room_slug, starts_at, created_at, course_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$meId, $kind, $subject, $title, $desc, $slug, $startsAt, time(), course_for_new($me)]
        );
        flash('success', 'Lernraum erstellt.');
        redirect(url('/home/app/lernhilfe/'));
    }
}

// Remove rooms that are long over (scheduled > 1 day ago, or unscheduled > 14 days old).
// A running call is never removed here — it is deleted 10 seconds after it ends (bin/connex-ws.php).
q_exec('DELETE FROM help_rooms WHERE live_count = 0 AND ((starts_at IS NOT NULL AND starts_at < ?) OR (starts_at IS NULL AND created_at < ?))', [time() - 86400, time() - 86400 * 14]);

$filter = input('k');
[$cw, $cp] = course_filter('h.course_id');   // Lehrgänge
$where = 'WHERE ' . $cw . (in_array($filter, ['offer', 'request'], true) ? ' AND h.kind = ?' : '');
$rooms = q_all(
    "SELECT h.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, u.last_seen FROM help_rooms h JOIN users u ON u.id = h.user_id $where
     ORDER BY CASE WHEN h.live_count > 0 THEN 0 ELSE 1 END, h.live_since DESC, CASE WHEN h.starts_at IS NULL THEN 1 ELSE 0 END, h.starts_at, h.id DESC LIMIT 60",
    in_array($filter, ['offer', 'request'], true) ? array_merge($cp, [$filter]) : $cp
);

layout_start('Lernhilfe', [
    'topics' => ['help'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'action' => '<a class="appbar-btn" href="#new" data-focus="#title" aria-label="Neuer Lernraum">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Lernhilfe via Videocall</h1><p>Biete Hilfe an oder frag nach Unterstützung – jeder Eintrag hat einen eigenen Videoraum.</p></div></div>

<div class="chips">
    <a class="chip <?= $filter === '' ? 'active' : '' ?>" href="<?= e(url('/home/app/lernhilfe/')) ?>">Alle</a>
    <a class="chip <?= $filter === 'offer' ? 'active' : '' ?>" href="<?= e(url('/home/app/lernhilfe/', ['k' => 'offer'])) ?>">🙋 Biete Hilfe</a>
    <a class="chip <?= $filter === 'request' ? 'active' : '' ?>" href="<?= e(url('/home/app/lernhilfe/', ['k' => 'request'])) ?>">❓ Suche Hilfe</a>
</div>

<?php if (!$rooms): ?>
    <?= empty_state('video', 'Gerade keine Lernräume', 'Erstelle unten einen Raum – z. B. „Mathe-Lerngruppe vor der Schularbeit“.') ?>
<?php else: ?>
    <div class="grid grid-3 grid-1-xs">
        <?php foreach ($rooms as $r):
            $inCall = (int) $r['live_count'];
            $live = $inCall > 0 || $r['starts_at'] === null || ((int) $r['starts_at'] <= time() + 600 && (int) $r['starts_at'] > time() - 7200); ?>
            <div class="card" id="room-<?= (int) $r['id'] ?>" style="display:flex;flex-direction:column;gap:10px">
                <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
                    <?php if ($inCall): ?><span class="badge badge-live">🔴 Live · <?= $inCall ?> im Call</span><?php endif; ?>
                    <span class="badge <?= $r['kind'] === 'offer' ? 'badge-teacher' : 'badge-admin' ?>"><?= $r['kind'] === 'offer' ? 'Biete Hilfe' : 'Suche Hilfe' ?></span>
                    <span class="badge"><?= e($r['subject']) ?></span>
                </div>
                <h3 style="margin:0"><?= e($r['title']) ?></h3>
                <?php if (!empty($r['description'])): ?><p><?= rich_text(str_cut($r['description'], 220)) ?></p><?php endif; ?>
                <p class="small" style="color:var(--text)"><?= icon('calendar', 'inline') ?>
                    <?= $r['starts_at'] === null ? 'Jederzeit' : e(day_label((int) $r['starts_at']) . ', ' . date('H:i', (int) $r['starts_at']) . ' Uhr') ?></p>
                <a href="<?= e(profile_url($r)) ?>" style="display:flex;gap:8px;align-items:center;font-size:13px"><?= avatar($r, 'sm') ?> <?= e($r['display_name']) ?> <?= role_badge($r) ?></a>
                <div style="display:flex;gap:8px;margin-top:auto">
                    <a class="btn btn-sm <?= $live ? '' : 'btn-secondary' ?>" style="flex:1" href="<?= e(url('/home/app/lernhilfe/call/', ['id' => $r['id']])) ?>"><?= icon('video') ?> <?= $inCall ? 'Dazukommen' : ($live ? 'Call starten' : 'Raum öffnen') ?></a>
                    <?php if ((int) $r['user_id'] === $meId || is_admin($me)): ?>
                        <form method="post" data-confirm="Lernraum löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                            <button class="btn btn-sm btn-danger" aria-label="Löschen"><?= icon('trash') ?></button></form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel" id="new" style="margin-top:20px">
    <h2>Neuer Lernraum</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <?= course_select_field($me) ?>
        <div class="segmented">
            <label><input type="radio" name="kind" value="offer" checked><span>🙋 Ich biete Hilfe</span></label>
            <label><input type="radio" name="kind" value="request"><span>❓ Ich suche Hilfe</span></label>
        </div>
        <div class="field"><label for="title">Titel</label><input type="text" id="title" name="title" maxlength="160" required placeholder="z. B. Lerngruppe Elektrotechnik-Schularbeit"></div>
        <div class="form-row">
            <div class="field"><label for="subject">Fach</label><input type="text" id="subject" name="subject" maxlength="64" list="subjects" required></div>
            <div class="field"><label for="starts_at">Wann? <span class="muted">(leer = jederzeit)</span></label><input type="datetime-local" id="starts_at" name="starts_at"></div>
        </div>
        <div class="field"><label for="description">Beschreibung</label><textarea id="description" name="description" maxlength="1000" rows="3" placeholder="Was wollt ihr lernen? Was sollen Teilnehmende mitbringen?"></textarea></div>
        <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
        <p class="muted small">Der Videocall läuft direkt in CONNEX – verschlüsselt zwischen euren Geräten, bis zu 6 Personen. Nach dem Call verschwindet der Raum automatisch.</p>
        <button class="btn"><?= icon('video') ?> Raum erstellen</button>
    </form>
</div>
<style>.icon.inline{display:inline;width:14px;height:14px;vertical-align:-2px}</style>
<?php layout_end();
