<?php
/**
 * Moderation: reports ("Melden" on posts, comments, Brett, materials and chat messages) and the
 * admin log (who changed what in the admin area).
 */
declare(strict_types=1);

/** kind => [label, table] */
const REPORT_KINDS = [
    'post' => ['Beitrag', 'posts'],
    'comment' => ['Kommentar', 'comments'],
    'board' => ['Schwarzes Brett', 'board_items'],
    'material' => ['Lernmaterial', 'materials'],
    'msg_d' => ['Chat-Nachricht', 'messages'],
    'msg_g' => ['Gruppen-Nachricht', 'group_messages'],
    'user' => ['Profil', 'users'],
];
const ADMIN_LOG_KEEP_DAYS = 365;

/** Notes an admin action: admin_log('ban', $userId, 'gesperrt'). */
function admin_log(string $action, ?int $targetId = null, string $detail = ''): void
{
    try {
        q_exec('INSERT INTO admin_log (admin_id, action, target_id, detail, created_at) VALUES (?, ?, ?, ?, ?)',
            [user_id() ?: null, $action, $targetId, str_cut($detail, 290), time()]);
        if (random_int(1, 100) === 1) {
            q_exec('DELETE FROM admin_log WHERE created_at < ?', [time() - ADMIN_LOG_KEEP_DAYS * 86400]);
        }
    } catch (Throwable) {
        // the log must never break an admin action
    }
}

const ADMIN_LOG_LABELS = [
    'role' => 'Rolle geändert',
    'ban' => 'Gesperrt',
    'unban' => 'Entsperrt',
    'delete_user' => 'Konto gelöscht',
    'edit_user' => 'Daten geändert',
    'reset_link' => 'Passwort-Link erstellt',
    'reset_2fa' => '2FA zurückgesetzt',
    'ms_unlink' => 'Microsoft getrennt',
    'bulk' => 'Mehrfach-Aktion',
    'settings' => 'Einstellungen',
    'android' => 'Android-App',
    'courses' => 'Lehrgänge',
    'report' => 'Meldung bearbeitet',
    'delete_content' => 'Inhalt gelöscht',
    'warn' => 'Verwarnt',
    'export' => 'Benutzerliste exportiert',
];

/** The reported thing, or null if it is gone. */
function report_item(string $kind, int $id): ?array
{
    $table = REPORT_KINDS[$kind][1] ?? null;
    return $table ? q_one("SELECT * FROM $table WHERE id = ?", [$id]) : null;
}

/** May $user see (and therefore report) this item? */
function report_can_see(string $kind, array $item, array $user): bool
{
    return match ($kind) {
        'post' => course_visible((int) $item['course_id'], $user),
        'comment' => ($p = q_one('SELECT course_id FROM posts WHERE id = ?', [$item['post_id']])) !== null && course_visible((int) $p['course_id'], $user),
        'board', 'material' => course_visible((int) $item['course_id'], $user),
        'msg_d' => chat_can_see('d', $item, (int) $user['id']),
        'msg_g' => chat_can_see('g', $item, (int) $user['id']),
        'user' => users_meet($user, $item),
        default => false,
    };
}

/** Author of the item (user id). */
function report_author(string $kind, array $item): int
{
    return $kind === 'user' ? (int) $item['id'] : (int) ($item['sender_id'] ?? $item['user_id'] ?? 0);
}

/** Short text of the item for the admin list. */
function report_preview(string $kind, array $item): string
{
    $text = match ($kind) {
        'board' => $item['title'] . ($item['body'] ? ': ' . $item['body'] : ''),
        'material' => $item['title'] . ($item['description'] ? ': ' . $item['description'] : ''),
        'msg_d', 'msg_g' => chat_preview($item),
        'user' => $item['display_name'] . ' (@' . $item['username'] . ')' . (!empty($item['bio']) ? ' – ' . $item['bio'] : '') . (!empty($item['avatar']) ? ' · mit Profilbild' : ''),
        default => (string) $item['body'],
    };
    return str_cut(trim(preg_replace('/\s+/', ' ', $text)), 300);
}

