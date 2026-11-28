<?php
/** Old "Mein Konto" page — everything lives in MyLBS now. */
require dirname(__DIR__) . '/includes/bootstrap.php';

require_login();
redirect(url('/home/app/mylbs/'));
