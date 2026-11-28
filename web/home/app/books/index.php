<?php
/** Schulbücher — digi4school bookshelf (personal + class books). */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];
$teacher = is_teacher($me);
$errors = [];
$editId = input_int('edit');
$form = ['title' => '', 'subject' => '', 'publisher' => '', 'd4s_url' => '', 'class_name' => ''];

if (is_post()) {
    live_topic('books');
    $do = input('do');

    if ($do === 'delete') {
        $book = q_one('SELECT * FROM books WHERE id = ?', [input_int('id')]);
        if ($book && can_edit_book($book, $me)) {
            q_exec("UPDATE materials SET book_id = NULL, book_page = '' WHERE book_id = ?", [$book['id']]);
            q_exec('UPDATE lessons SET book_id = NULL WHERE book_id = ?', [$book['id']]);
            q_exec('DELETE FROM books WHERE id = ?', [$book['id']]);
            flash('success', 'Buch entfernt.');
        }
        redirect(url('/home/app/books/'));
    }

    if ($do === 'class_link' && $teacher) {
        $class = strtoupper(input('class_name'));
        $link = d4s_url(input('d4s_url'));
        if ($class === '' || str_len($class) > 32) {
            $errors[] = 'Bitte gib eine Klasse an.';
        } elseif ($link === null) {
            $errors[] = 'Bitte gib einen Link von digi4school.at ein.';
        } else {
            q_exec('DELETE FROM class_links WHERE class_name = ?', [$class]);
            if ($link !== '') {
                q_exec('INSERT INTO class_links (class_name, d4s_url, updated_by, updated_at) VALUES (?, ?, ?, ?)', [$class, $link, $meId, time()]);
            }
            flash('success', $link === '' ? "Klassen-Link für $class entfernt." : "digi4school-Klasse für $class gespeichert.");
            redirect(url('/home/app/books/'));
        }
    }

    if ($do === 'save') {
        foreach ($form as $k => $_) {
            $form[$k] = input($k);
        }
        $form['class_name'] = $teacher ? strtoupper($form['class_name']) : '';
        $link = d4s_url($form['d4s_url']);
        $existing = $editId ? q_one('SELECT * FROM books WHERE id = ?', [$editId]) : null;

        if ($editId && (!$existing || !can_edit_book($existing, $me))) {
            redirect(url('/home/app/books/'));
        }
        if (str_len($form['title']) < 2 || str_len($form['title']) > 160) {
            $errors[] = 'Bitte gib den Buchtitel an (2–160 Zeichen).';
        } elseif (str_len($form['subject']) > 64 || str_len($form['publisher']) > 80 || str_len($form['class_name']) > 32) {
            $errors[] = 'Fach, Verlag oder Klasse sind zu lang.';
        } elseif ($link === null) {
            $errors[] = 'Der Link muss zu digi4school.at führen (z. B. aus der Adresszeile, wenn das Buch offen ist).';
        } elseif (!$editId && (int) q_val('SELECT COUNT(*) FROM books WHERE owner_id = ?', [$meId]) >= 100) {
            $errors[] = 'Du hast schon 100 Bücher eingetragen.';
        }

        if (!$errors) {
            $values = [$form['title'], $form['subject'], $form['publisher'], $link, $form['class_name']];
            if ($existing) {
                q_exec('UPDATE books SET title = ?, subject = ?, publisher = ?, d4s_url = ?, class_name = ? WHERE id = ?', [...$values, $existing['id']]);
                flash('success', 'Buch gespeichert.');
            } else {
                q_exec('INSERT INTO books (title, subject, publisher, d4s_url, class_name, owner_id, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)', [...$values, $meId, time()]);
                flash('success', $form['class_name'] !== '' ? 'Buch für Klasse ' . $form['class_name'] . ' hinzugefügt.' : 'Buch zu deinem Regal hinzugefügt. 📚');
            }
            redirect(url('/home/app/books/'));
        }
    }
}

if ($editId && !is_post()) {
    $existing = q_one('SELECT * FROM books WHERE id = ?', [$editId]);
    if ($existing && can_edit_book($existing, $me)) {
        $form = array_intersect_key($existing, $form);
    } else {
        $editId = 0;
    }
}

$books = books_for($me);
if ($teacher) {
    // Teachers also see the class books they manage for other classes.
    $ids = array_column($books, 'id');
    foreach (q_all("SELECT b.*, u.display_name AS owner_name FROM books b JOIN users u ON u.id = b.owner_id WHERE b.owner_id = ? AND b.class_name != ''", [$meId]) as $b) {
        if (!in_array($b['id'], $ids)) {
            $books[] = $b;
        }
    }
}
$usage = [];
foreach (q_all('SELECT book_id, COUNT(*) AS n FROM materials WHERE book_id IS NOT NULL GROUP BY book_id') as $r) {
    $usage[(int) $r['book_id']] = (int) $r['n'];
}
$classLink = class_d4s_link((string) $me['class_name']);
$classLinks = $teacher ? q_all('SELECT * FROM class_links ORDER BY class_name') : [];
$showForm = $errors || $editId || input('add') === '1';

