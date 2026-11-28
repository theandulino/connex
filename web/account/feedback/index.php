<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = current_user();
$categories = ['idea' => 'Idee / Wunsch', 'bug' => 'Fehler melden', 'report' => 'Inhalt melden', 'other' => 'Sonstiges'];
$error = '';
$category = input('category', 'idea');
$message = '';

if (is_post() && rate_limited('feedback', 30, 3600)) {
    $error = 'Du hast gerade sehr viel Feedback geschickt. Bitte versuch es später noch einmal.';
} elseif (is_post()) {
    $message = input('message');
    $contact = input('contact');
    if (!isset($categories[$category])) {
        $category = 'other';
    }
    if (str_len($message) < 5 || str_len($message) > 3000) {
        $error = 'Bitte beschreibe dein Anliegen (5–3000 Zeichen).';
    } elseif (!empty($_POST['website'])) {
        $error = 'Spam erkannt.'; // honeypot
    } elseif (($_SESSION['feedback_at'] ?? 0) > time() - 30) {
        $error = 'Bitte warte kurz, bevor du erneut Feedback sendest.';
    } else {
        q_exec(
            'INSERT INTO feedback (user_id, category, message, contact, created_at) VALUES (?, ?, ?, ?, ?)',
            [$user ? (int) $user['id'] : null, $category, $message, $contact === '' ? null : str_cut($contact, 180), time()]
        );
        $_SESSION['feedback_at'] = time();
        flash('success', 'Danke für dein Feedback! 💬');
        redirect($user ? url('/home/') : url('/'));
    }
}

layout_start('Feedback', ['narrow' => true, 'back' => url($user ? '/home/app/' : '/')]);
?>
<div class="page-head"><div><h1>Feedback</h1><p>Was können wir an CONNEX besser machen?</p></div></div>
<div class="panel">
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <div class="field">
            <span class="label">Worum geht es?</span>
            <div class="chips wrap" role="radiogroup">
                <?php foreach ($categories as $key => $label): ?>
                    <label class="segmented" style="padding:0;background:none;position:relative"><input type="radio" name="category" value="<?= e($key) ?>" <?= $category === $key ? 'checked' : '' ?>><span class="chip"><?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field">
            <label for="message">Deine Nachricht</label>
            <textarea id="message" name="message" maxlength="3000" rows="6" data-autogrow data-counter="#fb-count" required><?= e($message) ?></textarea>
            <p class="hint" id="fb-count"></p>
        </div>
        <?php if (!$user): ?>
            <div class="field">
                <label for="contact">Kontakt für Rückfragen <span class="muted">(optional)</span></label>
                <input type="text" id="contact" name="contact" maxlength="180" placeholder="E-Mail oder Name">
            </div>
        <?php endif; ?>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <button class="btn btn-block">Feedback senden</button>
    </form>
</div>
<style>
    .chips .segmented input:checked + .chip { background: var(--brand); border-color: var(--brand); color: #fff; }
    .chips .segmented input:focus-visible + .chip { outline: 2px solid var(--brand); outline-offset: 2px; }
</style>
<?php layout_end();