/** Where the item can be looked at ('' for chat messages: admins don't open private chats). */
function report_link(string $kind, array $item): string
{
    return match ($kind) {
        'post' => url('/home/', ['post' => $item['id']]),
        'comment' => url('/home/', ['post' => $item['post_id']]) . '#c' . (int) $item['id'],
        'board' => url('/home/app/brett/', ['id' => $item['id']]),
        'material' => url('/home/app/assets/', ['id' => $item['id']]),
        'user' => profile_url($item),
        default => '',
    };
}

/** Removes the reported item (admin). */
function report_delete_item(string $kind, array $item): void
{
    switch ($kind) {
        case 'post':
            delete_post_files((int) $item['id']);
            q_exec('DELETE FROM posts WHERE id = ?', [$item['id']]);
            break;
        case 'comment':
            q_exec('DELETE FROM comments WHERE id = ? OR parent_id = ?', [$item['id'], $item['id']]);
            break;
        case 'board':
            delete_image_file(IMAGE_DIR, $item['stored_name'] ?? null);
            q_exec('DELETE FROM board_items WHERE id = ?', [$item['id']]);
            break;
        case 'material':
            delete_material_files($item);
            q_exec('DELETE FROM materials WHERE id = ?', [$item['id']]);
            break;
        case 'msg_d':
        case 'msg_g':
            // same as "delete" by an admin in the chat (api ?action=unsend)
            $scope = $kind === 'msg_d' ? 'd' : 'g';
            chat_delete_file($item['file'] ?? null);
            if ($scope === 'g') {
                q_exec('UPDATE chat_groups SET pinned_id = NULL, pinned_by = NULL WHERE pinned_id = ?', [$item['id']]);
            }
            q_exec('UPDATE ' . ($scope === 'd' ? 'messages' : 'group_messages') . " SET kind = 'deleted', body = '', file = NULL, meta = ? WHERE id = ?", ['{"admin":1}', $item['id']]);
            q_exec('DELETE FROM msg_reactions WHERE scope = ? AND message_id = ?', [$scope, $item['id']]);
            $audience = chat_audience($scope, $item);
            live_scope($audience);
            foreach ($audience as $uid) {
                live_extra($uid, ['unsend' => ['s' => $scope, 'id' => (int) $item['id'], 'admin' => true]]);
            }
            break;
    }
}

function reports_open_count(): int
{
    if (random_int(1, 50) === 1) {
        q_exec("DELETE FROM reports WHERE status = 'done' AND handled_at < ?", [time() - 180 * 86400]);
    }
    return (int) q_val("SELECT COUNT(*) FROM reports WHERE status = 'open'");
}

/** "Melden" link for an item (opens the report form). */
function report_link_html(string $kind, int $id, string $back = ''): string
{
    return '<a class="report-link" href="' . e(url('/account/report/', ['k' => $kind, 'id' => $id, 'back' => $back])) . '" rel="nofollow">melden</a>';
}

/* ---------- warnings and bans (sanctions) ---------- */

/** Reasons an admin can pick; the person sees the label. */
const SANCTION_REASONS = [
    'chat' => 'Unangebrachte Chat-Nachricht',
    'post' => 'Unangebrachter Beitrag oder Kommentar',
    'content' => 'Unangebrachter Inhalt (Brett, Lernmaterial)',
    'username' => 'Unangebrachter Benutzername oder Name',
    'avatar' => 'Unangebrachtes Profilbild oder Profiltext',
    'mobbing' => 'Beleidigung oder Mobbing',
    'privacy' => 'Fotos oder Daten anderer ohne Erlaubnis',
    'spam' => 'Spam oder Werbung',
    'other' => 'Verstoß gegen die Nutzungsbedingungen',
];

/** Ban lengths in days (0 = until an admin lifts it). */
const BAN_DAYS = [1 => '1 Tag', 3 => '3 Tage', 7 => '7 Tage', 30 => '30 Tage', 0 => 'dauerhaft'];

/** The reason that fits a reported thing. */
function sanction_reason_for(string $kind): string
{
    return match ($kind) {
        'msg_d', 'msg_g' => 'chat',
        'post', 'comment' => 'post',
        'board', 'material' => 'content',
        'user' => 'username',
        default => 'other',
    };
}

