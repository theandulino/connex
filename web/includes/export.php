<?php
/**
 * "Meine Daten herunterladen" (GDPR Art. 15/20): everything that belongs to one person as a ZIP —
 * one JSON file per table (every row linked to the person) and the files they uploaded.
 * Tables are found automatically, so later features are included without changes here.
 */

/** Columns that link a row to a person. */
const EXPORT_USER_COLUMNS = ['user_id', 'sender_id', 'recipient_id', 'owner_id', 'created_by', 'requester_id', 'addressee_id', 'updated_by', 'pinned_by', 'reporter_id'];
/** Tables without personal content worth exporting (security tokens, counters, internal state). */
const EXPORT_SKIP_TABLES = ['password_resets', 'rate_hits', 'live_revs', 'settings', 'admin_log', 'class_courses', 'courses'];
/** Secrets that never leave the server, not even to their owner. */
const EXPORT_HIDDEN_COLUMNS = ['password_hash', 'p256dh', 'auth', 'endpoint', 'endpoint_hash', 'invite_hash', 'token_hash', 'totp_secret', 'totp_recovery', 'totp_last', 'admin_id', 'handled_by'];

/** @return array<string, list<string>> table => columns */
function export_tables(): array
{
    $db = db();
    $out = [];
    if ($db->driver === 'mysql') {
        foreach (q_all('SHOW TABLES') as $r) {
            $t = (string) array_values($r)[0];
            $out[$t] = array_column(q_all("SHOW COLUMNS FROM `$t`"), 'Field');
        }
    } else {
        foreach (q_all("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $r) {
            $out[$r['name']] = array_column(q_all('PRAGMA table_info("' . $r['name'] . '")'), 'name');
        }
    }
    ksort($out);
    return $out;
}

/** Builds the ZIP and returns its path (the caller sends and deletes it). */
function user_data_export(array $user): string
{
    $uid = (int) $user['id'];
    $tmp = DATA_DIR . '/tmp';
    if (!is_dir($tmp)) {
        mkdir($tmp, 0770, true);
    }
    $file = $tmp . '/export-' . $uid . '-' . bin2hex(random_bytes(6)) . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($file, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Die ZIP-Datei konnte nicht angelegt werden.');
    }

    $summary = [];
    $rowsByTable = [];
    foreach (export_tables() as $table => $cols) {
        if (in_array($table, EXPORT_SKIP_TABLES, true)) {
            continue;
        }
        if ($table === 'users') {
            $rows = q_all('SELECT * FROM users WHERE id = ?', [$uid]);
        } else {
            $link = array_values(array_intersect(EXPORT_USER_COLUMNS, $cols));
            if (!$link) {
                continue;
            }
            $where = implode(' OR ', array_map(fn($c) => "$c = ?", $link));
            $rows = q_all("SELECT * FROM $table WHERE $where ORDER BY 1", array_fill(0, count($link), $uid));
        }
        if (!$rows) {
            continue;
        }
        foreach ($rows as &$r) {
            foreach (EXPORT_HIDDEN_COLUMNS as $h) {
                unset($r[$h]);
            }
            foreach ($r as $k => $v) {   // timestamps also readable
                if (is_numeric($v) && (str_ends_with($k, '_at') || $k === 'last_seen' || $k === 'starts_at') && (int) $v > 946684800) {
                    $r[$k . '_lesbar'] = date('Y-m-d H:i:s', (int) $v);
                }
            }
        }
        unset($r);
        $rowsByTable[$table] = $rows;
        $zip->addFromString('daten/' . $table . '.json', json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $summary[] = sprintf('%-22s %5d', $table, count($rows));
    }

    // Files the person uploaded
    $files = 0;
    $add = function (string $dir, ?string $name, string $as) use ($zip, &$files) {
        $name = basename((string) $name);
        if ($name !== '' && is_file($dir . '/' . $name)) {
            $zip->addFile($dir . '/' . $name, 'dateien/' . $as . '/' . $name);
            $files++;
        }
    };
    $add(AVATAR_DIR, $user['avatar'] ?? null, 'profilbild');
    foreach (['messages', 'group_messages'] as $t) {
        foreach ($rowsByTable[$t] ?? [] as $m) {
            if ((int) ($m['sender_id'] ?? 0) === $uid && !empty($m['file'])) {
                $add(CHAT_DIR, $m['file'], 'chat');
            }
        }
    }
    $postIds = array_map('intval', array_column($rowsByTable['posts'] ?? [], 'id'));
    if ($postIds) {
        foreach (q_all('SELECT stored_name FROM post_images WHERE post_id IN (' . implode(',', $postIds) . ')') as $r) {
            $add(IMAGE_DIR, $r['stored_name'], 'beitraege');
        }
    }
    $matIds = array_map('intval', array_column($rowsByTable['materials'] ?? [], 'id'));
    foreach ($rowsByTable['materials'] ?? [] as $m) {
        $add(UPLOAD_DIR, $m['stored_name'] ?? null, 'lernmaterial');
    }
    if ($matIds) {
        foreach (q_all('SELECT stored_name FROM material_images WHERE material_id IN (' . implode(',', $matIds) . ')') as $r) {
            $add(IMAGE_DIR, $r['stored_name'], 'lernmaterial');
        }
    }

    $zip->addFromString('LIESMICH.txt', implode("\r\n", [
        'CONNEX – deine Daten',
        'Erstellt am ' . date('d.m.Y H:i') . ' für @' . $user['username'] . ' (' . $user['display_name'] . ')',
        '',
        'daten/    eine JSON-Datei pro Bereich mit allem, was zu deinem Konto gehört',
        '          (Konto, Beiträge, Kommentare, Nachrichten, Termine, Stundenplan, Lernmaterial …).',
        '          Zeitangaben stehen als Zahl und zusätzlich lesbar (Feld …_lesbar).',
        '          Einzelchats enthalten beide Richtungen; in Gruppen nur deine eigenen Nachrichten.',
        'dateien/  was du hochgeladen hast: Profilbild, Fotos und Sprachnachrichten, Bilder, Lernmaterial.',
        '',
        'Nicht enthalten: dein Passwort (nur verschlüsselt gespeichert) und technische Schlüssel deiner Geräte.',
        'Die Noten aus dem Notenrechner liegen nur in deinem Browser und nie auf dem Server.',
        '',
        'Inhalt:',
        ...$summary,
        sprintf('%-22s %5d', 'Dateien', $files),
    ]));
    $zip->close();
    return $file;
}
