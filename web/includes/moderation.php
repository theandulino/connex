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
        default => false,
    };
}

/** Author of the item (user id). */
function report_author(string $kind, array $item): int
{
    return (int) ($item['sender_id'] ?? $item['user_id'] ?? 0);
}

/** Short text of the item for the admin list. */
function report_preview(string $kind, array $item): string
{
    $text = match ($kind) {
        'board' => $item['title'] . ($item['body'] ? ': ' . $item['body'] : ''),
        'material' => $item['title'] . ($item['description'] ? ': ' . $item['description'] : ''),
        'msg_d', 'msg_g' => chat_preview($item),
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
