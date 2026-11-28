<?php
/**
 * Karteikarten — flash cards with spaced repetition (Leitner boxes).
 * Decks can be shared with the class; everybody keeps their own progress.
 *   ?deck=ID          cards of a deck (owner can edit)
 *   ?deck=ID&learn=1  learning mode (assets/js/study.js)
 */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

/** Days until a card comes back, by box (0 = again in this session). */
const CARD_INTERVALS = [0, 1, 3, 7, 14, 30, 60];
const CARDS_PER_DECK = 500;

$me = require_login();
$meId = (int) $me['id'];
$myClass = (string) $me['class_name'];
$base = url('/home/app/karteikarten/');
$deckId = input_int('deck');
$error = '';

/** Can $me see this deck? Own decks and decks shared with their class. */
$canSee = fn(?array $d) => $d && ((int) $d['user_id'] === $meId || ($d['class_name'] !== '' && strcasecmp($d['class_name'], $myClass) === 0) || is_admin($me));
$deck = $deckId ? q_one('SELECT d.*, u.display_name, u.username FROM decks d JOIN users u ON u.id = d.user_id WHERE d.id = ?', [$deckId]) : null;
if ($deckId && !$canSee($deck)) {
    flash('error', 'Diesen Stapel gibt es nicht oder er ist nicht für dich freigegeben.');
    redirect($base);
}
$own = $deck && (int) $deck['user_id'] === $meId;

/** Parses "front ; back" lines (also tab or " - " separated) into pairs. */
function parse_card_lines(string $text): array
{
    $pairs = [];
    foreach (preg_split('/\R/', $text) as $line) {
        $parts = preg_split('/\s*(?:\t|;|\s[–-]\s)\s*/u', trim($line), 2);
        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            $pairs[] = [str_cut($parts[0], 500), str_cut($parts[1], 1000)];
        }
    }
    return $pairs;
}

