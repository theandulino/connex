<?php
/**
 * Shared page shell.
 * Desktop: top navigation bar + footer.
 * Mobile:  native-style app bar on top + bottom tab bar (like an installed app).
 */
declare(strict_types=1);

function avatar(array $user, string $size = 'md'): string
{
    $name = trim((string) ($user['display_name'] ?? $user['username'] ?? '?'));
    $parts = preg_split('/\s+/u', $name) ?: [$name];
    $initials = '';
    foreach (array_slice($parts, 0, 2) as $p) {
        $initials .= function_exists('mb_substr') ? mb_strtoupper(mb_substr($p, 0, 1)) : strtoupper(substr($p, 0, 1));
    }
    $color = preg_match('/^#[0-9a-f]{6}$/i', (string) ($user['avatar_color'] ?? '')) ? $user['avatar_color'] : '#8f0c2e';
    $online = isset($user['last_seen']) && is_online($user) ? '<i class="online-dot" title="online"></i>' : '';
    $pic = (string) ($user['avatar'] ?? '');
    $inner = $pic !== '' && preg_match(IMAGE_NAME_RE, $pic)
        ? '<img src="' . e(avatar_url($pic)) . '" alt="" loading="lazy" decoding="async">'
        : e($initials ?: '?');
    return '<span class="avatar avatar-' . e($size) . '" style="--avatar:' . e($color) . '" aria-hidden="true">' . $inner . $online . '</span>';
}

function profile_url(array $user): string
{
    return url('/home/app/mylbs/profile/', ['u' => $user['username']]);
}

function role_badge(array $user): string
{
    if ($user['role'] === 'user') {
        return '';
    }
    return '<span class="badge badge-' . e($user['role']) . '">' . e(ROLE_LABELS[$user['role']] ?? $user['role']) . '</span>';
}

function empty_state(string $icon, string $title, string $text = '', string $buttonHtml = ''): string
{
    return '<div class="empty">' . icon($icon, 'empty-icon') . '<h3>' . e($title) . '</h3>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . $buttonHtml . '</div>';
}

/**
 * @param array{active?:string, back?:string, action?:string, body_class?:string, narrow?:bool, description?:string, live?:bool, topics?:list<string>} $o  topics: kinds of content this page shows (see live_topic())  live=false: page does not refresh itself
 */
