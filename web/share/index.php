<?php
/**
 * Share target: "Teilen → CONNEX" from other apps (declared in the manifest).
 * Never posts anything by itself — it only pre-fills the composer, the user
 * still taps "Posten" (protected by the normal CSRF token).
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

$parts = [];
foreach (['title', 'text', 'url'] as $key) {
    $value = input($key);
    if ($value === '') {
        continue;
    }
    // Many apps put the link into "text" as well — don't repeat it.
    if ($key === 'url' && str_contains(implode("\n", $parts), $value)) {
        continue;
    }
    $parts[] = $value;
}
$draft = str_cut(implode("\n", $parts), POST_MAX - 1);

require_login(); // redirects to login and back here (with the shared text) if needed
redirect(url('/home/', array_filter(['compose' => 1, 'draft' => $draft !== '' ? $draft : null])));
