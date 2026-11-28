<?php
/**
 * Sending e-mails (password reset …).
 *
 *   .env  SMTP2GO_API_KEY=api-…   → sent through SMTP2GO (https://www.smtp2go.com)
 *         MAIL_FROM=noreply@connex.schule  (the domain must be verified in SMTP2GO)
 *
 * Without SMTP2GO_API_KEY, PHP's mail() is used (needs a mail server on the machine).
 */
declare(strict_types=1);

/** Sends a plain-text e-mail. True if the mail service accepted it. */
function send_mail(string $to, string $subject, string $text): bool
{
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $from = (string) config('MAIL_FROM', 'noreply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $name = (string) config('MAIL_FROM_NAME', 'CONNEX');
    $key = (string) config('SMTP2GO_API_KEY', '');

    if ($key === '') {
        return @mail($to, $subject, $text, "From: $name <$from>\r\nContent-Type: text/plain; charset=UTF-8");
    }

    $body = json_encode([
        'sender' => "$name <$from>",
        'to' => [$to],
        'subject' => $subject,
        'text_body' => $text,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ch = curl_init('https://api.smtp2go.com/v3/email/send');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json', 'X-Smtp2go-Api-Key: ' . $key],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
    ]);
    $res = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    $data = is_string($res) ? json_decode($res, true) : null;
    $ok = $status === 200 && (int) ($data['data']['succeeded'] ?? 0) > 0;
    if (!$ok) {
        $why = $err !== '' ? $err : (string) ($data['data']['error'] ?? $data['data']['failures'][0] ?? ('HTTP ' . $status));
        error_log('CONNEX mail: SMTP2GO did not send (' . (is_string($why) ? $why : json_encode($why)) . ')');
    }
    return $ok;
}