function layout_start(string $title, array $o = []): void
{
    $user   = current_user();
    $active = $o['active'] ?? '';
    $theme  = $user['theme'] ?? 'system';
    $navStyle = ($user['nav_style'] ?? 'glass') === 'normal' ? 'normal' : 'glass';
    $full   = $title === 'CONNEX' ? 'CONNEX @ LBS1 Salzburg' : $title . ' · CONNEX';
    $desc   = $o['description'] ?? 'CONNEX – Das digitale Netzwerk der LBS1 Salzburg';

    // Class group and teachers' group follow class and role (checked once per session, class and role).
    if ($user && ($_SESSION['chat_class'] ?? null) !== $user['class_name'] . '|' . $user['role']) {
        chat_sync_class($user);
        $_SESSION['chat_class'] = $user['class_name'] . '|' . $user['role'];
    }
    $unread  = $user ? unread_count((int) $user['id']) : 0;
    $pending = $user ? pending_requests_count((int) $user['id']) : 0;

    $nav = $user ? [
        'feed'    => ['/home/', 'home', 'Feed'],
        'apps'    => ['/home/app/', 'grid', 'Bereiche'],
        'chat'    => ['/home/app/mylbs/friends/chat/', 'chat', 'Chat'],     // chats + friends (like WhatsApp)
        'me'      => ['/home/app/mylbs/', 'user', 'MyLBS'],
    ] : [];
    $badges = ['chat' => $unread + $pending];
    $active = $active === 'friends' ? 'chat' : $active;

    $bodyClass = trim(($o['body_class'] ?? '') . ($user ? ' has-tabbar' : ' is-guest'));
    send_csp();
    ?>
<!DOCTYPE html>
<html lang="de" data-theme="<?= e($theme) ?>" data-nav="<?= e($navStyle) ?>" class="enter">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, interactive-widget=resizes-content">
    <?php /* Android browser: with viewport-fit=cover Chrome draws the page behind the system navigation bar
             without telling how tall it is, so bottom bars (chat message field) end up behind it.
             Only the installed app (standalone) needs "cover". */ ?>
    <script nonce="<?= e(csp_nonce()) ?>">if(/Android/i.test(navigator.userAgent)&&!matchMedia('(display-mode: standalone)').matches&&!matchMedia('(display-mode: fullscreen)').matches){document.querySelector('meta[name=viewport]').content='width=device-width, initial-scale=1, interactive-widget=resizes-content';}</script>
    <title><?= e($full) ?></title>
    <meta name="description" content="<?= e($desc) ?>">
    <meta name="theme-color" content="#8f0c2e" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#14090c" media="(prefers-color-scheme: dark)">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="CONNEX">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="format-detection" content="telephone=no">
    <link rel="manifest" href="<?= e(url('/manifest.webmanifest')) ?>">
    <link rel="icon" href="<?= e(url('/assets/icons/icon.svg')) ?>" type="image/svg+xml">
    <link rel="apple-touch-icon" href="<?= e(url('/assets/icons/apple-touch-icon.png')) ?>">
    <link rel="stylesheet" href="<?= e(url('/assets/css/home.css')) ?>?v=<?= APP_VERSION ?>">
    <script nonce="<?= e(csp_nonce()) ?>">addEventListener('beforeinstallprompt',function(e){e.preventDefault();window.__bip=e;});if('serviceWorker' in navigator){navigator.serviceWorker.register('<?= e(url('/sw.js')) ?>',{scope:'<?= e(url('/')) ?>'}).catch(function(){});}</script>
    <script src="<?= e(url('/assets/js/app.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
</head>
<?php $live = $user && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ($o['live'] ?? true); ?>
<body class="<?= e($bodyClass) ?>"<?= $user ? ' data-uid="' . (int) $user['id'] . '"' : '' ?> data-csrf="<?= e(csrf_token()) ?>" data-base="<?= e(rtrim(url('/'), '/')) ?>"<?= $live ? ' data-live="1" data-rev="' . e(live_rev((int) $user['id'])) . '" data-topics="' . e(implode(',', $o['topics'] ?? ['*'])) . '"' : '' ?><?= $user && live_ws_enabled() ? ' data-ws="' . e(live_ws_url((int) $user['id'])) . '"' : '' ?>>
<a class="skip-link" href="#main">Zum Inhalt springen</a>

<header class="topbar">
    <div class="header">
        <a href="<?= e(url($user ? '/home/' : '/')) ?>" class="logo"><img class="logo-mark" src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="" width="44" height="44"><span class="logo-text">CONNEX<small>LBS1 Salzburg</small></span></a>
        <nav class="topnav" aria-label="Hauptnavigation">
            <?php if ($user): foreach ($nav as $key => [$href, $ic, $label]): ?>
                <a href="<?= e(url($href)) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
                    <?= e($label) ?><?php if (($badges[$key] ?? 0) > 0): ?><span class="count" data-badge="<?= e($key) ?>"><?= (int) $badges[$key] ?></span><?php endif; ?>
                </a>
            <?php endforeach; else: ?>
                <a href="<?= e(url('/')) ?>">Startseite</a>
                <a href="<?= e(url('/legal/')) ?>">Rechtliches</a>
            <?php endif; ?>
        </nav>
        <?php if ($user): ?>
            <a href="<?= e(url('/home/app/mylbs/')) ?>" class="me-link" title="MyLBS"><?= avatar($user, 'sm') ?><span><?= e($user['display_name']) ?></span></a>
        <?php else: ?>
            <a href="<?= e(url('/account/login/')) ?>" class="login">Anmelden</a>
        <?php endif; ?>
    </div>
</header>

<header class="appbar">
    <?php if (!empty($o['back'])): ?>
        <a class="appbar-btn" href="<?= e($o['back']) ?>" data-back aria-label="Zurück"><?= icon('back') ?></a>
    <?php else: ?>
        <a class="appbar-logo" href="<?= e(url($user ? '/home/' : '/')) ?>" aria-label="CONNEX"><img src="<?= e(url('/assets/icons/icon.svg')) ?>" alt="" width="34" height="34"></a>
    <?php endif; ?>
    <h1 class="appbar-title"><?= e($title === 'CONNEX' ? 'CONNEX' : $title) ?></h1>
    <div class="appbar-actions">
        <?= $o['action'] ?? '' ?>
        <?php if (!$user && empty($o['action'])): ?>
            <a class="appbar-btn" href="<?= e(url('/account/login/')) ?>" aria-label="Anmelden"><?= icon('user') ?></a>
        <?php endif; ?>
    </div>
</header>

<div id="live-announcement">
<?php foreach (announcements_for($user) as [$annFor, $ann]): ?>
    <div class="announcement"><?= icon('bell') ?><span><?= $annFor !== '' ? '<strong>' . e($annFor) . ':</strong> ' : '' ?><?= rich_text($ann) ?></span></div>
<?php endforeach; ?>
</div>

<div class="toasts" aria-live="polite">
    <?php foreach (is_live_request() ? [] : take_flashes() as $f): ?>
        <div class="toast toast-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
</div>

<?php if ($user && !is_live_request()): ?><?= sanction_popup_html($user) ?><?php endif; ?>

<main id="main" class="<?= !empty($o['narrow']) ? 'narrow' : '' ?>">
<?php
    if ($user) {
        $GLOBALS['__tabbar'] = [$nav, $active, $badges];
    }
}

