<?php
/**
 * connex.schule/schule-anmelden — a school asks for its own CONNEX.
 * The request lands in the list of schools as "pending"; the platform owner approves it
 * (admin → Schulen) and the contact gets a one-time link to create the first admin account.
 */
require dirname(__DIR__) . '/includes/bootstrap.php';

if (!multi_school()) {
    redirect(url('/'));
}

$roles = ['lehrkraft' => 'Lehrkraft', 'leitung' => 'Schulleitung', 'it' => 'IT / Administration', 'andere' => 'Andere'];
$f = ['name' => '', 'short' => '', 'city' => '', 'slug' => '', 'untis' => '', 'contact_name' => '', 'contact_email' => '', 'contact_role' => 'lehrkraft', 'message' => ''];
$error = '';
$done = false;

/** Suggested address part from the school's name ("BRG Musterstadt" → "brg-musterstadt"). */
function school_slug_from(string $s): string
{
    $s = strtr(mb_strtolower($s), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
    $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    return substr($s, 0, 30);
}

if (is_post()) {
    foreach ($f as $k => $_) {
        $f[$k] = input($k);
    }
    $f['slug'] = strtolower($f['slug'] !== '' ? $f['slug'] : school_slug_from($f['name']));
    if (!isset($roles[$f['contact_role']])) {
        $f['contact_role'] = 'andere';
    }

    if (!empty($_POST['website'])) {
        $error = 'Spam erkannt.';   // honeypot
    } elseif (str_len($f['name']) < 3 || str_len($f['name']) > 120) {
        $error = 'Bitte gib den Namen der Schule an.';
    } elseif (str_len($f['short']) > 32) {
        $error = 'Die Kurzform darf höchstens 32 Zeichen haben.';
    } elseif (!preg_match(SCHOOL_SLUG_RE, $f['slug']) || in_array($f['slug'], SCHOOL_RESERVED, true)) {
        $error = 'Die Adresse darf nur Kleinbuchstaben, Ziffern und Bindestriche enthalten (2–30 Zeichen) und keine reservierte sein.';
    } elseif (school_by_slug($f['slug'])) {
        $error = 'Die Adresse ' . $f['slug'] . '.' . platform_domain() . ' ist schon vergeben oder angefragt. Bitte wähle eine andere.';
    } elseif (str_len($f['contact_name']) < 3 || str_len($f['contact_name']) > 120) {
        $error = 'Bitte gib deinen Namen an.';
    } elseif (!filter_var($f['contact_email'], FILTER_VALIDATE_EMAIL) || str_len($f['contact_email']) > 190) {
        $error = 'Bitte gib eine gültige E-Mail-Adresse an – dorthin schicken wir den Link zum Start.';
    } elseif (str_len($f['message']) > 2000) {
        $error = 'Die Nachricht darf höchstens 2000 Zeichen haben.';
    } elseif (empty($_POST['allowed'])) {
        $error = 'Bitte bestätige, dass die Schule mit der Anfrage einverstanden ist.';
    } elseif (rate_limited('school_request', 3, 86400)) {
        $error = 'Von hier kamen heute schon mehrere Anfragen. Bitte versuch es morgen wieder oder schreib uns direkt.';
    } else {
        // WebUntis: "lbs1-salzburg.webuntis.com" or the whole link both work
        $untisServer = '';
        $untisSchool = '';
        if ($f['untis'] !== '' && preg_match('~([a-z0-9-]+\.webuntis\.com)(?:.*[?&#]school=([^&#\s]+))?~i', $f['untis'], $m)) {
            $untisServer = strtolower($m[1]);
            $untisSchool = isset($m[2]) ? rawurldecode($m[2]) : '';
        }
        platform_db()->run(
            'INSERT INTO schools (slug, name, short, city, status, dir, untis_server, untis_school, untis_name, contact_name, contact_email, contact_role, message, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$f['slug'], $f['name'], $f['short'] !== '' ? $f['short'] : $f['name'], $f['city'], 'pending', '', $untisServer, $untisSchool, $untisSchool !== '' ? $f['name'] : '',
             $f['contact_name'], strtolower($f['contact_email']), $f['contact_role'], $f['message'] !== '' ? $f['message'] : null, time()]
        );
        $owner = (string) config('PLATFORM_OWNER_EMAIL', '');
        if ($owner !== '') {
            send_mail($owner, 'CONNEX: Neue Schule – ' . $f['name'], "Neue Anfrage auf " . platform_domain() . ":\n\n"
                . "Schule: {$f['name']} ({$f['city']})\nAdresse: {$f['slug']}." . platform_domain() . "\n"
                . "Kontakt: {$f['contact_name']} <{$f['contact_email']}>, " . $roles[$f['contact_role']] . "\n"
                . ($untisServer !== '' ? "WebUntis: $untisServer $untisSchool\n" : '')
                . ($f['message'] !== '' ? "\n{$f['message']}\n" : '')
                . "\nFreigeben: CONNEX → Admin → Schulen");
        }
        send_mail(strtolower($f['contact_email']), 'CONNEX: Anfrage für ' . $f['name'] . ' erhalten', "Hallo {$f['contact_name']},\n\n"
            . "danke für deine Anfrage! Wir sehen sie uns an und melden uns. Sobald CONNEX für die {$f['name']} bereit ist, "
            . "bekommst du einen Link, mit dem du das erste Admin-Konto anlegst.\n\nGewünschte Adresse: https://{$f['slug']}." . platform_domain() . "\n\nDein CONNEX-Team");
        $done = true;
    }
}

layout_start('Schule anmelden', ['narrow' => true, 'back' => url('/'), 'live' => false,
    'description' => 'CONNEX für deine Schule anfragen – eigene Adresse, eigene Daten, kostenlos.']);
