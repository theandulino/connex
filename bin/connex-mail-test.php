<?php
/**
 * Sends a test e-mail with the current settings:  php bin/connex-mail-test.php du@example.com
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$to = (string) ($argv[1] ?? '');
if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Aufruf: php bin/connex-mail-test.php du@example.com\n");
    exit(1);
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] ??= '';
chdir(dirname(__DIR__) . '/web');
require dirname(__DIR__) . '/web/includes/bootstrap.php';

$via = config('SMTP2GO_API_KEY', '') !== '' ? 'SMTP2GO' : 'mail()';
$ok = send_mail($to, 'CONNEX: Test-E-Mail', "Hallo,\n\ndas ist eine Test-E-Mail von CONNEX ($via).\nWenn du sie liest, funktioniert der Versand.\n\nDein CONNEX-Team");
echo ($ok ? "Gesendet über $via an $to" : "Nicht gesendet ($via) – Details im PHP-Fehlerlog") . "\n";
exit($ok ? 0 : 1);
