<?php
/**
 * Start page. At a school's address: that school's welcome page.
 * At connex.schule itself: the platform — which schools use CONNEX, and how a school joins.
 */
require __DIR__ . '/includes/bootstrap.php';

$schools = PLATFORM_MODE ? schools_active() : [];
$name = PLATFORM_MODE ? '' : school('name', 'deiner Schule');
$title = PLATFORM_MODE ? 'CONNEX – das digitale Netzwerk für Schulen' : 'CONNEX @ ' . $name;
$desc = PLATFORM_MODE
    ? 'CONNEX verbindet Schüler:innen und Lehrkräfte: Feed, Chat, Lernmaterial, Termine und Stundenplan in einer App – für jede Schule mit eigener Adresse.'
    : 'CONNEX – Das digitale Netzwerk der ' . $name . '. Feed, Chat, Lernmaterial und Stundenplan in einer App.';
$css = url('/assets/css/home.css') . '?v=' . APP_VERSION;
$js = url('/assets/js/app.js') . '?v=' . APP_VERSION;

/** One feature tile. */
function landing_card(string $href, string $svg, string $title, string $text, string $link = ''): string
{
    $tag = $href !== '' ? 'a href="' . e($href) . '"' : 'div';
    return '<' . $tag . ' class="card"><span class="tile-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $svg . '</svg></span>'
        . '<h3>' . e($title) . '</h3><p>' . e($text) . '</p>' . ($link !== '' ? '<span class="link">' . e($link) . ' &rarr;</span>' : '')
        . '</' . ($href !== '' ? 'a' : 'div') . '>';
}