if (is_post()) {
    $do = input('do');

    // Learning: one answer (JSON from study.js)
    if ($do === 'review' && $deck) {
        $card = q_one('SELECT id FROM cards WHERE id = ? AND deck_id = ?', [input_int('card'), $deck['id']]);
        if (!$card) {
            json_out(['ok' => false, 'error' => 'Karte nicht gefunden.'], 404);
        }
        $p = q_one('SELECT * FROM card_progress WHERE user_id = ? AND card_id = ?', [$meId, $card['id']]);
        $box = (int) ($p['box'] ?? 0);
        $box = match (input('grade')) {
            'good' => min(count(CARD_INTERVALS) - 1, $box + 1),
            'hard' => max(1, $box),
            default => 0,
        };
        $due = $box === 0 ? time() : strtotime('today') + CARD_INTERVALS[$box] * 86400;
        q_exec('DELETE FROM card_progress WHERE user_id = ? AND card_id = ?', [$meId, $card['id']]);
        q_exec('INSERT INTO card_progress (user_id, card_id, box, due_at) VALUES (?, ?, ?, ?)', [$meId, $card['id'], $box, $due]);
        live_scope([$meId]);
        json_out(['ok' => true, 'box' => $box, 'days' => CARD_INTERVALS[$box]]);
    }

    if ($do === 'create') {
        $title = input('title');
        if (str_len($title) < 2 || str_len($title) > 100) {
            $error = 'Der Name muss 2–100 Zeichen haben.';
        } elseif ((int) q_val('SELECT COUNT(*) FROM decks WHERE user_id = ?', [$meId]) >= 100) {
            $error = 'Du hast schon sehr viele Stapel.';
        } else {
            q_exec('INSERT INTO decks (user_id, title, subject, class_name, created_at) VALUES (?, ?, ?, ?, ?)',
                [$meId, $title, str_cut(input('subject'), 60), input('share') === '1' ? $myClass : '', time()]);
            $id = db_last_id();
            $pairs = parse_card_lines(input('bulk'));
            foreach (array_slice($pairs, 0, CARDS_PER_DECK) as $i => [$f, $b]) {
                q_exec('INSERT INTO cards (deck_id, front, back, sort) VALUES (?, ?, ?, ?)', [$id, $f, $b, $i]);
            }
            live_topic('cards');
            redirect(url('/home/app/karteikarten/', ['deck' => $id]));
        }
    }

    if ($deck && $do === 'copy') {
        q_exec('INSERT INTO decks (user_id, title, subject, class_name, created_at) VALUES (?, ?, ?, ?, ?)', [$meId, str_cut($deck['title'], 92) . ' (Kopie)', $deck['subject'], '', time()]);
        $id = db_last_id();
        foreach (q_all('SELECT front, back, sort FROM cards WHERE deck_id = ? ORDER BY sort, id', [$deck['id']]) as $c) {
            q_exec('INSERT INTO cards (deck_id, front, back, sort) VALUES (?, ?, ?, ?)', [$id, $c['front'], $c['back'], $c['sort']]);
        }
        flash('success', 'Stapel kopiert – jetzt kannst du ihn bearbeiten.');
        redirect(url('/home/app/karteikarten/', ['deck' => $id]));
    }

    if ($deck && ($own || is_admin($me))) {
        live_topic('cards');
        $count = (int) q_val('SELECT COUNT(*) FROM cards WHERE deck_id = ?', [$deck['id']]);
        if ($do === 'add') {
            $pairs = input('front') !== '' || input('back') !== '' ? [[str_cut(input('front'), 500), str_cut(input('back'), 1000)]] : parse_card_lines(input('bulk'));
            $pairs = array_filter($pairs, fn($p) => $p[0] !== '' && $p[1] !== '');
            if (!$pairs) {
                flash('error', 'Bitte Vorder- und Rückseite ausfüllen.');
            } elseif ($count + count($pairs) > CARDS_PER_DECK) {
                flash('error', 'Ein Stapel kann höchstens ' . CARDS_PER_DECK . ' Karten haben.');
            } else {
                foreach (array_values($pairs) as $i => [$f, $b]) {
                    q_exec('INSERT INTO cards (deck_id, front, back, sort) VALUES (?, ?, ?, ?)', [$deck['id'], $f, $b, $count + $i]);
                }
                flash('success', count($pairs) === 1 ? 'Karte hinzugefügt.' : count($pairs) . ' Karten hinzugefügt.');
            }
            redirect(url('/home/app/karteikarten/', ['deck' => $deck['id']]) . '#add');
        }
        if ($do === 'edit_card') {
            $f = str_cut(input('front'), 500);
            $b = str_cut(input('back'), 1000);
            if ($f !== '' && $b !== '') {
                q_exec('UPDATE cards SET front = ?, back = ? WHERE id = ? AND deck_id = ?', [$f, $b, input_int('card'), $deck['id']]);
            }
            redirect(url('/home/app/karteikarten/', ['deck' => $deck['id']]) . '#card-' . input_int('card'));
        }
        if ($do === 'delete_card') {
            q_exec('DELETE FROM cards WHERE id = ? AND deck_id = ?', [input_int('card'), $deck['id']]);
            redirect(url('/home/app/karteikarten/', ['deck' => $deck['id']]));
        }
        if ($do === 'settings') {
            $title = input('title');
            if (str_len($title) >= 2 && str_len($title) <= 100) {
                q_exec('UPDATE decks SET title = ?, subject = ?, class_name = ? WHERE id = ?', [$title, str_cut(input('subject'), 60), input('share') === '1' ? ($deck['class_name'] ?: $myClass) : '', $deck['id']]);
            }
            redirect(url('/home/app/karteikarten/', ['deck' => $deck['id']]));
        }
        if ($do === 'delete') {
            q_exec('DELETE FROM decks WHERE id = ?', [$deck['id']]);
            flash('success', 'Stapel gelöscht.');
            redirect($base);
        }
    }
    redirect($deck ? url('/home/app/karteikarten/', ['deck' => $deck['id']]) : $base);
}