/**
 * What the person is told the sanction is about: [label, excerpt], e.g.
 * ['Deine Nachricht an Anna Eins am 01.12.2026, 14:05', '…'] — stored with the sanction,
 * because the content itself is often deleted afterwards.
 */
function sanction_ref_info(string $kind, array $item): array
{
    $when = isset($item['created_at']) ? date('d.m.Y, H:i', (int) $item['created_at']) : '';
    $excerpt = report_preview($kind, $item);
    switch ($kind) {
        case 'msg_d':
            $to = q_val('SELECT display_name FROM users WHERE id = ?', [$item['recipient_id']]);
            return ['Deine Nachricht im Chat mit ' . ($to ?: 'einer Person') . ' am ' . $when, $excerpt];
        case 'msg_g':
            $g = q_val('SELECT name FROM chat_groups WHERE id = ?', [$item['group_id']]);
            return ['Deine Nachricht in der Gruppe „' . ($g ?: 'Gruppe') . '“ am ' . $when, $excerpt];
        case 'post':
            return ['Dein Beitrag vom ' . $when, $excerpt];
        case 'comment':
            return ['Dein Kommentar vom ' . $when, $excerpt];
        case 'board':
            return ['Dein Eintrag am Schwarzen Brett vom ' . $when, $excerpt];
        case 'material':
            return ['Dein Lernmaterial vom ' . $when, $excerpt];
        case 'user':
            return ['Dein Profil (Name, Benutzername, Profilbild oder Profiltext)', $excerpt];
    }
    return ['', $excerpt];
}

/**
 * Warns or bans a person. $ref: [kind, item] of the reported thing, or null.
 * $days: ban length (0 = permanent). Returns the sanction id.
 */
function sanction_add(array $target, string $kind, string $reason, string $message, ?array $ref = null, int $days = 0): int
{
    $reason = isset(SANCTION_REASONS[$reason]) ? $reason : 'other';
    [$label, $excerpt] = $ref ? sanction_ref_info($ref[0], $ref[1]) : ['', ''];
    $until = $kind === 'ban' && $days > 0 ? time() + $days * 86400 : null;
    q_exec('INSERT INTO sanctions (user_id, kind, reason, message, ref_kind, ref_id, ref_label, ref_excerpt, until_at, admin_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
        $target['id'], $kind, $reason, str_cut($message, 490), $ref[0] ?? null, isset($ref[1]['id']) ? (int) $ref[1]['id'] : null,
        str_cut($label, 195), str_cut($excerpt, 390), $until, user_id() ?: null, time(),
    ]);
    $id = db_last_id();
    if ($kind === 'ban') {
        q_exec('UPDATE users SET banned = 1, banned_until = ? WHERE id = ?', [$until, $target['id']]);
        q_exec('DELETE FROM push_subs WHERE user_id = ?', [$target['id']]);   // no notifications while banned
    }
    live_scope([(int) $target['id']]);   // the warning pops up on open pages right away
    admin_log($kind === 'ban' ? 'ban' : 'warn', (int) $target['id'], $target['username'] . ' · ' . SANCTION_REASONS[$reason]
        . ($kind === 'ban' ? ' · ' . ($until ? 'bis ' . date('d.m.Y H:i', $until) : 'dauerhaft') : '') . ($label !== '' ? ' · ' . $label : ''));
    if (random_int(1, 20) === 1) {
        q_exec("DELETE FROM sanctions WHERE kind = 'warn' AND created_at < ?", [time() - 365 * 86400]);
    }
    return $id;
}

/** Lifts a ban whose time is over. Returns the (possibly updated) user row. */
function ban_expire(array $user): array
{
    if ((int) $user['banned'] === 1 && !empty($user['banned_until']) && (int) $user['banned_until'] <= time()) {
        q_exec('UPDATE users SET banned = 0, banned_until = NULL WHERE id = ?', [$user['id']]);
        $user['banned'] = 0;
        $user['banned_until'] = null;
    }
    return $user;
}

