<?php
/** Admin: users, feedback inbox and content moderation. */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();
$meId = (int) $me['id'];
$tab = in_array(input('tab'), ['users', 'feedback', 'posts'], true) ? input('tab') : 'users';
$resetLink = null;

if (is_post()) {
    $do = input('do');
    $target = q_one('SELECT * FROM users WHERE id = ?', [input_int('user')]);

    if ($target && (int) $target['id'] !== $meId) {
        if ($do === 'role' && isset(ROLE_LABELS[input('role')])) {
            q_exec('UPDATE users SET role = ? WHERE id = ?', [input('role'), $target['id']]);
            chat_sync_class(['role' => input('role')] + $target);   // in or out of the teachers' group right away
            flash('success', $target['display_name'] . ' ist jetzt ' . ROLE_LABELS[input('role')] . '.');
        } elseif ($do === 'ms_unlink') {
            q_exec('UPDATE users SET ms_id = NULL WHERE id = ?', [$target['id']]);
            flash('success', 'Microsoft-Verbindung von ' . $target['display_name'] . ' getrennt. Beim nächsten Microsoft-Login kann ein Konto neu verbunden werden.');
        } elseif ($do === 'reset_2fa') {
            q_exec('UPDATE users SET totp_secret = NULL, totp_recovery = NULL, totp_last = NULL WHERE id = ?', [$target['id']]);
            flash('success', 'Zwei-Faktor-Anmeldung von ' . $target['display_name'] . ' zurückgesetzt – die Anmeldung geht jetzt wieder nur mit Passwort.');
        } elseif ($do === 'ban') {
            $ban = (int) $target['banned'] === 1 ? 0 : 1;
            q_exec('UPDATE users SET banned = ? WHERE id = ?', [$ban, $target['id']]);
            flash('success', $target['display_name'] . ($ban ? ' wurde gesperrt.' : ' wurde entsperrt.'));
        } elseif ($do === 'delete_user') {
            delete_user_files((int) $target['id']);
            q_exec('DELETE FROM users WHERE id = ?', [$target['id']]);
            flash('success', 'Konto von ' . $target['display_name'] . ' gelöscht.');
        }
    }
    if ($target && $do === 'edit_user') {
        $name = input('display_name');
        $username = strtolower(input('username'));
        $email = strtolower(input('email'));
        $class = school_classes() ? picked_class(input('class_name'), (string) $target['class_name']) : strtoupper(input('class_name'));
        $err = null;
        if (str_len($name) < 2 || str_len($name) > 64) {
            $err = 'Der Name muss 2–64 Zeichen lang sein.';
        } elseif (!valid_username($username)) {
            $err = 'Der Benutzername muss 3–24 Zeichen lang sein (nur a–z, 0–9, Punkt, Bindestrich, Unterstrich).';
        } elseif (q_val('SELECT id FROM users WHERE username = ? AND id != ?', [$username, $target['id']])) {
            $err = 'Dieser Benutzername ist schon vergeben.';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $err = 'Die E-Mail-Adresse ist ungültig.';
        } elseif ($email !== '' && q_val('SELECT id FROM users WHERE email = ? AND id != ?', [$email, $target['id']])) {
            $err = 'Diese E-Mail-Adresse wird schon verwendet.';
        } elseif ($class === null) {
            $err = 'Bitte eine Klasse aus der Liste wählen.';
        } elseif (str_len($class) > 32) {
            $err = 'Die Klasse darf höchstens 32 Zeichen haben.';
        }
        if ($err) {
            flash('error', $err);
            redirect(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => input('q'), 'edit' => $target['id']]));
        }
        q_exec('UPDATE users SET display_name = ?, username = ?, email = ?, class_name = ? WHERE id = ?',
            [$name, $username, $email === '' ? null : $email, $class, $target['id']]);
        chat_sync_class(['class_name' => $class] + $target);   // class group follows the new class right away
        flash('success', 'Daten von ' . $name . ' gespeichert.');
    }
    if ($target && $do === 'reset') {
        $resetLink = [$target, create_reset_link((int) $target['id'])];
    }
    if ($do === 'feedback_status') {
        q_exec('UPDATE feedback SET status = ? WHERE id = ?', [input('status') === 'done' ? 'done' : 'open', input_int('id')]);
    }
    if ($do === 'feedback_delete') {
        q_exec('DELETE FROM feedback WHERE id = ?', [input_int('id')]);
    }
    if ($resetLink === null) {
        redirect(url('/home/app/admin/overview/', ['tab' => $tab, 'q' => input('q')]));
    }
}

layout_start('Benutzer & Moderation', ['active' => 'apps', 'back' => url('/home/app/admin/')]);
?>
<div class="page-head"><div><h1>Benutzer &amp; Moderation</h1></div></div>

<?php if ($resetLink): [$u, $link] = $resetLink; ?>
    <div class="alert alert-success">
        Link zum Zurücksetzen für <strong><?= e($u['display_name']) ?></strong> (1 Stunde gültig, einmalig). Gib ihn nur der Person selbst:<br>
        <code class="copy"><?= e($link) ?></code>
    </div>
