<?php
/**
 * Lernhilfe video call — runs inside CONNEX (WebRTC, see assets/js/call.js).
 * Audio/video go directly between the participants (or via our TURN relay); the WebSocket
 * service only introduces them and deletes the room 10 seconds after the last person left.
 */
require dirname(__DIR__, 4) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$room = q_one('SELECT h.*, u.display_name AS host_name FROM help_rooms h JOIN users u ON u.id = h.user_id WHERE h.id = ?', [input_int('id')]);
if (!$room || !course_visible((int) $room['course_id'])) {   // Lehrgänge
    flash('info', 'Dieser Call ist schon beendet.');
    redirect(url('/home/app/lernhilfe/'));
}
$name = (string) $me['display_name'];
$back = url('/home/app/lernhilfe/');

// All other pages block camera/microphone (bootstrap.php) — this page needs them, plus screen sharing.
header('Permissions-Policy: camera=(self), microphone=(self), display-capture=(self), geolocation=()');

layout_start($room['title'], [
    'active' => 'apps',
    'back' => $back,
    'body_class' => 'call-page',
    'live' => false,   // the call page never reloads itself
]);
?>
<section class="call" id="call"
         data-room="<?= (int) $room['id'] ?>"
         data-name="<?= e($name) ?>"
         data-sig="<?= live_ws_enabled() ? e(live_call_sig($meId, (int) $room['id'], $name)) : '' ?>"
         data-ice="<?= e((string) json_encode(call_ice_servers($meId), JSON_UNESCAPED_SLASHES)) ?>"
         data-return="<?= e($back) ?>">
    <header class="call-head">
        <div class="grow">
            <h1><?= e($room['title']) ?></h1>
            <p class="muted small"><?= e($room['subject']) ?> · von <?= e($room['host_name']) ?> · <span data-call-count>noch niemand im Call</span></p>
        </div>
    </header>

    <?php if (!live_ws_enabled()): ?>
        <div class="alert alert-error">Videocalls brauchen den Live-Dienst von CONNEX, der auf diesem Server gerade nicht läuft. Bitte gib der Schule Bescheid.</div>
    <?php else: ?>
        <div class="call-lobby" data-call-lobby>
            <div class="call-tile self"><video autoplay playsinline muted data-preview></video><span class="call-name">Du</span></div>
            <div class="call-lobby-text">
                <h2>Bereit?</h2>
                <p class="muted small" data-call-hint>Beim Beitreten fragt dein Gerät nach Kamera und Mikrofon. Du kannst beides im Call jederzeit ausschalten.</p>
                <button type="button" class="btn btn-lg" data-call-join><?= icon('video') ?> Jetzt beitreten</button>
            </div>
        </div>

        <div class="call-stage" data-call-stage hidden>
            <div class="call-grid" data-call-grid></div>
            <p class="call-status muted small" data-call-status></p>
            <div class="call-timer" data-call-timer hidden>
                <span class="call-timer-phase" data-ct-phase>🍅 Fokus</span>
                <strong class="call-timer-time" data-ct-time>25:00</strong>
                <button type="button" class="btn btn-sm" data-ct-start>Start</button>
                <button type="button" class="btn btn-sm btn-ghost" data-ct-break title="5 Minuten Pause">☕ 5'</button>
                <button type="button" class="icon-btn" data-ct-close aria-label="Timer ausblenden"><?= icon('x') ?></button>
            </div>
            <div class="call-controls">
                <button type="button" class="call-btn" data-call-mic aria-pressed="true" title="Mikrofon"><?= icon('mic') ?><?= icon('mic-off', 'off') ?><span>Mikro</span></button>
                <button type="button" class="call-btn" data-call-cam aria-pressed="true" title="Kamera"><?= icon('video') ?><?= icon('video-off', 'off') ?><span>Kamera</span></button>
                <button type="button" class="call-btn hide-mobile" data-call-screen aria-pressed="false" title="Bildschirm teilen"><?= icon('screen') ?><span>Teilen</span></button>
                <button type="button" class="call-btn" data-call-timer-btn aria-pressed="false" title="Lern-Timer für alle"><?= icon('timer') ?><span>Timer</span></button>
                <button type="button" class="call-btn danger" data-call-leave title="Call verlassen"><?= icon('hangup') ?><span>Verlassen</span></button>
            </div>
        </div>
    <?php endif; ?>
    <p class="muted small call-note">Bild und Ton gehen verschlüsselt direkt zwischen euren Geräten und werden nicht aufgezeichnet. Der Raum verschwindet 10 Sekunden, nachdem alle gegangen sind.</p>
</section>
<script src="<?= e(url('/assets/js/call.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<?php layout_end();