/* ---------- learning mode ---------- */
if ($deck && input('learn') === '1') {
    $cards = q_all(
        'SELECT c.id, c.front, c.back, COALESCE(p.box, -1) AS box FROM cards c LEFT JOIN card_progress p ON p.card_id = c.id AND p.user_id = ?
         WHERE c.deck_id = ? AND (p.due_at IS NULL OR p.due_at <= ?) ORDER BY CASE WHEN p.box IS NULL THEN 1 ELSE 0 END, p.due_at, c.sort, c.id LIMIT 40',
        [$meId, $deck['id'], time()]
    );
    if (input('all') === '1' && !$cards) {
        $cards = q_all('SELECT c.id, c.front, c.back, COALESCE(p.box, -1) AS box FROM cards c LEFT JOIN card_progress p ON p.card_id = c.id AND p.user_id = ? WHERE c.deck_id = ? ORDER BY c.sort, c.id LIMIT 60', [$meId, $deck['id']]);
    }
    shuffle($cards);
    layout_start('Lernen: ' . $deck['title'], ['active' => 'apps', 'narrow' => true, 'back' => url('/home/app/karteikarten/', ['deck' => $deck['id']]), 'live' => false]);
    ?>
    <div class="learn" id="learn" data-cards="<?= e((string) json_encode($cards, JSON_UNESCAPED_UNICODE)) ?>" data-url="<?= e(url('/home/app/karteikarten/', ['deck' => $deck['id']])) ?>">
        <div class="learn-progress"><span data-learn-bar></span></div>
        <p class="muted small" style="text-align:center" data-learn-count></p>
        <button type="button" class="flashcard" data-flashcard aria-live="polite">
            <span class="flashcard-inner">
                <span class="flashcard-face front"><span class="muted small">Frage</span><span data-front></span></span>
                <span class="flashcard-face back"><span class="muted small">Antwort</span><span data-back></span></span>
            </span>
        </button>
        <p class="muted small" style="text-align:center" data-learn-tip>Tippe auf die Karte, um sie umzudrehen.</p>
        <div class="learn-grades" data-learn-grades hidden>
            <button type="button" class="btn grade-again" data-grade="again">Nochmal</button>
            <button type="button" class="btn grade-hard" data-grade="hard">Schwer</button>
            <button type="button" class="btn grade-good" data-grade="good">Gewusst</button>
        </div>
        <div class="empty" data-learn-done hidden>
            <div style="font-size:52px">🎉</div>
            <h3>Geschafft!</h3>
            <p data-learn-summary>Für heute ist nichts mehr fällig.</p>
            <a class="btn" href="<?= e(url('/home/app/karteikarten/', ['deck' => $deck['id']])) ?>">Zurück zum Stapel</a>
            <a class="btn btn-ghost" href="<?= e(url('/home/app/karteikarten/', ['deck' => $deck['id'], 'learn' => 1, 'all' => 1])) ?>">Trotzdem alle wiederholen</a>
        </div>
    </div>
    <script src="<?= e(url('/assets/js/study.js')) ?>?v=<?= APP_VERSION ?>" defer></script>
    <?php
    layout_end();
    exit;
}

