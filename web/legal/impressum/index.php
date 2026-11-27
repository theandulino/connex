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
        <span class="placeholder">[Straße und Hausnummer]</span><br>
        <span class="placeholder">[PLZ] [Ort]</span>, Österreich
    </p>

    <h2>Kontakt</h2>
    <p>
        E-Mail: <span class="placeholder">[kontakt@example.at]</span><br>
        Web: <a href="https://infinisync.at/" target="_blank" rel="noopener">infinisync.at</a>
    </p>

    <h2>Projekt</h2>
    <p>
        CONNEX ist ein Schulprojekt für die Gemeinschaft der Landesberufsschule 1 Salzburg (LBS1).
        Die Plattform ist <span class="placeholder">[kein offizielles Angebot der Schule / ein Angebot in Kooperation mit der LBS1 – bitte zutreffendes eintragen]</span>.
    </p>

    <h2>Grundlegende Richtung</h2>
    <p>Digitale Lern- und Vernetzungsplattform für Schüler:innen und Lehrkräfte der LBS1 Salzburg: Austausch, Lernmaterialien und Organisation des Schulalltags.</p>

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
