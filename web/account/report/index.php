<?php
/**
 * "Melden": report a post, comment, Brett entry, material or chat message to the admins.
 *   ?k=post|comment|board|material|msg_d|msg_g&id=ID&back=/path
 * Admins handle reports under Administration → Meldungen.
 */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$me = require_login();
$kind = isset(REPORT_KINDS[input('k')]) ? input('k') : '';
$id = input_int('id');
$back = input('back', '/home/');
if (!is_local_path($back)) {
    $back = '/home/';
}
$item = $kind !== '' ? report_item($kind, $id) : null;
if (!$item || !report_can_see($kind, $item, $me)) {
    flash('error', 'Diesen Inhalt gibt es nicht mehr.');
    redirect($back);
}
if (report_author($kind, $item) === (int) $me['id']) {
    flash('error', 'Eigene Inhalte kannst du selbst löschen.');
    redirect($back);
}

const REPORT_REASONS = [
    'beleidigung' => 'Beleidigung oder Mobbing',
    'unangemessen' => 'Unangemessener Inhalt',
    'spam' => 'Spam oder Werbung',
    'privat' => 'Private Daten / Fotos von anderen',
    'sonstiges' => 'Sonstiges',
];

if (is_post()) {
    $reason = isset(REPORT_REASONS[input('reason')]) ? REPORT_REASONS[input('reason')] : REPORT_REASONS['sonstiges'];
    $note = str_cut(input('note'), 200);
    if (rate_limited('report', 30, 3600)) {
        flash('error', 'Du hast gerade sehr viel gemeldet. Bitte versuch es später noch einmal.');
    } elseif (q_val("SELECT 1 FROM reports WHERE kind = ? AND item_id = ? AND reporter_id = ? AND status = 'open'", [$kind, $id, $me['id']])) {
        flash('success', 'Du hast das schon gemeldet – die Admins schauen es sich an.');
    } else {
        q_exec('INSERT INTO reports (kind, item_id, reporter_id, reason, created_at) VALUES (?, ?, ?, ?, ?)',
            [$kind, $id, $me['id'], $reason . ($note !== '' ? ': ' . $note : ''), time()]);
        live_scope(array_map(fn($r) => (int) $r['id'], q_all("SELECT id FROM users WHERE role = 'admin' AND banned = 0")));
        admins_notify('🚩 Neue Meldung', REPORT_KINDS[$kind][0] . ': ' . $reason . ' – „' . str_cut(report_preview($kind, $item), 60) . '“', url('/home/app/admin/overview/', ['tab' => 'reports']));
        flash('success', 'Danke! Die Meldung ist bei den Admins. Wer etwas gemeldet hat, sehen nur sie.');
    }
    redirect($back);
}

layout_start('Melden', ['narrow' => true, 'back' => $back, 'live' => false]);
?>
<div class="page-head"><div><h1>Melden</h1><p><?= e(REPORT_KINDS[$kind][0]) ?></p></div></div>
<div class="panel">
    <blockquote class="report-quote"><?= e(report_preview($kind, $item)) ?></blockquote>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <input type="hidden" name="k" value="<?= e($kind) ?>"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
        <div class="field">
            <label for="reason">Warum?</label>
            <select id="reason" name="reason">
                <?php foreach (REPORT_REASONS as $k => $label): ?><option value="<?= e($k) ?>"><?= e($label) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="field">
            <label for="note">Anmerkung <span class="muted">(optional)</span></label>
            <input type="text" id="note" name="note" maxlength="200">
        </div>
        <p class="hint">Die Meldung geht nur an die Admins von CONNEX. Die gemeldete Person erfährt nicht, wer gemeldet hat.</p>
        <div style="display:flex;gap:8px"><button class="btn">Melden</button><a class="btn btn-secondary" href="<?= e($back) ?>">Abbrechen</a></div>
    </form>
</div>
<?php layout_end();
