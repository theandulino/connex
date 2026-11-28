<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

layout_start('Impressum', ['back' => url('/legal/')]);
?>
<article class="text-section">
    <h1>Impressum</h1>
    <p class="muted small">Informationen und Offenlegung gemäß § 5 ECG, § 14 UGB und § 25 MedienG.</p>

    <h2>Medieninhaber und Betreiber</h2>
    <p>
        Andreas Astner<br>
        Alpfahrt 63/3<br>
        5500 Bischofshofen, Österreich
    </p>

    <h2>Kontakt</h2>
    <p>
        E-Mail: info@infinisync.at<br>
        Web: <a href="https://connex.schule/" target="_blank" rel="noopener">connex.schule</a>
    </p>

    <h2>Projekt</h2>
    <p>
        CONNEX ist ein Schulprojekt, hier für die Schulgemeinschaft der <?= e(school('name', 'jeweiligen Schule')) ?>.
        Die Plattform ist kein offizielles Angebot der Schule.
    </p>

    <h2>Grundlegende Richtung</h2>
    <p>Digitale Lern- und Vernetzungsplattform für Schüler:innen und Lehrkräfte der <?= e(school('name', 'Schule')) ?>: Austausch, Lernmaterialien und Organisation des Schulalltags.</p>

    <h2>Haftung für Inhalte</h2>
    <p>
        Beiträge, Kommentare, Nachrichten und hochgeladene Materialien stammen von den jeweiligen Nutzer:innen.
        Für diese Inhalte sind die Verfasser:innen verantwortlich. Rechtswidrige Inhalte werden nach Kenntnis
        umgehend entfernt – melde sie bitte über das <a href="<?= e(url('/account/feedback/')) ?>">Feedback-Formular</a>.
    </p>

    <h2>Haftung für Links</h2>
    <p>Für Inhalte externer Websites, auf die verlinkt wird, sind ausschließlich deren Betreiber verantwortlich.</p>
</article>
<?php layout_end();
