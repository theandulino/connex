<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$admins = q_all("SELECT username, display_name, role, avatar_color, avatar FROM users WHERE role IN ('admin', 'teacher') AND banned = 0 ORDER BY role, display_name LIMIT 30");
$signedIn = current_user() !== null;

layout_start('Verantwortliche', ['back' => url('/legal/')]);
?>
<article class="text-section">
    <h1>Verantwortliche</h1>

    <h2>Projektleitung &amp; Entwicklung</h2>
    <p>
        <strong>Andreas Astner</strong><br>
        Konzept, Design und Entwicklung von CONNEX<br>
        <a href="https://connex.schule/" target="_blank" rel="noopener">connex.schule</a>
    </p>

    <h2>Ansprechperson an der Schule</h2>
    <p><span class="placeholder">[Name der betreuenden Lehrkraft]</span><br><?= e(school('name', 'Schule')) ?></p>

    <h2>Moderation</h2>
    <?php if ($signedIn && $admins): ?>
        <p>Diese Personen kümmern sich um die Plattform und helfen dir bei Fragen:</p>
        <ul>
            <?php foreach ($admins as $a): ?>
                <li><a href="<?= e(profile_url($a)) ?>"><?= e($a['display_name']) ?></a> – <?= e(ROLE_LABELS[$a['role']]) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p>Die Admins und Lehrkräfte von CONNEX siehst du nach der Anmeldung hier.</p>
    <?php endif; ?>

    <h2>Kontakt</h2>
    <p>Fragen, Ideen oder Probleme? Schreib uns über das <a href="<?= e(url('/account/feedback/')) ?>">Feedback-Formular</a>.</p>
</article>
<?php layout_end();
