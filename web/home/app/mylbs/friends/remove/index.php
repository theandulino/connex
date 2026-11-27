<?php
/** Removes a friendship, declines an incoming request or withdraws an outgoing one (POST user=ID). */
require dirname(__DIR__, 5) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];

if (is_post()) {
    $other = input_int('user');
    $state = friend_state($other);
    $removed = q_exec(
        'DELETE FROM friendships WHERE (requester_id = ? AND addressee_id = ?) OR (requester_id = ? AND addressee_id = ?)',
        [$meId, $other, $other, $meId]
    );
    if ($removed) {
        flash('success', match ($state) {
            'friends'  => 'Freundschaft beendet.',
            'incoming' => 'Anfrage abgelehnt.',
            default    => 'Anfrage zurückgezogen.',
        });
    }
    redirect(input('back', '/home/app/mylbs/friends/'));
}

// GET: confirmation screen (e.g. /remove/?u=username)
$target = find_user(input('u'));
if (!$target || friend_state((int) $target['id']) !== 'friends') {
    redirect(url('/home/app/mylbs/friends/'));
}

layout_start('Freund entfernen', ['active' => 'friends', 'back' => profile_url($target), 'narrow' => true]);
?>
<div class="panel profile-card">
    <?= avatar($target, 'lg') ?>
    <h1><?= e($target['display_name']) ?> entfernen?</h1>
    <p class="muted" style="margin:8px 0 18px">Ihr könnt euch danach keine Nachrichten mehr schreiben. Der bisherige Chat bleibt erhalten.</p>
    <form method="post" class="profile-actions">
        <?= csrf_field() ?>
        <input type="hidden" name="user" value="<?= (int) $target['id'] ?>">
        <a class="btn btn-secondary" href="<?= e(profile_url($target)) ?>">Abbrechen</a>
        <button class="btn btn-danger">Entfernen</button>
    </form>
</div>
<?php layout_end();
