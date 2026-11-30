<?php
/**
 * Moves the CONNEX data from SQLite to MySQL/MariaDB.
 *
 *   php bin/connex-sqlite-to-mysql.php /var/www/connex/web/data/connex.sqlite
 *
 * The target is the database in .env (DB_DRIVER=mysql, DB_HOST, DB_NAME, DB_USER, DB_PASS). It must be
 * empty: the tables are created by CONNEX itself (same schema version as the SQLite file), then every
 * row is copied with its id, and the row counts of both sides are compared at the end.
 * Add --force to copy into a target that already has users (its tables are emptied first).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}
$src = $argv[1] ?? '';
$force = in_array('--force', $argv, true);
if ($src === '' || !is_file($src)) {
    fwrite(STDERR, "Aufruf: php bin/connex-sqlite-to-mysql.php PFAD/connex.sqlite [--force]\n");
    exit(1);
}
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_HOST'] ??= '';
chdir(dirname(__DIR__) . '/web');
require dirname(__DIR__) . '/web/includes/bootstrap.php';

$say = fn(string $m) => fwrite(STDOUT, $m . "\n");
$fail = function (string $m): never {
    fwrite(STDERR, "FEHLER: $m\n");
    exit(1);
};

if (db()->driver !== 'mysql') {
    $fail('In der .env steht nicht DB_DRIVER=mysql – das Ziel muss MySQL/MariaDB sein.');
}
$lite = new PDO('sqlite:' . $src, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$my = (function () {
    // the PDO connection of the CONNEX database object
    $r = new ReflectionProperty(Database::class, 'pdo');
    return $r->getValue(db());
})();

$srcVersion = (int) ($lite->query("SELECT value FROM settings WHERE name = 'schema_version'")->fetchColumn() ?: 0);
$dstVersion = (int) setting('schema_version', '0');
if ($srcVersion !== $dstVersion) {
    $fail("Schema-Version passt nicht: SQLite v$srcVersion, Ziel v$dstVersion. Erst CONNEX aktualisieren (beide Seiten gleicher Stand).");
}
if (!$force && (int) q_val('SELECT COUNT(*) FROM users') > 0) {
    $fail('Im Ziel gibt es schon Konten. Mit --force wird das Ziel vorher geleert.');
}

$tables = array_column($lite->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")->fetchAll(), 'name');
$targetTables = array_column($my->query('SHOW TABLES')->fetchAll(PDO::FETCH_NUM), 0);

$my->exec('SET FOREIGN_KEY_CHECKS = 0');
$report = [];
foreach ($tables as $t) {
    if (!in_array($t, $targetTables, true)) {
        $say("  · $t: gibt es im Ziel nicht – übersprungen");
        continue;
    }
    $srcCols = array_column($lite->query('PRAGMA table_info("' . $t . '")')->fetchAll(), 'name');
    $dstCols = array_column($my->query("SHOW COLUMNS FROM `$t`")->fetchAll(), 'Field');
    $cols = array_values(array_intersect($srcCols, $dstCols));
    $missing = array_diff($srcCols, $dstCols);
    if ($missing) {
        $fail("Tabelle $t: Spalten fehlen im Ziel: " . implode(', ', $missing));
    }
    $my->exec("DELETE FROM `$t`");
    $colList = implode(', ', array_map(fn($c) => "`$c`", $cols));
    $ins = $my->prepare("INSERT INTO `$t` ($colList) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ')');
    $n = 0;
    $my->beginTransaction();
    foreach ($lite->query("SELECT $colList FROM \"$t\"") as $row) {
        $i = 1;
        foreach ($cols as $c) {
            $v = $row[$c];
            $ins->bindValue($i++, $v, is_int($v) ? PDO::PARAM_INT : ($v === null ? PDO::PARAM_NULL : PDO::PARAM_STR));
        }
        $ins->execute();
        $n++;
    }
    $my->commit();
    $report[$t] = $n;
}
$my->exec('SET FOREIGN_KEY_CHECKS = 1');

// compare
$bad = 0;
foreach ($report as $t => $n) {
    $srcN = (int) $lite->query("SELECT COUNT(*) FROM \"$t\"")->fetchColumn();
    $dstN = (int) $my->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    $ok = $srcN === $dstN;
    $bad += $ok ? 0 : 1;
    $say(sprintf('  %s %-24s %6d → %6d', $ok ? '✓' : '✗', $t, $srcN, $dstN));
}
if ($bad) {
    $fail("$bad Tabelle(n) mit unterschiedlicher Zeilenzahl.");
}
$say('Fertig: ' . array_sum($report) . ' Zeilen in ' . count($report) . ' Tabellen übertragen.');
