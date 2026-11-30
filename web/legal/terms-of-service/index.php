<?php
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

layout_start('Nutzungsbedingungen', ['back' => url('/legal/')]);
?>
<article class="text-section">
    <h1>Nutzungsbedingungen</h1>
    <p class="muted small">Stand: <?= e(date('m/Y')) ?></p>

    <h2>1. Worum es geht</h2>
    <p>CONNEX ist die digitale Plattform der Schulgemeinschaft der LBS1 Salzburg. Mit der Registrierung akzeptierst du diese Regeln.</p>

    <h2>2. Dein Konto</h2>
    <ul>
        <li>Verwende deinen echten Namen und gib dein Passwort nicht weiter.</li>
        <li>Ein Konto pro Person. Konten von Lehrkräften werden von Admins als solche markiert.</li>
        <li>Du kannst dein Konto jederzeit selbst löschen.</li>
    </ul>

    <h2>3. Gutes Miteinander</h2>
    <p>Auf CONNEX sind nicht erlaubt:</p>
    <ul>
        <li>Beleidigungen, Mobbing, Drohungen oder Diskriminierung</li>
        <li>Inhalte, die gewaltverherrlichend, pornografisch, extremistisch oder anderweitig rechtswidrig sind</li>
        <li>Fotos, Videos oder private Daten anderer Personen ohne deren Zustimmung</li>
        <li>Spam, Werbung und Kettenbriefe</li>
        <li>Prüfungsangaben oder Lösungen, die eine Lehrkraft nicht freigegeben hat</li>
    </ul>

    <h2>4. Lernmaterialien und Urheberrecht</h2>
    <p>
        Lade nur Materialien hoch, die du selbst erstellt hast oder teilen darfst. Mit dem Hochladen erlaubst du anderen
        Mitgliedern, das Material für schulische Zwecke zu verwenden. Urheberrechtlich geschützte Werke (z. B. eingescannte Schulbücher) sind nicht erlaubt.
    </p>

    <h2>5. Moderation</h2>
    <p>
        Admins dürfen Inhalte, die gegen diese Regeln verstoßen, entfernen und Konten sperren. Melde Verstöße über das
        <a href="<?= e(url('/account/feedback/')) ?>">Feedback-Formular</a> (Kategorie „Inhalt melden“). Bei schweren Verstößen wird die Schule informiert.
    </p>

    <h2>6. Sperre und Löschung von Konten</h2>
    <p>
        Bei Verstößen gegen diese Regeln können Admins Inhalte entfernen und dein Konto vorübergehend oder dauerhaft sperren;
        bei schweren oder wiederholten Verstößen kann das Konto gelöscht werden. Du kannst dein Konto jederzeit selbst in den
        <a href="<?= e(url('/home/app/mylbs/settings/')) ?>">Einstellungen</a> löschen – dann werden auch deine Inhalte entfernt.
    </p>

    <h2>7. Verfügbarkeit und Haftung</h2>
    <p>
        CONNEX ist ein kostenloses Schulprojekt. Wir bemühen uns um einen stabilen Betrieb, können aber keine ständige Verfügbarkeit
        und keine Fehlerfreiheit garantieren. Sichere wichtige Dateien auch selbst. Für Inhalte, die Mitglieder einstellen, sind die jeweiligen
        Verfasser:innen verantwortlich. Wir haften nur für Schäden, die wir vorsätzlich oder grob fahrlässig verursacht haben, sowie für
        Personenschäden; gesetzliche Ansprüche, die nicht ausgeschlossen werden können, bleiben unberührt.
    </p>

    <h2>8. Änderungen</h2>
    <p>Diese Bedingungen können angepasst werden. Über wesentliche Änderungen informieren wir auf der Plattform.</p>

    <h2>9. Anwendbares Recht</h2>
    <p>Es gilt österreichisches Recht. Zwingende Verbraucherschutzbestimmungen deines Wohnsitzstaates bleiben unberührt.</p>
</article>
<?php layout_end();
