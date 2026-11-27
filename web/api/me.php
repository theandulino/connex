<?php
/** Who is signed in? Used by the static landing page. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$user = current_user();

if ($user === null) {
    json_out(['loggedIn' => false]);
}

json_out([
    'loggedIn'    => true,
    'username'    => $user['username'],
    'displayName' => $user['display_name'],
    'role'        => $user['role'],
]);
