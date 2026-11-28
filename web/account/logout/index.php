<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

// Logout only via POST (with CSRF token), so links/prefetching can't sign people out.
if (is_post()) {
    logout_user();
    session_start();
    flash('success', 'Du wurdest abgemeldet.');
    redirect(url('/account/login/'));
}
redirect(url('/home/app/mylbs/'));
