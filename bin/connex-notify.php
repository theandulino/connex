<?php
/**
 * Tells the admins about a server event: push to every admin device (type "admin") and an e-mail to
 * every admin with an e-mail address (if sending mail is set up). Used by the auto-update (rollback)
 * and the nightly backup (failure), or by hand:
 *
 *   sudo -u www-data php bin/connex-notify.php "Titel" "Text"
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$title = trim((string) ($argv[1] ?? ''));
$text = trim((string) ($argv[2] ?? ''));
if ($title === '') {
    fwrite(STDERR, "Aufruf: php bin/connex-notify.php \"Titel\" \"Text\"\n");
    exit(1);
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] ??= '';
chdir(dirname(__DIR__) . '/web');
require dirname(__DIR__) . '/web/includes/bootstrap.php';

$admins = q_all("SELECT id, email, display_name FROM users WHERE role = 'admin' AND banned = 0");
admins_notify('⚙️ ' . $title, str_cut($text, 170), url('/home/app/admin/'));
$devices = push_flush();
$mails = 0;
$host = parse_url((string) config('APP_URL', ''), PHP_URL_HOST) ?: 'CONNEX';
foreach ($admins as $a) {
    if (!empty($a['email']) && send_mail((string) $a['email'], "CONNEX ($host): $title", "Hallo {$a['display_name']},\n\n$text\n\nDiese Nachricht kommt automatisch vom CONNEX-Server.\n")) {
        $mails++;
    }
}
echo "Benachrichtigt: $devices Geräte, $mails E-Mails\n";
