<?php
/** Lern-Timer — Pomodoro: focus, short break, long break after four rounds (assets/js/study.js). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

require_login();
layout_start('Lern-Timer', ['active' => 'apps', 'narrow' => true, 'back' => url('/home/app/'), 'live' => false]);
?>
<div class="page-head"><div><h1>Lern-Timer</h1><p>Konzentriert lernen, regelmäßig Pause machen. Gemeinsam geht's auch: im Lernhilfe-Call gibt's den Timer für alle.</p></div></div>

<div class="timer" id="timer" data-phase="focus">
    <div class="chips" style="justify-content:center">
        <button type="button" class="chip" data-set-phase="focus">🍅 Fokus</button>
        <button type="button" class="chip" data-set-phase="short">☕ Kurze Pause</button>
        <button type="button" class="chip" data-set-phase="long">🌴 Lange Pause</button>
    </div>
    <div class="timer-dial">
        <svg viewBox="0 0 120 120" aria-hidden="true"><circle class="timer-track" cx="60" cy="60" r="54"/><circle class="timer-ring" data-ring cx="60" cy="60" r="54"/></svg>
        <div class="timer-center"><span class="timer-time" data-time role="timer" aria-live="off">25:00</span><span class="muted" data-phase>Fokus</span></div>
    </div>
    <div class="timer-controls">
        <button type="button" class="btn btn-ghost" data-reset>Zurücksetzen</button>
        <button type="button" class="btn btn-lg" data-start>Start</button>
        <button type="button" class="btn btn-ghost" data-skip>Überspringen</button>
    </div>
    <p class="muted small" style="text-align:center" data-rounds>0 Runden heute</p>
    <details class="panel">
        <summary><strong>Einstellungen</strong></summary>
        <div class="form-row" style="grid-template-columns:repeat(3,1fr);margin-top:10px">
            <div class="field"><label>Fokus (Min.)</label><input type="number" min="1" max="120" data-len="focus"></div>
            <div class="field"><label>Kurze Pause</label><input type="number" min="1" max="120" data-len="short"></div>
            <div class="field"><label>Lange Pause</label><input type="number" min="1" max="120" data-len="long"></div>
        </div>
        <p class="muted small">Nach 4 Fokus-Runden kommt eine lange Pause. Wenn du Benachrichtigungen erlaubst, meldet sich der Timer auch, wenn CONNEX im Hintergrund ist.</p>
    </details>
</div>
<script src="<?= e(url('/assets/js/study.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
<?php layout_end();