layout_start('Schulbücher', [
    'topics' => ['books'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/books/', ['add' => 1])) . '#book-form" aria-label="Buch hinzufügen">' . icon('plus') . '</a>',
]);
?>
<div class="page-head">
    <div><h1>Schulbücher</h1><p>Deine E-Books von digi4school – mit einem Tipp geöffnet.</p></div>
    <a class="btn hide-mobile" href="<?= e(url('/home/app/books/', ['add' => 1])) ?>#book-form"><?= icon('plus') ?> Buch hinzufügen</a>
</div>

<div class="panel d4s-panel">
    <div class="d4s-brand"><span class="d4s-logo">d4s</span><div><strong>digi4school</strong><br><span class="muted small">Melde dich direkt bei digi4school an. CONNEX speichert keine Zugangsdaten.</span></div></div>
    <div class="d4s-actions">
        <a class="btn" href="<?= e(D4S_HOME) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?> digi4school öffnen</a>
        <?php if ($classLink): ?>
            <a class="btn btn-secondary" href="<?= e($classLink) ?>" target="_blank" rel="noopener noreferrer"><?= icon('users') ?> Klasse <?= e($me['class_name']) ?> beitreten</a>
        <?php endif; ?>
    </div>
    <p class="muted small">Neues Buch? Den Code findest du auf dem Sticker hinten am gedruckten Schulbuch – einlösen kannst du ihn auf digi4school.</p>
</div>

<?php if ($errors && !$showForm): ?><div class="alert alert-error"><?= e($errors[0]) ?></div><?php endif; ?>

<?php if ($books): ?>
    <div class="bookshelf">
        <?php foreach ($books as $b): $n = $usage[(int) $b['id']] ?? 0; ?>
            <article class="book">
                <a href="<?= e(book_open_url($b)) ?>" target="_blank" rel="noopener noreferrer" class="book-open" aria-label="<?= e($b['title']) ?> in digi4school öffnen"><?= book_cover($b) ?></a>
                <div class="book-info">
                    <h3><?= e($b['title']) ?></h3>
                    <p class="muted small"><?= e(implode(' · ', array_filter([$b['publisher'], $b['class_name'] !== '' ? 'Klasse ' . $b['class_name'] : 'Privat']))) ?></p>
                    <?php if ($n): ?><a class="small text-link" href="<?= e(url('/home/app/assets/', ['book' => $b['id']])) ?>"><?= $n ?> Material<?= $n > 1 ? 'ien' : '' ?></a><?php endif; ?>
                </div>
                <div class="book-actions">
                    <a class="btn btn-sm" href="<?= e(book_open_url($b)) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?> Öffnen</a>
                    <?php if (can_edit_book($b, $me)): ?>
                        <a class="icon-btn" href="<?= e(url('/home/app/books/', ['edit' => $b['id']])) ?>#book-form" aria-label="Bearbeiten"><?= icon('edit') ?></a>
                        <form method="post" class="inline-form" data-confirm="„<?= e($b['title']) ?>“ entfernen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
                            <button class="icon-btn" aria-label="Entfernen"><?= icon('trash') ?></button></form>
                    <?php endif; ?>
                </div>
            </article>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <section class="panel how-to">
        <h2>Dein Bücherregal ist noch leer 📚</h2>
        <p class="muted" style="margin-bottom:14px"><?= $teacher
            ? 'Trag Bücher für dich oder gleich für eine ganze Klasse ein – deine Schüler:innen sehen sie dann automatisch.'
            : 'Bücher, die deine Lehrkraft für deine Klasse einträgt, erscheinen hier automatisch. Eigene Bücher fügst du so hinzu:' ?></p>
        <ol class="how-steps">
            <li><span class="how-num">1</span><div><strong>digi4school öffnen</strong><p class="muted small">Tippe oben auf „digi4school öffnen“ und melde dich dort mit deinem digi4school-Konto an.</p></div></li>
            <li><span class="how-num">2</span><div><strong>Buch öffnen &amp; Adresse kopieren</strong><p class="muted small">Öffne dein Buch und kopiere die Adresse aus der Adresszeile (lange drücken → Kopieren).</p></div></li>
            <li><span class="how-num">3</span><div><strong>Hier einfügen</strong><p class="muted small">Tippe auf „Buch hinzufügen“, dann „Link einfügen“, gib den Titel ein – fertig!</p></div></li>
        </ol>
        <a class="btn" href="<?= e(url('/home/app/books/', ['add' => 1])) ?>#book-form"><?= icon('plus') ?> Buch hinzufügen</a>
        <a class="btn btn-ghost" href="<?= e(url('/help/')) ?>#books">Mehr Hilfe</a>
    </section>
<?php endif; ?>

<details class="panel" id="book-form" style="margin-top:16px" <?= $showForm ? 'open' : '' ?>>
    <summary style="cursor:pointer;font-weight:700;font-size:17px;list-style:none;display:flex;gap:8px;align-items:center"><?= icon($editId ? 'edit' : 'plus') ?> <?= $editId ? 'Buch bearbeiten' : 'Buch hinzufügen' ?></summary>
    <div style="margin-top:14px">
        <?php if ($errors && $showForm): ?><div class="alert alert-error"><?= e($errors[0]) ?></div><?php endif; ?>
        <form method="post" class="form" action="<?= e(url('/home/app/books/', $editId ? ['edit' => $editId] : [])) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="save">
            <div class="field"><label for="title">Buchtitel</label><input type="text" id="title" name="title" value="<?= e($form['title']) ?>" maxlength="160" required placeholder="z. B. Mathematik für Berufsschulen 2"></div>
            <div class="form-row">
                <div class="field"><label for="subject">Fach</label><input type="text" id="subject" name="subject" value="<?= e($form['subject']) ?>" maxlength="64" list="subjects"></div>
                <div class="field"><label for="publisher">Verlag <span class="muted">(optional)</span></label><input type="text" id="publisher" name="publisher" value="<?= e($form['publisher']) ?>" maxlength="80" placeholder="z. B. Trauner, Veritas"></div>
            </div>
            <div class="field">
                <label for="d4s_url">digi4school-Link <span class="muted">(optional)</span></label>
                <div class="input-with-button">
                    <input type="url" id="d4s_url" name="d4s_url" value="<?= e($form['d4s_url']) ?>" maxlength="500" placeholder="https://digi4school.at/…" inputmode="url" data-d4s-check="#d4s-status" autocomplete="off">
                    <button type="button" class="btn btn-secondary" data-paste-into="#d4s_url" hidden><?= icon('file') ?> Link einfügen</button>
                </div>
                <p class="hint" id="d4s-status">So geht's: Buch auf digi4school öffnen → Adresse oben kopieren → hier einfügen. Ohne Link öffnet „Öffnen“ einfach deine digi4school-Startseite.</p>
            </div>
            <?php if ($teacher): ?>
                <div class="field">
                    <label for="class_name">Für Klasse <span class="muted">(leer = nur für dich)</span></label>
                    <input type="text" id="class_name" name="class_name" value="<?= e($form['class_name']) ?>" maxlength="32" placeholder="z. B. 2B">
                    <p class="hint">Alle Schüler:innen dieser Klasse sehen das Buch automatisch in ihrem Regal.</p>
                </div>
            <?php endif; ?>
            <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
            <div style="display:flex;gap:8px">
                <button class="btn"><?= icon('check') ?> Speichern</button>
                <?php if ($editId): ?><a class="btn btn-secondary" href="<?= e(url('/home/app/books/')) ?>">Abbrechen</a><?php endif; ?>
            </div>
        </form>
    </div>
</details>

<?php if ($teacher): ?>
    <div class="panel" id="class-links">
        <h2>digi4school-Klassen</h2>
        <p class="muted small" style="margin-bottom:12px">Hinterlege den Einladungslink deiner digi4school-Klasse. Schüler:innen sehen dann oben den Button „Klasse beitreten“.</p>
        <?php if ($classLinks): ?>
            <div class="list">
                <?php foreach ($classLinks as $cl): ?>
                    <div class="list-item">
                        <span class="tile-icon" style="margin:0;width:38px;height:38px;font-weight:800;font-size:12px"><?= e(str_cut($cl['class_name'], 4)) ?></span>
                        <div class="grow"><div class="title">Klasse <?= e($cl['class_name']) ?></div><div class="sub"><?= e($cl['d4s_url']) ?></div></div>
                        <form method="post" class="inline-form" data-confirm="Link für <?= e($cl['class_name']) ?> entfernen?"><?= csrf_field() ?><input type="hidden" name="do" value="class_link"><input type="hidden" name="class_name" value="<?= e($cl['class_name']) ?>"><input type="hidden" name="d4s_url" value="">
                            <button class="icon-btn" aria-label="Entfernen"><?= icon('trash') ?></button></form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <form method="post" class="form">
            <?= csrf_field() ?>
            <input type="hidden" name="do" value="class_link">
            <div class="form-row">
                <div class="field"><label for="cl_class">Klasse</label><input type="text" id="cl_class" name="class_name" maxlength="32" required placeholder="z. B. 2B"></div>
                <div class="field"><label for="cl_url">Einladungslink</label><input type="url" id="cl_url" name="d4s_url" maxlength="500" required placeholder="https://digi4school.at/…"></div>
            </div>
            <button class="btn btn-secondary"><?= icon('check') ?> Speichern</button>
        </form>
    </div>
<?php endif; ?>
<?php layout_end();