/** The latest ban of a banned person (for the login page), or null. */
function ban_info(array $user): ?array
{
    return (int) $user['banned'] === 1 ? q_one("SELECT * FROM sanctions WHERE user_id = ? AND kind = 'ban' ORDER BY id DESC LIMIT 1", [$user['id']]) : null;
}

/** HTML for "your account is banned": reason, until when, what it was about. */
function ban_notice_html(array $user): string
{
    $b = ban_info($user);
    $until = (int) ($user['banned_until'] ?? 0);
    $h = '<div class="alert alert-error sanction-box"><strong>Dein Konto ist gesperrt'
        . ($until ? ' bis ' . e(date('d.m.Y, H:i', $until)) . ' Uhr' : '') . '.</strong>';
    if ($b) {
        $h .= '<br>Grund: ' . e(SANCTION_REASONS[$b['reason']] ?? SANCTION_REASONS['other']);
        if ($b['ref_label'] !== '') {
            $h .= '<br><span class="small">' . e($b['ref_label']) . '</span>';
        }
        if ($b['ref_excerpt'] !== '') {
            $h .= '<blockquote class="report-quote">' . e($b['ref_excerpt']) . '</blockquote>';
        }
        if ($b['message'] !== '') {
            $h .= '<p>Nachricht der Administration: ' . e($b['message']) . '</p>';
        }
    }
    return $h . '<p class="small">Fragen dazu? Schreib an die Administration (Kontakt im Impressum).</p></div>';
}

/** Warnings the person has not confirmed yet (shown as a popup). */
function sanctions_unseen(int $userId): array
{
    return q_all("SELECT * FROM sanctions WHERE user_id = ? AND kind = 'warn' AND seen_at IS NULL ORDER BY id", [$userId]);
}

/** The popup with all unconfirmed warnings ('' if there are none). */
function sanction_popup_html(array $user): string
{
    $list = sanctions_unseen((int) $user['id']);
    if (!$list) {
        return '';
    }
    $h = '<div class="sanction-overlay" data-live-skip role="dialog" aria-modal="true" aria-labelledby="sanction-title"><div class="sanction-dialog panel">'
        . '<h2 id="sanction-title">⚠️ ' . (count($list) === 1 ? 'Verwarnung' : count($list) . ' Verwarnungen') . '</h2>'
        . '<p class="muted small">Die Administration von CONNEX hat dich verwarnt. Bitte lies dir durch, worum es geht.</p>';
    foreach ($list as $s) {
        $h .= '<div class="sanction-item"><strong>' . e(SANCTION_REASONS[$s['reason']] ?? SANCTION_REASONS['other']) . '</strong>'
            . '<span class="muted small"> · ' . e(date('d.m.Y', (int) $s['created_at'])) . '</span>';
        if ($s['ref_label'] !== '') {
            $h .= '<div class="small">' . e($s['ref_label']) . '</div>';
        }
        if ($s['ref_excerpt'] !== '') {
            $h .= '<blockquote class="report-quote">' . e($s['ref_excerpt']) . '</blockquote>';
        }
        if ($s['message'] !== '') {
            $h .= '<p>' . e($s['message']) . '</p>';
        }
        $h .= '</div>';
    }
    $h .= '<p class="small">Bei weiteren Verstößen kann dein Konto gesperrt werden. Die Regeln findest du in den '
        . '<a class="text-link" href="' . e(url('/legal/terms-of-service/')) . '">Nutzungsbedingungen</a>.</p>'
        . '<form method="post" action="' . e(url('/account/notice/')) . '">' . csrf_field()
        . '<input type="hidden" name="back" value="' . e($_SERVER['REQUEST_URI'] ?? '/home/') . '">'
        . '<button class="btn btn-block">Verstanden</button></form></div></div>';
    return $h;
}

/* ---------- word filter: automatic reports ---------- */

/**
 * Starter list (Admin → Einstellungen → Wortfilter can change it). One entry per line; an entry ending
 * in "*" also matches longer words ("hurensohn*" → "hurensohns"), otherwise only the whole word.
 * Letters are compared without case, umlauts and common disguises (4 → a, 3 → e, 1 → i, 0 → o, $ → s, @ → a,
 * repeated letters), so "A r s c h l 0 0 c h" is caught as well.
 */
