<?php
/**
 * Sign in with Microsoft (Entra ID / Microsoft 365, OpenID Connect authorization code flow with PKCE).
 *
 *   .env  MS_CLIENT_ID=…            app registration (Application ID)
 *         MS_CLIENT_SECRET=…        client secret of that registration
 *         MS_TENANT=lbs1.salzburg.at   tenant (domain or ID) — only its accounts can sign in
 *         MS_ALLOWED_DOMAINS=lbs1.salzburg.at   e-mail domains that may use CONNEX (comma-separated)
 *
 * The tenant "Land Salzburg Schulen" holds several schools, so besides the tenant the e-mail domain is
 * checked too. Accounts are linked by Microsoft's object ID (users.ms_id = "<tenant id>:<object id>"),
 * never by name or e-mail alone. Redirect URI to register in Entra: APP_URL + /account/microsoft/
 */
declare(strict_types=1);

const MS_LOGIN_HOST = 'https://login.microsoftonline.com';
const MS_PENDING_TTL = 900;   // seconds to finish "create account" / "link account" after Microsoft

/** Is sign-in with Microsoft set up in .env? */
function ms_enabled(): bool
{
    return (string) config('MS_CLIENT_ID', '') !== '' && (string) config('MS_CLIENT_SECRET', '') !== '';
}

/**
 * New accounts only through Microsoft (= only school addresses get in). Signing in with
 * username + password keeps working for everybody.
 */
function ms_register_only(): bool
{
    return ms_enabled() && setting('register_ms_only', '0') === '1';
}

function ms_tenant(): string
{
    $t = strtolower(trim((string) config('MS_TENANT', 'lbs1.salzburg.at')));
    return preg_match('/^[a-z0-9.-]{3,100}$/', $t) && !in_array($t, ['common', 'organizations', 'consumers'], true) ? $t : 'invalid';
}

/** @return list<string> */
function ms_allowed_domains(): array
{
    $list = array_filter(array_map(fn($d) => strtolower(trim($d, " \t@")), explode(',', (string) config('MS_ALLOWED_DOMAINS', 'lbs1.salzburg.at'))));
    return array_values($list);
}

function ms_email_allowed(string $email): bool
{
    $domain = strtolower((string) substr(strrchr($email, '@') ?: '', 1));
    return $domain !== '' && in_array($domain, ms_allowed_domains(), true);
}

function ms_redirect_uri(): string
{
    $origin = rtrim((string) config('APP_URL', (is_https() ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? 'localhost')), '/');
    return $origin . url('/account/microsoft/');
}

/** Small HTTPS request to Microsoft. Returns [status, decoded JSON]. */
function ms_http(string $url, ?array $post = null): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
    ] + ($post !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)] : []));
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($body === false) {
        throw new RuntimeException('Microsoft ist gerade nicht erreichbar (' . $err . ').');
    }
    $data = json_decode((string) $body, true);
    return [$status, is_array($data) ? $data : []];
}

/** The tenant's ID (GUID), from Microsoft's discovery document, cached for a day. */
function ms_tenant_id(): string
{
    $tenant = ms_tenant();
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $tenant)) {
        return $tenant;
    }
    $file = DATA_DIR . '/cache/ms_tenant_' . md5($tenant) . '.txt';
    if (is_file($file) && filemtime($file) > time() - 86400) {
        $id = trim((string) file_get_contents($file));
        if ($id !== '') {
            return $id;
        }
    }
    [$status, $doc] = ms_http(MS_LOGIN_HOST . '/' . rawurlencode($tenant) . '/v2.0/.well-known/openid-configuration');
    if ($status !== 200 || !preg_match('~^https://login\.microsoftonline\.com/([0-9a-f-]{36})/v2\.0$~', (string) ($doc['issuer'] ?? ''), $m)) {
        throw new RuntimeException('Der Microsoft-Mandant „' . $tenant . '“ wurde nicht gefunden.');
    }
    @mkdir(dirname($file), 0770, true);
    @file_put_contents($file, $m[1]);
    return $m[1];
}

/**
 * Starts the sign-in: remembers state, nonce and PKCE verifier in the session and returns the
 * Microsoft address to send the browser to. $mode: 'login' or 'link' (connect the signed-in account).
 */
function ms_begin(string $mode, string $next = '/home/'): string
{
    $state = b64u(random_bytes(24));
    $verifier = b64u(random_bytes(48));
    $nonce = b64u(random_bytes(24));
    $_SESSION['ms_flow'] = ['state' => $state, 'verifier' => $verifier, 'nonce' => $nonce, 'mode' => $mode, 'next' => is_local_path($next) ? $next : '/home/', 't' => time()];
    return MS_LOGIN_HOST . '/' . rawurlencode(ms_tenant()) . '/oauth2/v2.0/authorize?' . http_build_query([
        'client_id' => config('MS_CLIENT_ID'),
        'response_type' => 'code',
        'redirect_uri' => ms_redirect_uri(),
        'response_mode' => 'query',   // a GET back to us: the Lax session cookie comes along
        'scope' => 'openid profile email',
        'state' => $state,
        'nonce' => $nonce,
        'code_challenge' => b64u(hash('sha256', $verifier, true)),
        'code_challenge_method' => 'S256',
        'prompt' => 'select_account',
        'domain_hint' => ms_allowed_domains()[0] ?? null,
    ]);
}

/**
 * Finishes the sign-in after Microsoft sent the browser back with ?code=…&state=….
 * Returns ['id' => ms_id, 'email' => …, 'name' => …, 'mode' => …, 'next' => …]; throws with a message for people.
 */
