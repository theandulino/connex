<?php
/** Web app manifest with the name and address of this school (manifest.webmanifest is the template). */
require __DIR__ . '/includes/bootstrap.php';

$m = json_decode((string) file_get_contents(__DIR__ . '/manifest.webmanifest'), true) ?: [];
$host = strtolower(explode(':', (string) ($_SERVER['HTTP_HOST'] ?? ''))[0]);

if (PLATFORM_MODE) {
    $m['name'] = 'CONNEX – das digitale Netzwerk für Schulen';
    $m['description'] = 'CONNEX verbindet Schüler:innen und Lehrkräfte: Feed, Chat, Lernmaterial und Stundenplan in einer App.';
    $m['start_url'] = '/';
    unset($m['widgets'], $m['shortcuts'], $m['note_taking'], $m['share_target'], $m['protocol_handlers'], $m['file_handlers']);
} else {
    $name = school('name', 'CONNEX');
    $m['name'] = 'CONNEX – ' . $name;
    $m['description'] = 'Das digitale Netzwerk der ' . $name . ': Feed, Chat, Freunde, Lernmaterial, Schulbücher und Stundenplan in einer App.';
    foreach ($m['widgets'] ?? [] as $i => $w) {
        $m['widgets'][$i]['description'] = 'Ankündigungen der ' . school('short', $name) . ' und schneller Zugang zu CONNEX';
    }
}
if ($host !== '') {
    $m['related_applications'] = [['platform' => 'webapp', 'url' => 'https://' . $host . '/manifest.php']];
}
// The Android app (infinisync.at) only belongs to the first school's old address.
if (!in_array($host, array_map('trim', explode(',', school_defaults()['hosts'])), true) && $host !== 'connex.infinisync.at') {
    unset($m['scope_extensions']);
}

header('Content-Type: application/manifest+json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode($m, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