function layout_end(): void
{
    ?>
</main>

<footer class="site-footer">
    <div class="footer">
        <span>CONNEX @ LBS1 Salzburg</span>
        <span class="footer-links">
            <a href="<?= e(url('/legal/impressum/')) ?>">Impressum</a>
            <a href="<?= e(url('/legal/datenschutz/')) ?>">Datenschutz</a>
            <a href="<?= e(url('/help/')) ?>">Hilfe</a>
        </span>
        <a href="https://connex.schule/" target="_blank" rel="noopener">made by Andreas Astner</a>
    </div>
</footer>

<?php if (!empty($GLOBALS['__tabbar'])): [$nav, $active, $badges] = $GLOBALS['__tabbar']; ?>
<?php $tabIndex = array_search($active, array_keys($nav), true); ?>
<nav class="tabbar" aria-label="App-Navigation" style="--tabs:<?= count($nav) ?><?= $tabIndex !== false ? ';--tab:' . (int) $tabIndex : '' ?>"<?= $tabIndex !== false ? ' data-tab="' . (int) $tabIndex . '"' : '' ?>>
    <span class="tab-glass" data-live-skip aria-hidden="true"></span>
    <?php foreach ($nav as $key => [$href, $ic, $label]): ?>
        <a href="<?= e(url($href)) ?>" class="<?= $active === $key ? 'active' : '' ?>"<?= $active === $key ? ' aria-current="page"' : '' ?>>
            <span class="tab-icon"><?= icon($ic) ?><span class="tab-badge" data-badge="<?= e($key) ?>"<?= ($badges[$key] ?? 0) > 0 ? '' : ' hidden' ?>><?= (int) ($badges[$key] ?? 0) ?></span></span>
            <span class="tab-label"><?= e($label) ?></span>
        </a>
    <?php endforeach; ?>
</nav>
<?php endif; ?>
</body>
</html>
<?php
}
