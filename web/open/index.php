<?php
/**
 * Protocol handler for web+connex: links (declared in the manifest).
 *   web+connex:profile/anna      → profile
 *   web+connex:post/42           → post
 *   web+connex:material/7        → learning material
 *   web+connex:chat/anna         → chat
 *   web+connex:books             → bookshelf
 * Only ever redirects inside CONNEX.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$to = input('to');
$path = preg_replace('~^web\+connex:/*~i', '', $to) ?? '';
[$type, $arg] = array_pad(explode('/', trim($path, '/'), 2), 2, '');
$arg = rawurldecode($arg);

$target = match (strtolower($type)) {
    'profile', 'user', 'u' => valid_username(strtolower($arg)) ? url('/home/app/mylbs/profile/', ['u' => strtolower($arg)]) : null,
    'chat'                 => valid_username(strtolower($arg)) ? url('/home/app/mylbs/friends/chat/', ['u' => strtolower($arg)]) : null,
    'post'                 => ctype_digit($arg) ? url('/home/', ['post' => $arg]) : null,
    'material', 'm'        => ctype_digit($arg) ? url('/home/app/assets/', ['id' => $arg]) : null,
    'books', 'book'        => url('/home/app/books/'),
    'lessons'              => url('/home/app/mylbs/mylessons/'),
    'help'                 => url('/help/'),
    default                => null,
};

redirect($target ?? url('/home/'));
