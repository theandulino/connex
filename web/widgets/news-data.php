<?php
/**
 * Data for the Windows widget (see manifest "widgets"). Public information only:
 * widgets are fetched without login, so nothing personal may appear here.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$announcement = setting('announcement');
$origin = rtrim((string) config('APP_URL', (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');

json_out([
    'headline' => $announcement !== '' ? 'Ankündigung' : 'Alles im Blick',
    'message'  => $announcement !== '' ? str_cut($announcement, 220) : 'Keine neuen Ankündigungen. Feed, Chat, Lernmaterial und Schulbücher findest du in der App.',
    'updated'  => date('d.m.Y, H:i'),
    'url'      => $origin . url('/home/'),
    'icon'     => $origin . url('/assets/icons/icon-96.png'),
]);