const WORDFILTER_DEFAULT = "arschloch*\narschlöcher\nhurensohn*\nhurensöhne\nwichser*\nfotze*\nmissgeburt*\nspast\nspasti\nspasten\nschlampe*\nnutte*\nschwuchtel*\nkanake*\nneger*\nzigeuner*\nmongo\nbastard*\nfick dich\nfick deine\nhalt die fresse\nverpiss dich\nich bring dich um\nich bringe dich um\nheil hitler\nsieg heil\nkys\nkill yourself";

/** Lower case, umlauts folded, disguises undone, repeated letters collapsed, only letters and single spaces. */
function wordfilter_normalize(string $text): string
{
    $t = mb_strtolower($text, 'UTF-8');
    $t = strtr($t, ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', '4' => 'a', '@' => 'a', '3' => 'e', '1' => 'i', '0' => 'o', '$' => 's', '5' => 's', '7' => 't']);
    $t = preg_replace('/[^a-z]+/', ' ', $t) ?? '';
    // "a r s c h" → "arsch": runs of single letters are glued together
    $t = preg_replace_callback('/\b(?:[a-z] ){2,}[a-z]\b/', fn($m) => str_replace(' ', '', $m[0]), $t) ?? $t;
    $t = preg_replace('/([a-z])\1+/', '$1', $t) ?? $t;   // "arschloooch" → "arschloch"
    return ' ' . trim($t) . ' ';
}

/** @return list<array{0: string, 1: bool}> normalised entries + prefix flag */
function wordfilter_entries(): array
{
    static $list = null;
    if ($list === null) {
        $list = [];
        foreach (preg_split('/\R/', setting('wordfilter', WORDFILTER_DEFAULT)) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $prefix = str_ends_with($line, '*');
            $norm = trim(wordfilter_normalize(rtrim($line, '*')));
            if (strlen($norm) >= 3) {
                $list[] = [$norm, $prefix];
            }
        }
    }
    return $list;
}

/** The first filter entry found in $text, or null. */
function wordfilter_match(string $text): ?string
{
    if (setting('wordfilter_on', '1') !== '1' || trim($text) === '') {
        return null;
    }
    $t = wordfilter_normalize($text);
    foreach (wordfilter_entries() as [$word, $prefix]) {
        if (str_contains($t, ' ' . $word . ($prefix ? '' : ' '))) {
            return $word;
        }
    }
    return null;
}

/**
 * Checks new content and reports it to the admins on its own when the filter finds something.
 * Nothing is blocked — the admins decide (Meldungen). $kind: a REPORT_KINDS key.
 */
function wordfilter_check(string $kind, int $id, string $text): void
{
    $hit = wordfilter_match($text);
    if ($hit === null || q_val("SELECT 1 FROM reports WHERE kind = ? AND item_id = ? AND status = 'open'", [$kind, $id])) {
        return;
    }
    q_exec('INSERT INTO reports (kind, item_id, reporter_id, reason, created_at) VALUES (?, ?, NULL, ?, ?)', [$kind, $id, 'Wortfilter: „' . $hit . '“', time()]);
    admins_notify('🚩 Automatische Meldung', REPORT_KINDS[$kind][0] . ' mit „' . $hit . '“', url('/home/app/admin/overview/', ['tab' => 'reports']));
}

/* ---------- notifications for admins ---------- */

/** Push to all admins (type "admin", switchable in their settings). */
function admins_notify(string $title, string $body, string $url): void
{
    $ids = array_map(fn($r) => (int) $r['id'], q_all("SELECT id FROM users WHERE role = 'admin' AND banned = 0"));
    if ($ids) {
        push_queue($ids, 'admin', ['title' => $title, 'body' => $body, 'url' => $url, 'tag' => 'admin-' . md5($title . $body)]);
        if (isset($GLOBALS['__live_scope'])) {   // a private change: the admins' pages refresh too (null = everybody anyway)
            live_scope(array_merge($GLOBALS['__live_scope'], $ids));
        }
    }
}
