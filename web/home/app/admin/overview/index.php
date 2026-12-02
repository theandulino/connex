<?php
/** Admin: users, feedback inbox and content moderation. */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_admin();
$meId = (int) $me['id'];
$tab = in_array(input('tab'), ['users', 'reports', 'feedback', 'posts', 'log'], true) ? input('tab') : 'users';
$resetLink = null;

if (is_post()) {
    $do = input('do');
    $target = q_one('SELECT * FROM users WHERE id = ?', [input_int('user')]);

    if ($target && (int) $target['id'] !== $meId) {
        if ($do === 'role' && isset(ROLE_LABELS[input('role')])) {
            q_exec('UPDATE users SET role = ? WHERE id = ?', [input('role'), $target['id']]);
            chat_sync_class(['role' => input('role')] + $target);   // in or out of the teachers' group right away
            admin_log('role', (int) $target['id'], $target['username'] . ' → ' . ROLE_LABELS[input('role')]);
            flash('success', $target['display_name'] . ' ist jetzt ' . ROLE_LABELS[input('role')] . '.');
        } elseif ($do === 'ms_unlink') {
            q_exec('UPDATE users SET ms_id = NULL WHERE id = ?', [$target['id']]);
            admin_log('ms_unlink', (int) $target['id'], $target['username']);
            flash('success', 'Microsoft-Verbindung von ' . $target['display_name'] . ' getrennt. Beim nächsten Microsoft-Login kann ein Konto neu verbunden werden.');
        } elseif ($do === 'reset_2fa') {
            q_exec('UPDATE users SET totp_secret = NULL, totp_recovery = NULL, totp_last = NULL WHERE id = ?', [$target['id']]);
            admin_log('reset_2fa', (int) $target['id'], $target['username']);
            flash('success', 'Zwei-Faktor-Anmeldung von ' . $target['display_name'] . ' zurückgesetzt – die Anmeldung geht jetzt wieder nur mit Passwort.');
        } elseif ($do === 'unban') {
            q_exec('UPDATE users SET banned = 0, banned_until = NULL WHERE id = ?', [$target['id']]);
            admin_log('unban', (int) $target['id'], $target['username']);
            flash('success', $target['display_name'] . ' wurde entsperrt.');
        } elseif ($do === 'sanction') {
            // Warn or ban with a reason the person sees (popup / login page).
            $kind = input('kind') === 'ban' ? 'ban' : 'warn';
            $ref = null;
            if (isset(REPORT_KINDS[input('rk')]) && ($item = report_item(input('rk'), input_int('rid'))) && report_author(input('rk'), $item) === (int) $target['id']) {
                $ref = [input('rk'), $item];
            }
            $days = array_key_exists(input_int('days'), BAN_DAYS) ? input_int('days') : 0;
            sanction_add($target, $kind, input('reason'), input('message'), $ref, $days);
            if ($ref && input('remove') === '1') {
                report_delete_item($ref[0], $ref[1]);
                admin_log('delete_content', (int) $target['id'], REPORT_KINDS[$ref[0]][0] . ': ' . report_preview($ref[0], $ref[1]));
            }
            if ($ref) {   // the report about it is handled with this
                q_exec("UPDATE reports SET status = 'done', handled_by = ?, handled_at = ? WHERE kind = ? AND item_id = ? AND status = 'open'", [$meId, time(), $ref[0], $ref[1]['id']]);
            }
            flash('success', $target['display_name'] . ($kind === 'ban' ? ' wurde gesperrt (' . BAN_DAYS[$days] . ').' : ' wurde verwarnt – sie/er sieht es beim nächsten Öffnen der App.'));
            redirect(url('/home/app/admin/overview/', $ref ? ['tab' => 'reports'] : ['tab' => 'users', 'edit' => $target['id']]) . ($ref ? '' : '#edit-user'));
        } elseif ($do === 'delete_user') {
            delete_user_files((int) $target['id']);
            q_exec('DELETE FROM users WHERE id = ?', [$target['id']]);
            admin_log('delete_user', (int) $target['id'], $target['username'] . ' (' . $target['display_name'] . ')');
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
        $changes = [];
        foreach (['display_name' => $name, 'username' => $username, 'email' => $email === '' ? null : $email, 'class_name' => $class] as $k => $v) {
            if ((string) $target[$k] !== (string) $v) {
                $changes[] = "$k: " . ($target[$k] ?? '–') . ' → ' . ($v ?? '–');
            }
        }
        admin_log('edit_user', (int) $target['id'], $target['username'] . ($changes ? ' · ' . implode(', ', $changes) : ''));
        flash('success', 'Daten von ' . $name . ' gespeichert.');
    }
    if ($target && $do === 'reset') {
        $resetLink = [$target, create_reset_link((int) $target['id'])];
        admin_log('reset_link', (int) $target['id'], $target['username']);
    }
    if ($do === 'bulk') {
        $ids = array_values(array_diff(array_map('intval', (array) ($_POST['ids'] ?? [])), [$meId]));   // never yourself
        $act = input('bulk_action');
        $targets = $ids ? q_all('SELECT * FROM users WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids) : [];
        $done = 0;
        if (!$targets) {
            flash('error', 'Bitte zuerst Personen auswählen (du selbst bist ausgenommen).');
        } elseif (preg_match('/^role:(user|teacher|admin)$/', $act, $m)) {
            foreach ($targets as $t) {
                $done += q_exec('UPDATE users SET role = ? WHERE id = ?', [$m[1], $t['id']]);
                chat_sync_class(['role' => $m[1]] + $t);
            }
            $label = 'Rolle → ' . ROLE_LABELS[$m[1]];
        } elseif (str_starts_with($act, 'class:')) {
            $class = picked_class(substr($act, 6));
            if ($class === null) {
                flash('error', 'Diese Klasse steht nicht in der Klassenliste.');
                redirect(url('/home/app/admin/overview/', ['tab' => 'users']));
            }
            foreach ($targets as $t) {
                $done += q_exec('UPDATE users SET class_name = ? WHERE id = ?', [$class, $t['id']]);
                chat_sync_class(['class_name' => $class] + $t);
            }
            $label = 'Klasse → ' . ($class !== '' ? $class : 'keine');
        } elseif ($act === 'ban' || $act === 'unban') {
            foreach ($targets as $t) {
                if ($act === 'ban') {
                    sanction_add($t, 'ban', 'other', '');
                    $done++;
                } else {
                    $done += q_exec('UPDATE users SET banned = 0, banned_until = NULL WHERE id = ?', [$t['id']]);
                }
            }
            $label = $act === 'ban' ? 'gesperrt' : 'entsperrt';
        } elseif ($act === 'delete') {
            foreach ($targets as $t) {
                delete_user_files((int) $t['id']);
                $done += q_exec('DELETE FROM users WHERE id = ?', [$t['id']]);
            }
            $label = 'gelöscht';
        }
        if (isset($label)) {
            admin_log('bulk', null, $label . ': ' . implode(', ', array_map(fn($t) => $t['username'], $targets)));
            flash('success', count($targets) . ' Personen: ' . $label . '.');
        }
        redirect(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => input('q'), 'course' => input('course')]));
    }
    if ($do === 'report_done' || $do === 'report_delete') {
        $r = q_one('SELECT * FROM reports WHERE id = ?', [input_int('id')]);
        if ($r) {
            $item = report_item($r['kind'], (int) $r['item_id']);
            if ($do === 'report_delete' && $item) {
                report_delete_item($r['kind'], $item);
                admin_log('delete_content', report_author($r['kind'], $item), REPORT_KINDS[$r['kind']][0] . ': ' . report_preview($r['kind'], $item));
            }
            // all open reports about the same thing are handled together
            q_exec("UPDATE reports SET status = 'done', handled_by = ?, handled_at = ? WHERE kind = ? AND item_id = ? AND status = 'open'", [$meId, time(), $r['kind'], $r['item_id']]);
            admin_log('report', null, REPORT_KINDS[$r['kind']][0] . ' #' . $r['item_id'] . ($do === 'report_delete' ? ' – entfernt' : ' – ignoriert'));
            flash('success', $do === 'report_delete' ? 'Inhalt entfernt.' : 'Meldung erledigt.');
        }
        redirect(url('/home/app/admin/overview/', ['tab' => 'reports']));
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
    <a class="chip <?= $tab === 'reports' ? 'active' : '' ?>" href="?tab=reports">Meldungen (<?= reports_open_count() ?>)</a>
    <a class="chip <?= $tab === 'feedback' ? 'active' : '' ?>" href="?tab=feedback">Feedback (<?= (int) q_val("SELECT COUNT(*) FROM feedback WHERE status = 'open'") ?>)</a>
    <a class="chip <?= $tab === 'posts' ? 'active' : '' ?>" href="?tab=posts">Neueste Beiträge</a>
    <a class="chip <?= $tab === 'log' ? 'active' : '' ?>" href="?tab=log">Protokoll</a>
</div>

<?php if ($tab === 'users'):
    $q = input('q');
    $courseFilter = input('course');   // '' all, 'none' without Lehrgang, 'staff' teachers/admins, or a course id
    $users = $q !== ''
        ? q_all("SELECT * FROM users WHERE username LIKE ? ESCAPE '!' OR display_name LIKE ? ESCAPE '!' OR email LIKE ? ESCAPE '!' OR class_name LIKE ? ESCAPE '!' ORDER BY id DESC LIMIT 500", array_fill(0, 4, like_pattern($q)))
        : q_all('SELECT * FROM users ORDER BY id DESC LIMIT 500');
    if ($courseFilter !== '') {
        $users = array_values(array_filter($users, fn($u) => match ($courseFilter) {
            'staff' => $u['role'] !== 'user',
            'none' => $u['role'] === 'user' && user_course($u) === COURSE_NONE,
            default => $u['role'] === 'user' && user_course($u) === (int) $courseFilter,
        }));
    }
    $bulkClasses = school_classes(); ?>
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
        <?php if ((int) $edit['id'] !== $meId):
            // Warn / ban: from a report (?rk=post&rid=12&kind=ban) the reported thing is attached and shown to the person.
            $sRef = isset(REPORT_KINDS[input('rk')]) ? report_item(input('rk'), input_int('rid')) : null;
            $sRef = $sRef && report_author(input('rk'), $sRef) === (int) $edit['id'] ? $sRef : null;
            $sKind = input('kind') === 'ban' ? 'ban' : 'warn';
            $history = q_all('SELECT s.*, a.display_name AS admin_name FROM sanctions s LEFT JOIN users a ON a.id = s.admin_id WHERE s.user_id = ? ORDER BY s.id DESC LIMIT 20', [$edit['id']]); ?>
        <form method="post" class="panel form" id="sanction">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="sanction"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>">
            <h2>Verwarnen oder sperren</h2>
            <?php if ($sRef): ?>
                <input type="hidden" name="rk" value="<?= e(input('rk')) ?>"><input type="hidden" name="rid" value="<?= (int) $sRef['id'] ?>">
                <?php [$refLabel, $refExcerpt] = sanction_ref_info(input('rk'), $sRef); ?>
                <p class="small">Betrifft: <?= e($refLabel) ?></p>
                <blockquote class="report-quote"><?= e($refExcerpt) ?></blockquote>
            <?php endif; ?>
            <div class="segmented">
                <label><input type="radio" name="kind" value="warn"<?= $sKind === 'warn' ? ' checked' : '' ?>><span>⚠️ Verwarnen</span></label>
                <label><input type="radio" name="kind" value="ban"<?= $sKind === 'ban' ? ' checked' : '' ?>><span>⛔ Sperren</span></label>
            </div>
            <div class="form-row">
                <div class="field"><label for="s-reason">Grund</label><select id="s-reason" name="reason">
                    <?php foreach (SANCTION_REASONS as $k => $label): ?><option value="<?= e($k) ?>"<?= $k === sanction_reason_for($sRef ? input('rk') : '') ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select></div>
                <div class="field"><label for="s-days">Sperre (nur beim Sperren)</label><select id="s-days" name="days">
                    <?php foreach (BAN_DAYS as $d => $label): ?><option value="<?= $d ?>"<?= $d === 7 ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select></div>
            </div>
            <div class="field"><label for="s-msg">Nachricht an <?= e($edit['display_name']) ?> <span class="muted">(optional)</span></label>
                <textarea id="s-msg" name="message" rows="2" maxlength="490" placeholder="z. B. Bitte achte auf einen freundlichen Ton im Klassenchat."></textarea></div>
            <?php if ($sRef && !in_array(input('rk'), ['user'], true)): ?>
                <label class="check"><input type="checkbox" name="remove" value="1" checked> <span>Gemeldeten Inhalt gleichzeitig entfernen</span></label>
            <?php endif; ?>
            <p class="hint">Eine Verwarnung sieht die Person als Hinweis, sobald sie CONNEX öffnet – mit Grund<?= $sRef ? ', dem betroffenen Inhalt' : '' ?> und deiner Nachricht. Bei einer Sperre wird sie abgemeldet und sieht den Grund beim Anmelden.</p>
            <button class="btn btn-danger" data-confirm="Wirklich ausführen?">Ausführen</button>
        </form>
        <?php if ($history): ?>
            <div class="panel sanction-history">
                <h2>Verwarnungen &amp; Sperren</h2>
                <?php foreach ($history as $h): ?>
                    <div class="sanction-item">
                        <strong><?= $h['kind'] === 'ban' ? '⛔ Gesperrt' : '⚠️ Verwarnt' ?></strong> · <?= e(SANCTION_REASONS[$h['reason']] ?? $h['reason']) ?>
                        <span class="muted small"> · <?= e(date('d.m.Y H:i', (int) $h['created_at'])) ?><?= $h['admin_name'] ? ' · von ' . e($h['admin_name']) : '' ?><?= $h['kind'] === 'ban' ? ' · ' . ($h['until_at'] ? 'bis ' . e(date('d.m.Y H:i', (int) $h['until_at'])) : 'dauerhaft') : ($h['seen_at'] ? ' · gelesen' : ' · noch nicht gelesen') ?></span>
                        <?php if ($h['ref_label'] !== ''): ?><div class="small"><?= e($h['ref_label']) ?></div><?php endif; ?>
                        <?php if ($h['ref_excerpt'] !== ''): ?><blockquote class="report-quote"><?= e($h['ref_excerpt']) ?></blockquote><?php endif; ?>
                        <?php if ($h['message'] !== ''): ?><p class="small"><?= e($h['message']) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($edit && !empty($edit['ms_id']) && (int) $edit['id'] !== $meId): ?>
        <form method="post" id="ms-unlink" hidden><?= csrf_field() ?><input type="hidden" name="do" value="ms_unlink"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>"></form>
    <?php endif; ?>
    <?php if ($edit && totp_enabled($edit) && (int) $edit['id'] !== $meId): ?>
        <form method="post" id="reset-2fa" hidden><?= csrf_field() ?><input type="hidden" name="do" value="reset_2fa"><input type="hidden" name="user" value="<?= (int) $edit['id'] ?>"></form>
    <?php endif; ?>
    <form class="search-bar" method="get"><input type="hidden" name="tab" value="users">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Name, Benutzername, E-Mail, Klasse">
        <select name="course" aria-label="Lehrgang" style="width:auto" data-autosubmit-select>
            <option value="">Alle</option>
            <?php foreach (courses() as $c): ?><option value="<?= $c['id'] ?>"<?= $courseFilter === (string) $c['id'] ? ' selected' : '' ?>><?= e($c['name']) ?></option><?php endforeach; ?>
            <option value="none"<?= $courseFilter === 'none' ? ' selected' : '' ?>>Ohne Lehrgang</option>
            <option value="staff"<?= $courseFilter === 'staff' ? ' selected' : '' ?>>Lehrkräfte &amp; Admins</option>
        </select>
        <button class="btn" aria-label="Suchen"><?= icon('search') ?></button></form>

    <form method="post" id="bulk" class="bulk-bar" data-confirm="Aktion für alle ausgewählten Personen ausführen?">
        <?= csrf_field() ?><input type="hidden" name="do" value="bulk"><input type="hidden" name="q" value="<?= e($q) ?>"><input type="hidden" name="course" value="<?= e($courseFilter) ?>">
        <label class="check" style="margin:0"><input type="checkbox" data-check-all="ids[]"> <span>Alle auswählen</span></label>
        <select name="bulk_action" aria-label="Aktion für die Auswahl" required>
            <option value="">Aktion für Auswahl …</option>
            <optgroup label="Rolle"><?php foreach (ROLE_LABELS as $k => $label): ?><option value="role:<?= $k ?>"><?= e($label) ?></option><?php endforeach; ?></optgroup>
            <?php if ($bulkClasses): ?><optgroup label="Klasse (bestimmt den Lehrgang)"><?php foreach ($bulkClasses as $c): ?><option value="class:<?= e($c) ?>"><?= e($c) ?><?= courses() && class_course($c) !== COURSE_NONE ? ' · ' . e(course_name(class_course($c))) : '' ?></option><?php endforeach; ?><option value="class:<?= CLASS_NONE ?>">Keine Klasse</option></optgroup><?php endif; ?>
            <optgroup label="Konto"><option value="ban">Sperren</option><option value="unban">Entsperren</option><option value="delete">Endgültig löschen</option></optgroup>
        </select>
        <button class="btn btn-sm">Ausführen</button>
        <span class="muted small"><?= count($users) ?> Personen</span>
    </form>
    <div class="table-wrap">
        <table>
            <thead><tr><th style="width:1%"></th><th>Person</th><th class="hide-mobile">Klasse</th><th class="hide-mobile">Lehrgang</th><th class="hide-mobile">Zuletzt aktiv</th><th>Rolle</th><th>Aktionen</th></tr></thead>
            <tbody>
            <?php foreach ($users as $u): $self = (int) $u['id'] === $meId; ?>
                <tr<?= (int) $u['banned'] ? ' style="opacity:.55"' : '' ?>>
                    <td><?php if (!$self): ?><input type="checkbox" name="ids[]" value="<?= (int) $u['id'] ?>" form="bulk" aria-label="<?= e($u['display_name']) ?> auswählen"><?php endif; ?></td>
                    <td><a href="<?= e(profile_url($u)) ?>" style="display:flex;gap:8px;align-items:center"><?= avatar($u, 'sm') ?><span><strong><?= e($u['display_name']) ?></strong><br><span class="muted small">@<?= e($u['username']) ?><?= (int) $u['banned'] ? ' · gesperrt' . ($u['banned_until'] ? ' bis ' . e(date('d.m.', (int) $u['banned_until'])) : '') : '' ?></span></span></a></td>
                    <td class="hide-mobile"><?= e($u['class_name']) ?></td>
                    <td class="hide-mobile small"><?= $u['role'] === 'user' ? e(course_name(user_course($u))) : '<span class="muted">alle</span>' ?></td>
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
                            <?php if ((int) $u['banned']): ?>
                                <form method="post" class="inline-form" data-confirm="<?= e($u['display_name']) ?> entsperren?"><?= csrf_field() ?><input type="hidden" name="do" value="unban"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                                    <button class="icon-btn" title="Entsperren" aria-label="Entsperren"><?= icon('check') ?></button></form>
                            <?php else: ?>
                                <a class="icon-btn" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => $q, 'edit' => $u['id']])) ?>#sanction" title="Verwarnen oder sperren" aria-label="Verwarnen oder sperren"><?= icon('bell') ?></a>
                            <?php endif; ?>
                            <form method="post" class="inline-form" data-confirm="Konto von <?= e($u['display_name']) ?> mit allen Inhalten endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete_user"><input type="hidden" name="user" value="<?= (int) $u['id'] ?>">
                                <button class="icon-btn" title="Löschen" aria-label="Löschen" style="color:var(--danger)"><?= icon('trash') ?></button></form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