$ic = [
    'home' => '<path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/>',
    'book' => '<path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H20v15H5.5A1.5 1.5 0 0 0 4 19.5z"/><path d="M4 19.5A1.5 1.5 0 0 0 5.5 21H20v-3"/>',
    'video' => '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/>',
    'chat' => '<path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/>',
    'cal' => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
    'shield' => '<path d="M12 3 4 6v6c0 4.5 3.4 8.3 8 9 4.6-.7 8-4.5 8-9V6z"/><path d="m9 12 2 2 4-4"/>',
    'school' => '<path d="m3 9 9-5 9 5-9 5z"/><path d="M7 11.5V16c0 1.5 2.2 3 5 3s5-1.5 5-3v-4.5"/>',
];
?>
<!DOCTYPE html>
<html lang="de" data-theme="system">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= e($title) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta name="theme-color" content="#8f0c2e" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#14090c" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="CONNEX">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta property="og:title" content="<?= e($title) ?>">
    <meta property="og:description" content="<?= e($desc) ?>">
    <meta property="og:image" content="<?= e(url('/assets/icons/icon-512.png')) ?>">
    <link rel="manifest" href="<?= e(url('/manifest.php')) ?>">
    <link rel="icon" href="<?= e(url('/assets/icons/icon.svg')) ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="<?= e(url('/assets/icons/apple-touch-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e($css) ?>">
    <?php if (!PLATFORM_MODE): ?>
    <script nonce="<?= e(csp_nonce()) ?>">addEventListener('beforeinstallprompt',function(e){e.preventDefault();window.__bip=e;});if('serviceWorker' in navigator){navigator.serviceWorker.register('/sw.js',{scope:'/'}).catch(function(){});}</script>
    <?php endif; ?>
    <script src="<?= e($js) ?>" defer></script>
</head>

<body class="landing">
    <header class="topbar">
        <div class="header">
            <a href="/" class="logo"><img class="logo-mark" src="/assets/icons/icon.svg" alt="" width="44" height="44"><span class="logo-text">CONNEX<small><?= e(PLATFORM_MODE ? 'für Schulen' : $name) ?></small></span></a>
            <nav aria-label="Hauptnavigation">
                <a href="/" class="active">Startseite</a>
                <?php if (PLATFORM_MODE): ?>
                    <a href="#schulen">Schulen</a>
                    <a href="#funktionen">Funktionen</a>
                    <a href="/schule-anmelden/">Schule anmelden</a>
                <?php else: ?>
                    <a href="#bereiche">Bereiche</a>
                    <a href="#vision">Die Vision</a>
                <?php endif; ?>
                <a href="/legal/">Rechtliches</a>
            </nav>
            <?php if (PLATFORM_MODE): ?>
                <a href="#schulen" class="login">Zu meiner Schule</a>
            <?php else: ?>
                <a href="/account/login/" class="login">Anmelden</a>
            <?php endif; ?>
        </div>
    </header>

    <header class="appbar">
        <span class="appbar-logo" aria-hidden="true"><img src="/assets/icons/icon.svg" alt="" width="34" height="34"></span>
        <h1 class="appbar-title">CONNEX</h1>
        <div class="appbar-actions">
            <?php if (PLATFORM_MODE): ?>
                <a class="appbar-btn login" href="#schulen" style="width:auto;padding:0 14px;border-radius:999px;font-size:14px">Meine Schule</a>
            <?php else: ?>
                <a class="appbar-btn login" href="/account/login/" style="width:auto;padding:0 14px;border-radius:999px;font-size:14px">Anmelden</a>
            <?php endif; ?>
        </div>
    </header>

    <main>
<?php if (PLATFORM_MODE): ?>
        <section class="welcome hero">
            <small>Das digitale Netzwerk für Schulen</small>
            <h1>CONNEX für deine Schule</h1>
            <p>
                Feed, Chat, Lernmaterial, Termine, Stundenplan und Videocalls – in einer App,
                ohne Werbung und ohne Tracking. Jede Schule bekommt ihre eigene Adresse
                und ihre eigenen, getrennten Daten.
            </p>
            <div>
                <a href="/schule-anmelden/" class="button">Schule anmelden</a>
                <a href="#schulen" class="button ghost">Zu meiner Schule</a>
            </div>
        </section>

        <section class="section" id="schulen">
            <h2 class="section-title">Schulen mit CONNEX</h2>
            <?php if (!$schools): ?>
                <p class="muted">Noch keine Schulen.</p>
            <?php else: ?>
                <div class="grid">
                    <?php foreach ($schools as $s): ?>
                        <?= landing_card(school_url($s) . '/', $ic['school'], $s['name'], ($s['city'] !== '' ? $s['city'] . ' · ' : '') . $s['slug'] . '.' . platform_domain(), 'Öffnen') ?>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <p class="muted small" style="margin-top:14px">Deine Schule ist nicht dabei? <a href="/schule-anmelden/">Hier anmelden</a> – eine Lehrkraft oder die Schulleitung kann CONNEX für die Schule anfragen.</p>
        </section>

        <section class="section" id="funktionen">
            <h2 class="section-title">Was CONNEX kann</h2>
            <div class="grid">
                <?= landing_card('', $ic['home'], 'Feed', 'Neuigkeiten, Fragen und Ankündigungen der Schulgemeinschaft.') ?>
                <?= landing_card('', $ic['chat'], 'Chat', 'Privat, in Klassen- und Gruppenchats – mit Fotos, Sprachnachrichten und Reaktionen.') ?>
                <?= landing_card('', $ic['book'], 'Lernen', 'Lernmaterial, Karteikarten, Arbeitsblätter zum Ausfüllen und ein Notenrechner.') ?>
                <?= landing_card('', $ic['cal'], 'Termine & Stundenplan', 'Hausaufgaben und Tests pro Klasse, Stundenplan aus WebUntis mit Push bei Änderungen.') ?>
                <?= landing_card('', $ic['video'], 'Lernhilfe', 'Videocalls mit Lern-Timer für gemeinsames Lernen.') ?>
                <?= landing_card('', $ic['shield'], 'Getrennt & sicher', 'Jede Schule hat ihre eigenen Daten. Keine Werbung, kein Tracking, Passwörter für WebUntis werden nie gespeichert.') ?>
            </div>
        </section>
<?php else: ?>
        <section class="welcome hero">
            <small>Das digitale Netzwerk der <?= e($name) ?></small>
            <h1>Willkommen bei CONNEX</h1>
            <p>
                Dein zentraler Ort für Schule, Lernen und Austausch.
                Hier findest du wichtige Informationen, digitale Angebote
                und alles, was dich mit der Schulgemeinschaft verbindet.
            </p>
            <div data-guest-only>
                <a href="/account/register/" class="button">Kostenlos registrieren</a>
                <a href="/account/login/" class="button ghost">Anmelden</a>
            </div>
            <div data-user-only hidden>
                <a href="/home/" class="button">Zur App &rarr;</a>
            </div>
        </section>

        <section class="panel install-card web-only">
            <div class="tile-icon" style="margin:0">
                <svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="7" y="2" width="10" height="20" rx="2"/><path d="M11 18h2"/></svg>
            </div>
            <div class="grow">
                <strong>CONNEX als App installieren</strong>
                <p class="muted small">Direkt vom Home-Bildschirm starten – schnell, im Vollbild und auch offline.</p>
                <p class="muted small ios-hint" hidden>iPhone/iPad: Tippe unten auf <strong>Teilen</strong> und dann auf <strong>„Zum Home-Bildschirm“</strong>.</p>
            </div>
            <button class="btn btn-sm" data-install hidden>Installieren</button>
            <a class="btn btn-sm" href="/install/" data-install-help>So geht's</a>
        </section>

        <section class="section" id="bereiche">
            <h2 class="section-title">Deine Bereiche</h2>
            <div class="grid">
                <?= landing_card('/home/', $ic['home'], 'Feed', 'Neuigkeiten, Fragen und Beiträge aus deiner Schulgemeinschaft.', 'Feed öffnen') ?>
                <?= landing_card('/home/app/assets/', $ic['book'], 'Lernen', 'Lernmaterialien und digitale Lernangebote. Hochgeladen von Lehrkräften und Schülern.', 'Lernbereich öffnen') ?>
                <?= landing_card('/home/app/lernhilfe/', $ic['video'], 'Lernhilfe via Videocall', 'Lerne mit Lehrkräften oder Mitschüler:innen in Videocalls.', 'Lernhilfe öffnen') ?>
                <?= landing_card('/home/app/mylbs/friends/chat/', $ic['chat'], 'Chat', 'Tausch dich privat mit Freund:innen und Lehrkräften aus.', 'Chat öffnen') ?>
            </div>
        </section>

        <section class="text-section" id="vision">
            <h2>Die Vision</h2>
            <p>
                CONNEX soll Schüler:innen helfen, besser zu lernen, sich zu vernetzen und den Schulalltag zu erleichtern.
                Die Plattform soll die Schulgemeinschaft stärken und den Austausch zwischen Schüler:innen fördern.
            </p>
            <p class="muted small">Keine Werbung, kein Tracking – nur ein Sitzungs-Cookie zum Angemeldet-Bleiben.</p>
        </section>
<?php endif; ?>
    </main>

    <footer class="site-footer" style="display:block">
        <div class="footer">
            <span><?= e(PLATFORM_MODE ? 'CONNEX · ' . platform_domain() : 'CONNEX @ ' . $name) ?></span>
            <span class="footer-links">
                <a href="/legal/impressum/">Impressum</a>
                <a href="/legal/datenschutz/">Datenschutz</a>
                <a href="/legal/terms-of-service/">Nutzungsbedingungen</a>
                <?php if (!PLATFORM_MODE): ?><a href="/account/feedback/">Feedback</a><?php endif; ?>
            </span>
            <a href="https://connex.schule/" target="_blank" rel="noopener">made by Andreas Astner</a>
        </div>
    </footer>
</body>

</html>