/* ---------- one deck ---------- */
if ($deck) {
    $cards = q_all('SELECT c.*, p.box, p.due_at FROM cards c LEFT JOIN card_progress p ON p.card_id = c.id AND p.user_id = ? WHERE c.deck_id = ? ORDER BY c.sort, c.id', [$meId, $deck['id']]);
    $due = count(array_filter($cards, fn($c) => $c['due_at'] === null || (int) $c['due_at'] <= time()));
    $known = count(array_filter($cards, fn($c) => (int) $c['box'] >= 3));
    layout_start($deck['title'], ['active' => 'apps', 'narrow' => true, 'back' => $base, 'topics' => ['cards']]);
    ?>
    <div class="page-head"><div><h1><?= e($deck['title']) ?></h1>
        <p><?= $deck['subject'] !== '' ? e($deck['subject']) . ' · ' : '' ?><?= count($cards) ?> Karten<?= $deck['class_name'] !== '' ? ' · mit Klasse ' . e($deck['class_name']) . ' geteilt' : '' ?><?= !$own ? ' · von ' . e($deck['display_name']) : '' ?></p></div></div>

    <?php if ($cards): ?>
        <div class="panel deck-stats">
            <div><strong><?= $due ?></strong><span class="muted small">fällig</span></div>
            <div><strong><?= $known ?></strong><span class="muted small">sitzen gut</span></div>
            <div><strong><?= count($cards) ? round($known / count($cards) * 100) : 0 ?> %</strong><span class="muted small">gelernt</span></div>
            <a class="btn btn-lg" href="<?= e(url('/home/app/karteikarten/', ['deck' => $deck['id'], 'learn' => 1] + ($due ? [] : ['all' => 1]))) ?>"><?= icon('cards') ?> <?= $due ? "Lernen ($due)" : 'Wiederholen' ?></a>
        </div>
    <?php endif; ?>

    <?php if (!$own): ?>
        <form method="post" style="margin-bottom:14px"><?= csrf_field() ?><input type="hidden" name="do" value="copy"><button class="btn btn-secondary btn-sm">Als eigenen Stapel kopieren</button></form>
    <?php endif; ?>

    <?php if (!$cards): ?>
        <?= empty_state('cards', 'Noch keine Karten', $own ? 'Füg unten Karten hinzu – einzeln oder viele auf einmal.' : 'In diesem Stapel ist noch nichts.') ?>
    <?php else: ?>
        <div class="list">
            <?php foreach ($cards as $c): ?>
                <details class="list-item card-row" id="card-<?= (int) $c['id'] ?>">
                    <summary><span class="grow"><strong><?= e($c['front']) ?></strong><span class="sub"><?= e(str_cut($c['back'], 90)) ?></span></span>
                        <span class="box-dots" title="Lernstand"><?php for ($i = 1; $i <= 5; $i++): ?><i class="<?= (int) $c['box'] >= $i ? 'on' : '' ?>"></i><?php endfor; ?></span></summary>
                    <?php if ($own): ?>
                        <form method="post" class="form" style="margin-top:10px">
                            <?= csrf_field() ?><input type="hidden" name="do" value="edit_card"><input type="hidden" name="card" value="<?= (int) $c['id'] ?>">
                            <div class="field"><label>Vorderseite</label><textarea name="front" rows="2" maxlength="500" required><?= e($c['front']) ?></textarea></div>
                            <div class="field"><label>Rückseite</label><textarea name="back" rows="2" maxlength="1000" required><?= e($c['back']) ?></textarea></div>
                            <div style="display:flex;gap:8px"><button class="btn btn-sm">Speichern</button>
                                <button class="btn btn-sm btn-danger" name="do" value="delete_card" formnovalidate data-confirm="Karte löschen?"><?= icon('trash') ?></button></div>
                        </form>
                    <?php else: ?>
                        <div class="post-body" style="margin-top:8px"><?= rich_text($c['back']) ?></div>
                    <?php endif; ?>
                </details>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($own): ?>
        <div class="panel" id="add" style="margin-top:16px">
            <h2>Karten hinzufügen</h2>
            <form method="post" class="form">
                <?= csrf_field() ?><input type="hidden" name="do" value="add">
                <div class="form-row">
                    <div class="field"><label for="c-front">Vorderseite</label><textarea id="c-front" name="front" rows="2" maxlength="500" placeholder="z. B. Ohmsches Gesetz"></textarea></div>
                    <div class="field"><label for="c-back">Rückseite</label><textarea id="c-back" name="back" rows="2" maxlength="1000" placeholder="U = R · I"></textarea></div>
                </div>
                <details><summary class="small text-link">Viele auf einmal einfügen</summary>
                    <div class="field" style="margin-top:8px"><textarea name="bulk" rows="5" placeholder="Eine Karte pro Zeile: Vorderseite ; Rückseite&#10;Spannung ; Volt (V)&#10;Strom ; Ampere (A)"></textarea>
                        <p class="hint">Trennzeichen: Strichpunkt, Tabulator (aus Excel kopiert) oder „ - “. Lass dafür die Felder oben leer.</p></div>
                </details>
                <button class="btn"><?= icon('plus') ?> Hinzufügen</button>
            </form>
        </div>
        <details class="panel">
            <summary><strong>Stapel-Einstellungen</strong></summary>
            <form method="post" class="form" style="margin-top:12px">
                <?= csrf_field() ?><input type="hidden" name="do" value="settings">
                <div class="form-row">
                    <div class="field"><label>Name</label><input type="text" name="title" maxlength="100" required value="<?= e($deck['title']) ?>"></div>
                    <div class="field"><label>Fach</label><input type="text" name="subject" maxlength="60" list="subjects" value="<?= e($deck['subject']) ?>"></div>
                </div>
                <?php if ($myClass !== ''): ?><label class="poll-multi"><input type="checkbox" name="share" value="1" <?= $deck['class_name'] !== '' ? 'checked' : '' ?>> Mit meiner Klasse (<?= e($myClass) ?>) teilen</label><?php endif; ?>
                <div style="display:flex;gap:8px"><button class="btn btn-secondary">Speichern</button>
                    <button class="btn btn-danger" name="do" value="delete" formnovalidate data-confirm="Stapel mit allen Karten löschen?"><?= icon('trash') ?> Löschen</button></div>
            </form>
        </details>
        <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
    <?php endif; ?>
    <?php
    layout_end();
    exit;
}