<?php elseif ($tab === 'reports'):
    $reports = q_all("SELECT r.*, u.username, u.display_name, (SELECT COUNT(*) FROM reports r2 WHERE r2.kind = r.kind AND r2.item_id = r.item_id AND r2.status = 'open') AS times
        FROM reports r LEFT JOIN users u ON u.id = r.reporter_id
        WHERE r.status = 'open' OR r.created_at > ? ORDER BY CASE WHEN r.status = 'open' THEN 0 ELSE 1 END, r.id DESC LIMIT 200", [time() - 30 * 86400]);
    $seen = []; ?>
    <p class="muted small" style="margin-bottom:12px">Gemeldet von Mitgliedern über „melden“. Private Chats öffnest du hier nicht – du siehst nur die gemeldete Nachricht.</p>
    <?php if (!$reports): ?><?= empty_state('shield', 'Keine Meldungen', 'Alles ruhig.') ?><?php endif; ?>
    <?php foreach ($reports as $r):
        $key = $r['kind'] . ':' . $r['item_id'] . ':' . $r['status'];
        if ($r['status'] === 'open' && isset($seen[$key])) {
            continue;   // one card per reported thing
        }
        $seen[$key] = true;
        $item = report_item($r['kind'], (int) $r['item_id']);
        $author = $item ? q_one('SELECT username, display_name FROM users WHERE id = ?', [report_author($r['kind'], $item)]) : null;
        $link = $item ? report_link($r['kind'], $item) : ''; ?>
        <div class="panel"<?= $r['status'] !== 'open' ? ' style="opacity:.6"' : '' ?>>
            <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;margin-bottom:8px">
                <span><span class="badge"><?= e(REPORT_KINDS[$r['kind']][0] ?? $r['kind']) ?></span>
                    <span class="small muted"><?= e($r['reason']) ?> · <?= $r['reporter_id'] === null && str_starts_with((string) $r['reason'], 'Wortfilter') ? 'automatisch erkannt' : 'gemeldet von ' . ($r['username'] ? e($r['display_name']) : 'gelöschtem Konto') ?><?= (int) $r['times'] > 1 ? ' und ' . ((int) $r['times'] - 1) . ' weiteren' : '' ?> · <?= e(time_ago((int) $r['created_at'])) ?></span></span>
                <?php if ($r['status'] === 'open'): ?>
                    <span>
                        <?php if ($item): $authorId = report_author($r['kind'], $item); ?>
                            <a class="btn btn-sm btn-secondary" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'edit' => $authorId, 'rk' => $r['kind'], 'rid' => $r['item_id'], 'kind' => 'warn'])) ?>#sanction">⚠️ Verwarnen</a>
                            <a class="btn btn-sm btn-secondary" href="<?= e(url('/home/app/admin/overview/', ['tab' => 'users', 'edit' => $authorId, 'rk' => $r['kind'], 'rid' => $r['item_id'], 'kind' => 'ban'])) ?>#sanction">⛔ Sperren</a>
                        <?php endif; ?>
                        <?php if ($item && $r['kind'] !== 'user'): ?><form method="post" class="inline-form" data-confirm="Diesen Inhalt für alle entfernen?"><?= csrf_field() ?><input type="hidden" name="do" value="report_delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="tab" value="reports">
                            <button class="btn btn-sm btn-danger">Entfernen</button></form><?php endif; ?>
                        <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="report_done"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><input type="hidden" name="tab" value="reports">
                            <button class="btn btn-sm btn-secondary"><?= $item ? 'Ignorieren' : 'Erledigt' ?></button></form>
                    </span>
                <?php else: ?><span class="small muted">erledigt</span><?php endif; ?>
            </div>
            <?php if ($item): ?>
                <blockquote class="report-quote"><?= e(report_preview($r['kind'], $item)) ?></blockquote>
                <p class="small muted">von <?= $author ? '<a class="text-link" href="' . e(url('/home/app/admin/overview/', ['tab' => 'users', 'q' => $author['username']])) . '">' . e($author['display_name']) . ' (@' . e($author['username']) . ')</a>' : '–' ?>
                    <?= $link !== '' ? ' · <a class="text-link" href="' . e($link) . '">ansehen</a>' : '' ?></p>
            <?php else: ?>
                <p class="small muted">Der Inhalt wurde inzwischen gelöscht.</p>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