<?php endif; ?>

<div class="chips">
    <a class="chip <?= $tab === 'users' ? 'active' : '' ?>" href="?tab=users">Benutzer</a>
    <a class="chip <?= $tab === 'feedback' ? 'active' : '' ?>" href="?tab=feedback">Feedback (<?= (int) q_val("SELECT COUNT(*) FROM feedback WHERE status = 'open'") ?>)</a>
    <a class="chip <?= $tab === 'posts' ? 'active' : '' ?>" href="?tab=posts">Neueste Beiträge</a>
</div>

<?php if ($tab === 'users'):
    $q = input('q');
    $users = $q !== ''
        ? q_all("SELECT * FROM users WHERE username LIKE ? ESCAPE '!' OR display_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR class_name LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 100", array_fill(0, 4, like_pattern($q)))
        : q_all('SELECT * FROM users ORDER BY id DESC LIMIT 100'); ?>
    <?php $edit = input_int('edit') ? q_one('SELECT * FROM users WHERE id = ?', [input_int('edit')]) : null; ?>
    <?php if ($edit): ?>
        <form method="post" class="panel form" id="edit-user">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="edit_user"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>"><input type="hidden" name="q" value="<?= e($q) ?>">
            <h2 style="display:flex;gap:8px;align-items:center"><?= avatar($edit, 'sm') ?> <?= e($edit['display_name']) ?> bearbeiten</h2>
            <div class="form-row">
                <div class="field"><label for="eu-name">Name</label><input type="text" id="eu-name" name="display_name" value="<?= e($edit['display_name']) ?>" maxlength="64" required></div>
                <div class="field"><label for="eu-username">Benutzername</label><input type="text" id="eu-username" name="username" value="<?= e($edit['username']) ?>" maxlength="24" pattern="[a-z0-9._\-]{3,24}" autocapitalize="none" required></div>
            </div>
            <div class="form-row">
                <div class="field"><label for="eu-class">Klasse</label>
                    <?php if (school_classes()): ?><?= class_select('class_name', $edit['class_name'] !== '' ? $edit['class_name'] : CLASS_NONE, 'eu-class') ?>
                    <?php else: ?><input type="text" id="eu-class" name="class_name" value="<?= e($edit['class_name']) ?>" maxlength="32"><?php endif; ?></div>
                <div class="field"><label for="eu-email">E-Mail</label><input type="email" id="eu-email" name="email" value="<?= e((string) $edit['email']) ?>"></div>
            </div>
            <p class="hint">Die Rolle änderst du direkt in der Tabelle, das Passwort über den Schlüssel (Link zum Zurücksetzen).</p>
            <?php if (totp_enabled($edit) && (int) $edit['id'] !== $meId): ?>
                <p class="hint">Zwei-Faktor-Anmeldung ist eingeschaltet. Handy verloren und keine Wiederherstellungscodes mehr?
                    <button class="btn btn-sm btn-ghost" form="reset-2fa" data-confirm="Zwei-Faktor-Anmeldung von <?= e($edit['display_name']) ?> zurücksetzen? Danach reicht wieder das Passwort.">Zurücksetzen</button></p>
            <?php endif; ?>
            <?php if (!empty($edit['ms_id']) && (int) $edit['id'] !== $meId): ?>
                <p class="hint">Mit einem Microsoft-Konto verbunden. Falsches Konto verbunden?
                    <button class="btn btn-sm btn-ghost" form="ms-unlink" data-confirm="Microsoft-Verbindung von <?= e($edit['display_name']) ?> trennen?">Trennen</button></p>
            <?php endif; ?>
            <div style="display:flex;gap:8px"><button class="btn"><?= icon('check') ?> Speichern</button><a class="btn btn-secondary" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => $q])) ?>">Abbrechen</a></div>
        </form>
    <?php endif; ?>
    <?php if ($edit && !empty($edit['ms_id']) && (int) $edit['id'] !== $meId): ?>
        <form method="post" id="ms-unlink" hidden><?= csrf_field() ?><input type="hidden" name="do" value="ms_unlink"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>"></form>
    <?php endif; ?>
    <?php if ($edit && totp_enabled($edit) && (int) $edit['id'] !== $meId): ?>
        <form method="post" id="reset-2fa" hidden><?= csrf_field() ?><input type="hidden" name="do" value="reset_2fa"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>"></form>
    <?php endif; ?>
    <form class="search-bar" method="get"><input type="hidden" name="tab" value="users"><input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, Benutzername, E-Mail, Klasse"><button class="btn" aria-label="Suchen"><?= icon('search') ?></button></form>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Person</th><th class="hide-mobile">Klasse</th><th class="hide-mobile">Zuletzt aktiv</th><th>Rolle</th><th>Aktionen</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $self = (int) $u['id'] === $meId; ?>
                <tr<?= (int) $u['banned'] ? ' style="opacity:.55"' : '' ?>>
                    <td><a href="<?= e(profile_url($u)) ?>" style="display:flex;gap:8px;align-items:center"><?= avatar($u, 'sm') ?><span><strong><?= e($u['display_name']) ?></strong><br><span class="muted small">@<?= e($u['username']) ?><?= (int) $u['banned'] ? ' · gesperrt' : '' ?></span></span></a></td>
                    <td class="hide-mobile"><?= e($u['class_name']) ?></td>
                    <td class="hide-mobile small muted"><?= $u['last_seen'] ? e(time_ago((int) $u['last_seen'])) : '–' ?></td>
                    <td>
                        <?php if ($self): ?><?= role_badge($u) ?: e(ROLE_LABELS[$u['role']]) ?> <span class="muted small">(du)</span>
                        <?php else: ?>
                            <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="role"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                                <select name="role" data-autosubmit-select aria-label="Rolle">
                                    <?php foreach (ROLE_LABELS as $k => $label): ?><option value="<?= $k ?>" <?= $u['role'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                                </select><noscript><button class="btn btn-sm">OK</button></noscript>
                            </form>
                        <?php endif; ?>
                    </td>
                    <td style="white-space:nowrap">
                        <a class="icon-btn" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => $q, 'edit' => $u['id']])) ?>#edit-user" title="Bearbeiten" aria-label="Bearbeiten"><?= icon('edit') ?></a>
                        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                            <button class="icon-btn" title="Passwort-Link erstellen" aria-label="Passwort-Link erstellen"><?= icon('key') ?></button></form>
                        <?php if (!$self): ?>
                            <form method="post" class="inline-form" data-confirm="<?= (int) $u['banned'] ? 'Entsperren?' : 'Konto sperren?' ?>"><?= csrf_field() ?><input type="hidden" name="do" value="ban"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                                <button class="icon-btn" title="<?= (int) $u['banned'] ? 'Entsperren' : 'Sperren' ?>" aria-label="<?= (int) $u['banned'] ? 'Entsperren' : 'Sperren' ?>"><?= icon((int) $u['banned'] ? 'check' : 'x') ?></button></form>
                            <form method="post" class="inline-form" data-confirm="Konto von <?= e($u['display_name']) ?> mit allen Inhalten endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete_user"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                                <button class="icon-btn" title="Löschen" aria-label="Löschen" style="color:var(--danger)"><?= icon('trash') ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'feedback'):
    $items = q_all('SELECT f.*, u.username, u.display_name FROM feedback f LEFT JOIN users u ON u.id = f.user_id ORDER BY CASE WHEN f.status = \'open\' THEN 0 ELSE 1 END, f.id DESC LIMIT 200');
    $cats = ['idea' => '💡 Idee', 'bug' => '🐞 Fehler', 'report' => '🚩 Meldung', 'other' => '💬 Sonstiges']; ?>
    <?php if (!$items): ?><?= empty_state('feedback', 'Kein Feedback', 'Noch ist alles ruhig.') ?><?php endif; ?>
    <?php foreach ($items as $f): ?>
        <div class="panel"<?= $f['status'] === 'done' ? ' style="opacity:.6"' : '' ?>>
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
                <span><span class="badge"><?= e($cats[$f['category']] ?? $f['category']) ?></span>
                    <span class="small muted"><?= $f['username'] ? 'von <a class="text-link" href="' . e(url('/home/app/mylbs/profile/', ['u' => $f['username']])) . '">' . e($f['display_name']) . '</a>' : 'anonym' ?><?= $f['contact'] ? ' · Kontakt: ' . e($f['contact']) : '' ?> · <?= e(time_ago((int) $f['created_at'])) ?></span></span>
                <span>
                    <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="feedback_status"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="status" value="<?= $f['status'] === 'open' ? 'done' : 'open' ?>"><input type="hidden" name="tab" value="feedback">
                        <button class="btn btn-sm btn-secondary"><?= $f['status'] === 'open' ? 'Erledigt' : 'Wieder öffnen' ?></button></form>
                    <form method="post" class="inline-form" data-confirm="Feedback löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="feedback_delete"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="tab" value="feedback">
                        <button class="icon-btn" aria-label="Löschen"><?= icon('trash') ?></button></form>
                </span>
            </div>
            <p class="post-body"><?= rich_text($f['message']) ?></p>
        </div>
    <?php endforeach; ?>

<?php else:
    $posts = fetch_posts('1=1', [], 30); ?>
    <p class="muted small" style="margin-bottom:12px">Als Admin kannst du jeden Beitrag und Kommentar über das Papierkorb-Symbol löschen.</p>
    <?php foreach ($posts as $p) { echo render_post($p, false, '/home/app/admin/overview/?tab=posts'); } ?>
    <?php if (!$posts): ?><?= empty_state('comment', 'Keine Beiträge') ?><?php endif; ?>
<?php endif; ?>
<?php layout_end();