?>
<div class="page-head"><div><h1>Schule anmelden</h1><p>CONNEX für deine Schule – mit eigener Adresse und eigenen, getrennten Daten.</p></div></div>
<div class="panel">
<?php if ($done): ?>
    <div class="alert alert-success">Danke! Die Anfrage für <strong><?= e($f['name']) ?></strong> ist angekommen. Wir melden uns per E-Mail an <?= e($f['contact_email']) ?>.</div>
    <p class="muted">Nach der Freigabe ist eure Schule unter <strong><?= e($f['slug'] . '.' . platform_domain()) ?></strong> erreichbar. Du bekommst einen Link, mit dem du das erste Admin-Konto anlegst – danach können sich alle Schüler:innen und Lehrkräfte selbst registrieren.</p>
    <a class="btn" href="<?= e(url('/')) ?>">Zur Startseite</a>
<?php else: ?>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <h2 class="form-section">Die Schule</h2>
        <div class="field">
            <label for="name">Name der Schule</label>
            <input type="text" id="name" name="name" maxlength="120" required value="<?= e($f['name']) ?>" placeholder="z. B. BRG Musterstadt" data-slug-source>
        </div>
        <div class="field-row">
            <div class="field">
                <label for="short">Kurzform <span class="muted">(optional)</span></label>
                <input type="text" id="short" name="short" maxlength="32" value="<?= e($f['short']) ?>" placeholder="z. B. BRG">
            </div>
            <div class="field">
                <label for="city">Ort</label>
                <input type="text" id="city" name="city" maxlength="80" value="<?= e($f['city']) ?>" placeholder="z. B. Musterstadt">
            </div>
        </div>
        <div class="field">
            <label for="slug">Gewünschte Adresse</label>
            <div class="input-suffix"><input type="text" id="slug" name="slug" maxlength="30" pattern="[a-z0-9][a-z0-9-]{0,28}[a-z0-9]" value="<?= e($f['slug']) ?>" placeholder="brg-musterstadt" autocapitalize="none" spellcheck="false"><span>.<?= e(platform_domain()) ?></span></div>
            <p class="hint">Kleinbuchstaben, Ziffern und Bindestriche.</p>
        </div>
        <div class="field">
            <label for="untis">WebUntis <span class="muted">(optional)</span></label>
            <input type="text" id="untis" name="untis" maxlength="300" value="<?= e($f['untis']) ?>" placeholder="Link zu eurem WebUntis, z. B. https://schule.webuntis.com/…?school=…">
            <p class="hint">Damit der Stundenplan gleich die richtige Schule kennt. Passwörter brauchen wir nie.</p>
        </div>

        <h2 class="form-section">Kontakt</h2>
        <div class="field-row">
            <div class="field">
                <label for="contact_name">Dein Name</label>
                <input type="text" id="contact_name" name="contact_name" maxlength="120" required value="<?= e($f['contact_name']) ?>" autocomplete="name">
            </div>
            <div class="field">
                <label for="contact_role">Rolle</label>
                <select id="contact_role" name="contact_role">
                    <?php foreach ($roles as $k => $label): ?><option value="<?= e($k) ?>" <?= $f['contact_role'] === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="field">
            <label for="contact_email">E-Mail (am besten die Schuladresse)</label>
            <input type="email" id="contact_email" name="contact_email" maxlength="190" required value="<?= e($f['contact_email']) ?>" autocomplete="email">
        </div>
        <div class="field">
            <label for="message">Nachricht <span class="muted">(optional)</span></label>
            <textarea id="message" name="message" maxlength="2000" rows="4" data-autogrow><?= e($f['message']) ?></textarea>
        </div>
        <label class="agree"><input type="checkbox" name="allowed" value="1" <?= !empty($_POST['allowed']) ? 'checked' : '' ?>> <span>Die Schule (Leitung) ist einverstanden, dass ich CONNEX für sie anfrage.</span></label>
        <div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <button class="btn btn-block">Anfrage senden</button>
        <p class="hint">Mit dem Absenden gelten die <a href="<?= e(url('/legal/datenschutz/')) ?>">Datenschutzhinweise</a>. Wir verwenden deine Angaben nur für diese Anfrage.</p>
    </form>
<?php endif; ?>
</div>
<style>
    .input-suffix { display: flex; align-items: stretch; }
    .input-suffix input { border-top-right-radius: 0; border-bottom-right-radius: 0; min-width: 0; flex: 1; }
    .input-suffix span { display: flex; align-items: center; padding: 0 12px; border: 1px solid var(--border); border-left: 0; border-radius: 0 var(--radius-sm, 10px) var(--radius-sm, 10px) 0; background: var(--surface-2, rgba(0,0,0,.04)); color: var(--muted); white-space: nowrap; font-size: 14px; }
    .field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .field-row > * { min-width: 0; }
    @media (max-width: 560px) { .field-row { grid-template-columns: 1fr; } }
    .form-section { font-size: 16px; margin: 18px 0 4px; }
    .form-section:first-of-type { margin-top: 0; }
    .agree { display: flex; gap: 10px; align-items: flex-start; margin: 6px 0 14px; }
    .agree input { margin-top: 3px; flex: none; }
</style>
<script nonce="<?= e(csp_nonce()) ?>">
(() => {
    const name = document.getElementById('name'), slug = document.getElementById('slug');
    if (!name || !slug) return;
    let own = slug.value !== '';
    slug.addEventListener('input', () => { own = slug.value !== ''; });
    name.addEventListener('input', () => {
        if (own) return;
        slug.value = name.value.toLowerCase().replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue').replace(/ß/g, 'ss')
            .replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '').slice(0, 30);
    });
})();
</script>
<?php layout_end();
