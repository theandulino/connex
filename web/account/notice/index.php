<?php
/** "Verstanden": the person confirms the warnings shown in the popup (see sanction_popup_html()). */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$me = require_login();
if (is_post()) {
    q_exec("UPDATE sanctions SET seen_at = ? WHERE user_id = ? AND kind = 'warn' AND seen_at IS NULL", [time(), $me['id']]);
    live_scope([(int) $me['id']]);
}
$back = input('back', '/home/');
redirect(is_local_path($back) ? $back : '/home/');
