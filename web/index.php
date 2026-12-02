<?php
/**
 * Start page (public). Guests can sign in right here; signed-in people get "Zur App".
 * Was web/index.html — PHP now, because a login form needs the session's CSRF token.
 */
require __DIR__ . '/includes/bootstrap.php';

$user = current_user();
send_csp();
?>
<!DOCTYPE html>
<html lang="de" data-theme="system">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>CONNEX @ LBS1 Salzburg</title>
    <meta name="description" content="CONNEX – Das digitale Netzwerk der LBS1 Salzburg. Feed, Chat, Lernmaterial und Stundenplan in einer App.">
    <meta name="theme-color" content="#8f0c2e" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#14090c" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="CONNEX">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta property="og:title" content="CONNEX @ LBS1 Salzburg">
    <meta property="og:description" content="Das digitale Netzwerk der LBS1 Salzburg.">
    <meta property="og:image" content="/assets/icons/icon-512.png">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" href="/assets/icons/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="/assets/css/home.css?v=<?= APP_VERSION ?>">
    <script nonce="<?= e(csp_nonce()) ?>">addEventListener('beforeinstallprompt',function(e){e.preventDefault();window.__bip=e;});if('serviceWorker' in navigator){navigator.serviceWorker.register('/sw.js',{scope:'/'}).catch(function(){});}</script>
    <script src="/assets/js/app.js?v=<?= APP_VERSION ?>" defer></script>
</head>

<body class="landing" data-csrf="<?= e(csrf_token()) ?>">
    <header class="topbar">
        <div class="header">
            <a href="/" class="logo"><img class="logo-mark" src="/assets/icons/icon.svg" alt="" width="44" height="44"><span class="logo-text">CONNEX<small>LBS1 Salzburg</small></span></a>
            <nav aria-label="Hauptnavigation">
                <a href="/" class="active">Startseite</a>
                <a href="#bereiche">Bereiche</a>
                <a href="#vision">Die Vision</a>
                <a href="/legal/">Rechtliches</a>
            </nav>
            <a href="<?= $user ? '/home/' : '#login' ?>" class="login"><?= $user ? 'Zur App' : 'Anmelden' ?></a>
        </div>
    </header>

    <header class="appbar">
        <span class="appbar-logo" aria-hidden="true"><img src="/assets/icons/icon.svg" alt="" width="34" height="34"></span>
        <h1 class="appbar-title">CONNEX</h1>
        <div class="appbar-actions">
            <a class="appbar-btn login" href="<?= $user ? '/home/' : '#login' ?>" style="width:auto;padding:0 14px;border-radius:999px;font-size:14px"><?= $user ? 'Zur App' : 'Anmelden' ?></a>
        </div>
    </header>

    <main>
        <section class="welcome hero">
            <small>Das digitale Netzwerk der LBS1 Salzburg</small>
            <h1>Willkommen bei CONNEX</h1>
            <p>
                Dein zentraler Ort für Schule, Lernen und Austausch.
                Hier findest du wichtige Informationen, digitale Angebote
                und alles, was dich mit der Schulgemeinschaft verbindet.
            </p>
            <?php if ($user): ?>
                <div><a href="/home/" class="button">Zur App &rarr;</a></div>
            <?php else: ?>
                <div><a href="/account/register/" class="button">Kostenlos registrieren</a></div>
            <?php endif; ?>
        </section>

        <?php if ($user): ?>
        <section class="panel landing-login">
            <div class="landing-login-head"><?= avatar($user) ?><div><strong>Hallo, <?= e($user['display_name']) ?>!</strong><p class="muted small">Du bist angemeldet.</p></div></div>
            <a class="btn btn-block" href="/home/">Zur App &rarr;</a>
        </section>
        <?php else: ?>
        <section class="panel landing-login" id="login">
            <h2>Anmelden</h2>
            <?php if (ms_enabled()): ?>
                <a class="btn btn-block ms-btn" href="<?= e(url('/account/microsoft/', ['go' => 'login'])) ?>"><?= ms_logo() ?> Mit Microsoft anmelden</a>
                <p class="ms-or"><span>oder mit Benutzername und Passwort</span></p>
            <?php endif; ?>
            <form method="post" action="/account/login/" class="form">
                <?= csrf_field() ?>
                <input type="hidden" name="next" value="/home/">
                <div class="field">
                    <label for="login">Benutzername oder E-Mail</label>
                    <input type="text" id="login" name="login" autocomplete="username" autocapitalize="none" required>
                </div>
                <div class="field">
                    <label for="password">Passwort</label>
                    <input type="password" id="password" name="password" autocomplete="current-password" required>
                </div>
                <button class="btn btn-block<?= ms_enabled() ? ' btn-secondary' : '' ?>" type="submit">Anmelden</button>
            </form>
            <p class="auth-foot"><a href="/account/forgot-password/">Passwort vergessen?</a> · <a href="/account/register/">Konto erstellen</a></p>
        </section>
        <?php endif; ?>

        <section class="section" id="bereiche">
            <h2 class="section-title">Deine Bereiche</h2>
            <div class="grid">
                <a href="/home/" class="card">
                    <span class="tile-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 10.5 12 3l9 7.5"/><path d="M5 9.5V21h14V9.5"/><path d="M10 21v-6h4v6"/></svg></span>
                    <h3>Feed</h3>
                    <p>Neuigkeiten, Fragen und Beiträge aus deiner Schulgemeinschaft.</p>
                    <span class="link">Feed öffnen &rarr;</span>
                </a>
                <a href="/home/app/assets/" class="card">
                    <span class="tile-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 4.5A1.5 1.5 0 0 1 5.5 3H20v15H5.5A1.5 1.5 0 0 0 4 19.5z"/><path d="M4 19.5A1.5 1.5 0 0 0 5.5 21H20v-3"/></svg></span>
                    <h3>Lernen</h3>
                    <p>Lernmaterialien und digitale Lernangebote. Hochgeladen von Lehrkräften und Schülern.</p>
                    <span class="link">Lernbereich öffnen &rarr;</span>
                </a>
                <a href="/home/app/lernhilfe/" class="card">
                    <span class="tile-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3z"/></svg></span>
                    <h3>Lernhilfe via Videocall</h3>
                    <p>Lerne mit Lehrkräften oder Mitschüler:innen in Videocalls.</p>
                    <span class="link">Lernhilfe öffnen &rarr;</span>
                </a>
                <a href="/home/app/mylbs/friends/chat/" class="card">
                    <span class="tile-icon"><svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L4 20l1-4.6A8 8 0 1 1 21 12z"/></svg></span>
                    <h3>Chat</h3>
                    <p>Tausch dich privat mit Freund:innen und Lehrkräften aus.</p>
                    <span class="link">Chat öffnen &rarr;</span>
                </a>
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
    </main>

    <footer class="site-footer" style="display:block">
        <div class="footer">
            <span>CONNEX @ LBS1 Salzburg</span>
            <span class="footer-links">
                <a href="/legal/impressum/">Impressum</a>
                <a href="/legal/datenschutz/">Datenschutz</a>
                <a href="/legal/terms-of-service/">Nutzungsbedingungen</a>
                <a href="/account/feedback/">Feedback</a>
            </span>
            <a href="https://connex.schule/" target="_blank" rel="noopener">made by Andreas Astner</a>
        </div>
    </footer>
</body>

</html>