function ms_finish(string $code, string $state): array
{
    $flow = $_SESSION['ms_flow'] ?? null;
    unset($_SESSION['ms_flow']);
    if (!is_array($flow) || !hash_equals((string) $flow['state'], $state) || ($flow['t'] ?? 0) < time() - 600) {
        throw new RuntimeException('Die Anmeldung ist abgelaufen. Bitte versuch es noch einmal.');
    }
    $tenantId = ms_tenant_id();
    [$status, $tok] = ms_http(MS_LOGIN_HOST . '/' . $tenantId . '/oauth2/v2.0/token', [
        'client_id' => config('MS_CLIENT_ID'),
        'client_secret' => config('MS_CLIENT_SECRET'),
        'grant_type' => 'authorization_code',
        'code' => $code,
        'redirect_uri' => ms_redirect_uri(),
        'code_verifier' => $flow['verifier'],
        'scope' => 'openid profile email',
    ]);
    if ($status !== 200 || empty($tok['id_token'])) {
        error_log('[CONNEX microsoft] token: HTTP ' . $status . ' ' . ($tok['error'] ?? '') . ' ' . str_cut((string) ($tok['error_description'] ?? ''), 300));
        throw new RuntimeException('Microsoft hat die Anmeldung nicht bestätigt. Bitte versuch es noch einmal.');
    }

    // The ID token comes straight from Microsoft's token endpoint over verified TLS, authenticated with our
    // client secret — OpenID Connect Core 3.1.3.7 allows that in place of checking the signature.
    // The claims are still checked one by one.
    $parts = explode('.', (string) $tok['id_token']);
    $claims = count($parts) === 3 ? json_decode(b64u_decode($parts[1]), true) : null;
    $now = time();
    if (!is_array($claims)
        || ($claims['iss'] ?? '') !== MS_LOGIN_HOST . '/' . $tenantId . '/v2.0'
        || ($claims['tid'] ?? '') !== $tenantId
        || ($claims['aud'] ?? '') !== config('MS_CLIENT_ID')
        || !hash_equals((string) $flow['nonce'], (string) ($claims['nonce'] ?? ''))
        || (int) ($claims['exp'] ?? 0) < $now - 120
        || (int) ($claims['nbf'] ?? $claims['iat'] ?? 0) > $now + 300
        || !preg_match('/^[0-9a-f-]{36}$/', (string) ($claims['oid'] ?? ''))) {
        error_log('[CONNEX microsoft] id_token claims rejected');
        throw new RuntimeException('Die Antwort von Microsoft war ungültig. Bitte versuch es noch einmal.');
    }
    // School e-mail: "email" if the tenant sends it, otherwise the sign-in name (UPN) of the school account.
    $email = strtolower(trim((string) ($claims['email'] ?? '')));
    $upn = strtolower(trim((string) ($claims['preferred_username'] ?? $claims['upn'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !ms_email_allowed($email)) {
        $email = $upn;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || !ms_email_allowed($email)) {
        throw new RuntimeException('Mit diesem Microsoft-Konto geht es nicht: CONNEX ist nur für Adressen @' . implode(', @', ms_allowed_domains()) . '.');
    }
    $name = trim((string) ($claims['name'] ?? ''));
    return [
        'id' => $tenantId . ':' . $claims['oid'],
        'email' => $email,
        'name' => str_len($name) >= 2 ? str_cut($name, 64) : '',
        'mode' => (string) $flow['mode'],
        'next' => (string) $flow['next'],
    ];
}

function ms_find_user(string $msId): ?array
{
    return q_one('SELECT * FROM users WHERE ms_id = ?', [$msId]);
}

/** Signs in after Microsoft (or after linking), with the second factor first if the account has one. */
function ms_login(array $user, string $next): never
{
    $user = ban_expire($user);
    if ((int) $user['banned'] === 1) {
        $_SESSION['ban_notice'] = (int) $user['id'];   // the login page shows the reason
        redirect(url('/account/login/'));
    }
    unset($_SESSION['ms_pending']);
    if (totp_enabled($user)) {
        session_regenerate_id(true);
        $_SESSION['2fa_pending'] = ['id' => (int) $user['id'], 't' => time(), 'next' => $next];
        redirect(url('/account/login/code/'));
    }
    login_user($user);
    flash('success', 'Willkommen zurück, ' . $user['display_name'] . '!');
    redirect(is_local_path($next) ? $next : url('/home/'));
}

/** A username suggestion from the e-mail address ("max.muster@…" → "max.muster", free variant if taken). */
function ms_username_suggestion(string $email): string
{
    $base = preg_replace('/[^a-z0-9._-]/', '', strtolower(strstr($email, '@', true) ?: ''));
    $base = substr(trim((string) $base, '.-_'), 0, 20);
    if (strlen($base) < 3) {
        $base = 'user' . random_int(100, 999);
    }
    $name = $base;
    for ($i = 2; q_val('SELECT 1 FROM users WHERE username = ?', [$name]) && $i < 100; $i++) {
        $name = substr($base, 0, 20) . $i;
    }
    return $name;
}

/** Microsoft's four squares for the sign-in button. */
function ms_logo(): string
{
    return '<svg class="ms-logo" width="18" height="18" viewBox="0 0 21 21" aria-hidden="true"><rect x="1" y="1" width="9" height="9" fill="#f25022"/>'
        . '<rect x="11" y="1" width="9" height="9" fill="#7fba00"/><rect x="1" y="11" width="9" height="9" fill="#00a4ef"/><rect x="11" y="11" width="9" height="9" fill="#ffb900"/></svg>';
}