<?php elseif ($tab === 'log'):
    $entries = q_all('SELECT l.*, a.display_name AS admin_name, t.display_name AS target_name, t.username AS target_user FROM admin_log l
        LEFT JOIN users a ON a.id = l.admin_id LEFT JOIN users t ON t.id = l.target_id ORDER BY l.id DESC LIMIT 300'); ?>
    <p class="muted small" style="margin-bottom:12px">Was Admins in der Administration geändert haben (die letzten 300 Einträge, gespeichert für <?= ADMIN_LOG_KEEP_DAYS ?> Tage).</p>
    <?php if (!$entries): ?><?= empty_state('shield', 'Noch keine Einträge') ?><?php else: ?>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Wann</th><th>Wer</th><th>Was</th><th>Details</th></tr></thead>
            <tbody>
            <?php foreach ($entries as $l): ?>
                <tr>
                    <td class="small" style="white-space:nowrap"><?= e(date('d.m.Y H:i', (int) $l['created_at'])) ?></td>
                    <td class="small"><?= e($l['admin_name'] ?? '–') ?></td>
                    <td class="small"><strong><?= e(ADMIN_LOG_LABELS[$l['action']] ?? $l['action']) ?></strong><?= $l['target_name'] ? '<br><span class="muted">' . e($l['target_name']) . '</span>' : '' ?></td>
                    <td class="small muted"><?= e($l['detail']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>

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