/* ---------- all decks ---------- */
$decks = q_all(
    "SELECT d.*, u.display_name,
        (SELECT COUNT(*) FROM cards c WHERE c.deck_id = d.id) AS n,
        (SELECT COUNT(*) FROM cards c LEFT JOIN card_progress p ON p.card_id = c.id AND p.user_id = ? WHERE c.deck_id = d.id AND (p.due_at IS NULL OR p.due_at <= ?)) AS due
     FROM decks d JOIN users u ON u.id = d.user_id
     WHERE d.user_id = ? OR (d.class_name != '' AND d.class_name = ?)
     ORDER BY CASE WHEN d.user_id = ? THEN 0 ELSE 1 END, d.id DESC",
    [$meId, time(), $meId, $myClass, $meId]
);
layout_start('Karteikarten', ['active' => 'apps', 'narrow' => true, 'back' => url('/home/app/'), 'topics' => ['cards'],
    'action' => '<a class="appbar-btn" href="#new" data-focus="#d-title" aria-label="Neuer Stapel">' . icon('plus') . '</a>']);
?>
<div class="page-head"><div><h1>Karteikarten</h1><p>Lernen mit Wiederholung im richtigen Abstand – was du kannst, kommt seltener.</p></div></div>
<?php if (!$decks): ?>
    <?= empty_state('cards', 'Noch keine Stapel', 'Leg deinen ersten Stapel an – z. B. Fachbegriffe für die nächste Schularbeit.') ?>
<?php else: ?>
    <div class="list">
        <?php foreach ($decks as $d): ?>
            <a class="list-item" href="<?= e(url('/home/app/karteikarten/', ['deck' => $d['id']])) ?>">
                <span class="tile-icon" style="margin:0;width:44px;height:44px"><?= icon('cards') ?></span>
                <div class="grow"><div class="title"><?= e($d['title']) ?></div>
                    <div class="sub"><?= (int) $d['n'] ?> Karten<?= $d['subject'] !== '' ? ' · ' . e($d['subject']) : '' ?><?= (int) $d['user_id'] !== $meId ? ' · von ' . e($d['display_name']) : ($d['class_name'] !== '' ? ' · geteilt' : '') ?></div></div>
                <?php if ((int) $d['due']): ?><span class="unread" title="fällig"><?= (int) $d['due'] ?></span><?php endif; ?><?= icon('chevron', 'chev') ?>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<div class="panel" id="new" style="margin-top:16px">
    <h2>Neuer Stapel</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form">
        <?= csrf_field() ?><input type="hidden" name="do" value="create">
        <div class="form-row">
            <div class="field"><label for="d-title">Name</label><input type="text" id="d-title" name="title" maxlength="100" required placeholder="z. B. Elektrotechnik Grundbegriffe"></div>
            <div class="field"><label for="d-subject">Fach <span class="muted">(optional)</span></label><input type="text" id="d-subject" name="subject" maxlength="60" list="subjects"></div>
        </div>
        <div class="field"><label for="d-bulk">Karten <span class="muted">(optional, eine pro Zeile: Vorderseite ; Rückseite)</span></label><textarea id="d-bulk" name="bulk" rows="4" placeholder="Spannung ; Volt (V)&#10;Strom ; Ampere (A)"></textarea></div>
        <?php if ($myClass !== ''): ?><label class="poll-multi"><input type="checkbox" name="share" value="1"> Mit meiner Klasse (<?= e($myClass) ?>) teilen</label><?php endif; ?>
        <button class="btn"><?= icon('plus') ?> Stapel anlegen</button>
    </form>
</div>
<datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
<?php layout_end();
