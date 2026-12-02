<?php
/** Lernmaterial — browse, upload and download learning materials. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';
require APP_ROOT . '/includes/materials.php';

$me = require_login();
$meId = (int) $me['id'];
$errors = [];
$form = ['title' => '', 'description' => '', 'subject' => '', 'class_name' => $me['class_name']];

/* ---------- Actions ---------- */
if (is_post()) {
    live_topic('materials');
    if (input('do') === 'delete') {
        $m = q_one('SELECT * FROM materials WHERE id = ?', [input_int('id')]);
        if ($m && ((int) $m['user_id'] === $meId || is_admin($me))) {
            delete_material_files($m);
            q_exec('DELETE FROM materials WHERE id = ?', [$m['id']]);
            flash('success', 'Material gelöscht.');
        }
        redirect(url('/home/app/assets/'));
    }

    foreach ($form as $k => $_) {
        $form[$k] = input($k);
    }
    $form['class_name'] = strtoupper($form['class_name']);
    if (str_len($form['title']) < 3 || str_len($form['title']) > 160) {
        $errors[] = 'Bitte gib einen Titel mit 3–160 Zeichen an.';
    }
    if (str_len($form['description']) > 1000 || str_len($form['subject']) > 64 || str_len($form['class_name']) > 32) {
        $errors[] = 'Beschreibung, Fach oder Klasse sind zu lang.';
    }
    $bookId = input_int('book_id') ?: null;
    $bookPage = input('book_page');
    if ($bookId !== null && !book_usable(q_one('SELECT * FROM books WHERE id = ?', [$bookId]), $me)) {
        $errors[] = 'Dieses Schulbuch ist nicht in deinem Regal.';
    } elseif (str_len($bookPage) > 16) {
        $errors[] = 'Die Seitenangabe ist zu lang.';
    }
    if ($bookId === null) {
        $bookPage = '';
    }
    if ((int) q_val('SELECT COUNT(*) FROM materials WHERE user_id = ? AND created_at > ?', [$meId, time() - 3600]) >= 20) {
        $errors[] = 'Du hast in der letzten Stunde schon viele Dateien hochgeladen. Bitte warte etwas.';
    }
    $docs = uploaded_files('file');
    $photos = uploaded_files('images');
    if (!$docs && !$photos) {
        $errors[] = 'Bitte wähle eine Datei oder mindestens ein Foto aus.';
    } elseif (count($photos) > MATERIAL_MAX_IMAGES) {
        $errors[] = 'Höchstens ' . MATERIAL_MAX_IMAGES . ' Fotos pro Material.';
    }

    if (!$errors) {
        $doc = null;
        $savedImages = [];
        if ($docs) {
            $doc = store_upload($docs[0]);
            if (is_string($doc)) {
                $errors[] = $doc;
                $doc = null;
            }
        }
        foreach ($errors ? [] : $photos as $i => $photo) {
            $img = store_image($photo, IMAGE_DIR, 2000, false, 480);
            if (is_string($img)) {
                $errors[] = 'Foto ' . ($i + 1) . ': ' . $img;
                break;
            }
            $savedImages[] = $img;
        }

        if ($errors) {
            // Roll back files that were already stored.
            if ($doc) {
                @unlink(UPLOAD_DIR . '/' . $doc['stored']);
            }
            foreach ($savedImages as $img) {
                delete_image_file(IMAGE_DIR, $img['stored']);
            }
        } else {
            $course = course_for_new($me);
            $materialId = db_tx(function () use ($meId, $form, $doc, $savedImages, $bookId, $bookPage, $course) {
                q_exec(
                    'INSERT INTO materials (user_id, title, description, subject, class_name, stored_name, original_name, mime, size, created_at, book_id, book_page, course_id)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$meId, $form['title'], $form['description'], $form['subject'], $form['class_name'],
                     $doc['stored'] ?? '', $doc['original'] ?? '', $doc['mime'] ?? '',
                     ($doc['size'] ?? 0) + array_sum(array_column($savedImages, 'size')), time(), $bookId, $bookPage, $course]
                );
                $id = db_last_id();
                foreach ($savedImages as $sort => $img) {
                    q_exec(
                        'INSERT INTO material_images (material_id, stored_name, width, height, size, sort, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                        [$id, $img['stored'], $img['width'], $img['height'], $img['size'], $sort, time()]
                    );
                }
                return $id;
            });
            wordfilter_check('material', (int) $materialId, $form['title'] . ' ' . $form['description']);
            flash('success', 'Material hochgeladen. Danke fürs Teilen! 📚');
            redirect(url('/home/app/assets/', ['id' => $materialId]));
        }
    }
}

/* ---------- Detail view ---------- */
$id = input_int('id');
if ($id > 0) {
    $m = q_one(
        'SELECT m.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, u.last_seen FROM materials m JOIN users u ON u.id = m.user_id WHERE m.id = ?',
        [$id]
    );
    $m = $m && course_visible((int) $m['course_id']) ? $m : null;   // Lehrgänge
    layout_start($m['title'] ?? 'Material', ['active' => 'apps', 'back' => url('/home/app/assets/'), 'narrow' => true, 'topics' => ['materials']]);
    if (!$m) {
        echo empty_state('file', 'Material nicht gefunden', 'Vielleicht wurde es gelöscht.');
    } else {
        $download = url('/api/', ['action' => 'download', 'id' => $m['id']]);
        $hasFile = $m['stored_name'] !== '';
        $images = q_all('SELECT id, width, height FROM material_images WHERE material_id = ? ORDER BY sort, id', [$m['id']]);
        $meta = array_filter([
            $hasFile ? $m['original_name'] : '',
            $images ? count($images) . ' Foto' . (count($images) === 1 ? '' : 's') : '',
            format_bytes((int) $m['size']),
            $hasFile ? (int) $m['downloads'] . ' Downloads' : '',
        ]);
        ?>
        <div class="panel">
            <div style="display:flex;gap:14px;align-items:center;margin-bottom:14px">
                <span class="tile-icon" style="margin:0;width:56px;height:56px;font-weight:800;font-size:12px"><?= $hasFile ? e(material_ext($m)) : icon('image') ?></span>
                <div><h1 style="font-size:20px"><?= e($m['title']) ?></h1><p class="muted small"><?= e(implode(' · ', $meta)) ?></p></div>
            </div>
            <?php if ($m['subject'] !== '' || $m['class_name'] !== ''): ?>
                <p style="display:flex;gap:6px;margin-bottom:12px">
                    <?php if ($m['subject'] !== ''): ?><span class="badge"><?= e($m['subject']) ?></span><?php endif; ?>
                    <?php if ($m['class_name'] !== ''): ?><a class="badge" href="<?= e(url('/assets/lesson-material/class/', ['c' => $m['class_name']])) ?>">Klasse <?= e($m['class_name']) ?></a><?php endif; ?>
                </p>
            <?php endif; ?>
            <?php if (!empty($m['book_id'])): $book = q_one('SELECT * FROM books WHERE id = ?', [(int) $m['book_id']]); ?>
                <?php if ($book): ?><p style="margin-bottom:12px"><?= book_ref($book, (string) $m['book_page']) ?></p><?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($m['description'])): ?><p class="post-body" style="margin-bottom:14px"><?= rich_text($m['description']) ?></p><?php endif; ?>
            <?php if ($images): ?>
                <div class="gallery<?= count($images) === 1 ? ' single' : '' ?>">
                    <?php foreach ($images as $n => $img): ?>
                        <a href="<?= e(material_image_url((int) $img['id'])) ?>" data-lightbox="material" aria-label="Foto <?= $n + 1 ?> öffnen">
                            <img src="<?= e(material_image_url((int) $img['id'], count($images) > 1)) ?>" alt="<?= e($m['title']) ?> – Foto <?= $n + 1 ?>" loading="lazy" decoding="async" width="<?= (int) $img['width'] ?>" height="<?= (int) $img['height'] ?>">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($hasFile && str_starts_with($m['mime'], 'image/')): ?>
                <img src="<?= e($download) ?>" alt="<?= e($m['title']) ?>" style="max-width:100%;border-radius:8px;margin-bottom:14px">
            <?php endif; ?>
            <?php if ($hasFile): ?>
                <a class="btn btn-block" href="<?= e($download) ?>" <?= $m['mime'] === 'application/pdf' ? 'target="_blank"' : 'download' ?>><?= icon('download') ?> <?= $m['mime'] === 'application/pdf' ? 'Öffnen' : 'Herunterladen' ?></a>
            <?php endif; ?>
        </div>
        <a class="panel" href="<?= e(profile_url($m)) ?>" style="display:flex;gap:12px;align-items:center">
            <?= avatar($m) ?><span style="flex:1"><span class="muted small">Geteilt von</span><br><strong><?= e($m['display_name']) ?></strong> <?= role_badge($m) ?></span>
            <span class="muted small"><?= e(date('d.m.Y', (int) $m['created_at'])) ?></span>
        </a>
        <?php if ((int) $m['user_id'] !== $meId): ?><p class="small" style="text-align:center"><?= report_link_html('material', (int) $m['id'], url('/home/app/assets/', ['id' => $m['id']])) ?> <?= course_badge((int) $m['course_id']) ?></p><?php endif; ?>
        <?php if ((int) $m['user_id'] === $meId || is_admin($me)): ?>
            <form method="post" data-confirm="Material endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                <button class="btn btn-danger btn-block"><?= icon('trash') ?> Löschen</button></form>
        <?php endif; ?>
        <?php
    }
    layout_end();
    exit;
}

/* ---------- List ---------- */
$q = input('q');
$subject = input('subject');
$class = strtoupper(input('class'));
$mine = input('mine') === '1';

$where = ['1=1'];
$params = [];
if ($q !== '') {
    $where[] = "(m.title LIKE ? ESCAPE '!' OR m.description LIKE ? ESCAPE '!' OR m.original_name LIKE ? ESCAPE '!')";
    array_push($params, like_pattern($q), like_pattern($q), like_pattern($q));
}
if ($subject !== '') {
    $where[] = 'm.subject = ?';
    $params[] = $subject;
}
if ($class !== '') {
    $where[] = 'm.class_name = ?';
    $params[] = $class;
}
if ($mine) {
    $where[] = 'm.user_id = ?';
    $params[] = $meId;
}
$filterBook = input_int('book') ? q_one('SELECT * FROM books WHERE id = ?', [input_int('book')]) : null;
if ($filterBook) {
    $where[] = 'm.book_id = ?';
    $params[] = (int) $filterBook['id'];
}
$myBooks = books_for($me);
[$cw, $cp] = course_filter('m.course_id');   // Lehrgänge
$where[] = $cw;
$params = array_merge($params, $cp);
$materials = q_all(
    'SELECT ' . MATERIAL_LIST_COLUMNS . ' FROM materials m JOIN users u ON u.id = m.user_id WHERE ' . implode(' AND ', $where) . ' ORDER BY m.id DESC LIMIT 100',
    $params
);
$subjects = array_column(q_all("SELECT DISTINCT subject FROM materials WHERE subject != '' ORDER BY subject"), 'subject');
$showUpload = $errors || input('upload') === '1';

layout_start('Lernmaterial', [
    'topics' => ['materials'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/assets/', ['upload' => 1])) . '#upload" aria-label="Hochladen">' . icon('upload') . '</a>',
]);
?>
<div class="page-head">
    <div><h1>Lernmaterial</h1><p>Geteilt von Lehrkräften und Schüler:innen der LBS1.</p></div>
    <a class="btn hide-mobile" href="<?= e(url('/home/app/assets/', ['upload' => 1])) ?>#upload"><?= icon('upload') ?> Hochladen</a>
</div>

<form class="search-bar" method="get" role="search">
    <input type="search" name="q" value="<?= e($q) ?>" placeholder="Material suchen…" enterkeyhint="search">
    <?php if ($class !== ''): ?><input type="hidden" name="class" value="<?= e($class) ?>"><?php endif; ?>
    <?php if ($mine): ?><input type="hidden" name="mine" value="1"><?php endif; ?>
    <button class="btn" aria-label="Suchen"><?= icon('search') ?></button>
</form>

<?php if ($filterBook): ?>
    <div class="panel" style="display:flex;gap:12px;align-items:center">
        <?= book_cover($filterBook, 'sm') ?>
        <div style="flex:1;min-width:0"><span class="muted small">Material zum Buch</span><br><strong><?= e($filterBook['title']) ?></strong></div>
        <a class="btn btn-sm" href="<?= e(book_open_url($filterBook)) ?>" target="_blank" rel="noopener noreferrer"><?= icon('external') ?> Öffnen</a>
    </div>
<?php endif; ?>

<div class="chips">
    <a class="chip <?= !$mine && $subject === '' && $class === '' && !$filterBook ? 'active' : '' ?>" href="<?= e(url('/home/app/assets/')) ?>">Alle</a>
    <a class="chip" href="<?= e(url('/home/app/books/')) ?>"><?= icon('library') ?> Schulbücher</a>
    <a class="chip <?= $mine ? 'active' : '' ?>" href="<?= e(url('/home/app/assets/', ['mine' => 1])) ?>">Meine</a>
    <?php if ($me['class_name'] !== ''): ?>
        <a class="chip <?= $class === $me['class_name'] ? 'active' : '' ?>" href="<?= e(url('/home/app/assets/', ['class' => $me['class_name']])) ?>">Klasse <?= e($me['class_name']) ?></a>
    <?php endif; ?>
    <?php foreach ($subjects as $s): ?>
        <a class="chip <?= $subject === $s ? 'active' : '' ?>" href="<?= e(url('/home/app/assets/', ['subject' => $s])) ?>"><?= e($s) ?></a>
    <?php endforeach; ?>
</div>

<?php if ($materials): ?>
    <div class="list"><?php foreach ($materials as $m) { echo render_material_item($m); } ?></div>
<?php else: ?>
    <?= empty_state('book', 'Noch kein Material', $q !== '' || $subject !== '' || $class !== '' || $mine ? 'Für diese Auswahl gibt es nichts.' : 'Teile als Erste:r deine Unterlagen mit der Schule.') ?>
<?php endif; ?>

<details class="panel" id="upload" style="margin-top:16px" <?= $showUpload ? 'open' : '' ?>>
    <summary style="cursor:pointer;font-weight:700;font-size:17px;list-style:none;display:flex;gap:8px;align-items:center"><?= icon('upload') ?> Material hochladen</summary>
    <div style="margin-top:14px">
        <?php if ($errors): ?><div class="alert alert-error"><?= e($errors[0]) ?></div><?php endif; ?>
        <form method="post" enctype="multipart/form-data" class="form">
            <?= csrf_field() ?>
            <div class="field">
                <span class="label">Fotos <span class="muted">(z. B. Tafelbild, Mitschrift – max. <?= MATERIAL_MAX_IMAGES ?>)</span></span>
                <label class="photo-drop" for="images">
                    <?= icon('camera') ?>
                    <span><strong>Fotos aufnehmen oder auswählen</strong><br><span class="muted small">JPG, PNG, WebP · werden automatisch verkleinert</span></span>
                </label>
                <input type="file" id="images" name="images[]" accept="image/*" multiple data-resize="2000" data-preview="#photo-preview" data-max="<?= MATERIAL_MAX_IMAGES ?>" class="visually-hidden">
                <div class="photo-preview" id="photo-preview"></div>
            </div>
            <div class="field"><label for="file">Datei <span class="muted">(optional, wenn Fotos gewählt)</span></label><input type="file" id="file" name="file" accept=".<?= e(implode(',.', array_keys(MATERIAL_TYPES))) ?>">
                <p class="hint">Max. <?= e(format_bytes(max_upload_bytes())) ?> · PDF, Office, OpenDocument, Bilder, Text, ZIP</p></div>
            <?= course_select_field($me) ?>
            <div class="field"><label for="title">Titel</label><input type="text" id="title" name="title" value="<?= e($form['title']) ?>" maxlength="160" required placeholder="z. B. Zusammenfassung Ohmsches Gesetz"></div>
            <div class="form-row">
                <div class="field"><label for="subject">Fach</label><input type="text" id="subject" name="subject" value="<?= e($form['subject']) ?>" maxlength="64" list="subjects"></div>
                <div class="field"><label for="class_name">Klasse</label><input type="text" id="class_name" name="class_name" value="<?= e($form['class_name']) ?>" maxlength="32" placeholder="leer = für alle"></div>
            </div>
            <?php if ($myBooks): ?>
                <div class="form-row">
                    <div class="field"><label for="book_id">Schulbuch <span class="muted">(digi4school)</span></label><?= book_select($myBooks, input_int('book_id') ?: ($filterBook['id'] ?? null)) ?></div>
                    <div class="field"><label for="book_page">Seite</label><input type="text" id="book_page" name="book_page" value="<?= e(input('book_page')) ?>" maxlength="16" placeholder="z. B. 42 oder 42–45" inputmode="numeric"></div>
                </div>
            <?php else: ?>
                <p class="muted small">Tipp: Trag deine <a class="text-link" href="<?= e(url('/home/app/books/')) ?>">Schulbücher</a> ein, um Material mit einer Buchseite zu verknüpfen.</p>
            <?php endif; ?>
            <div class="field"><label for="description">Beschreibung <span class="muted">(optional)</span></label><textarea id="description" name="description" maxlength="1000" rows="3"><?= e($form['description']) ?></textarea></div>
            <datalist id="subjects"><?php foreach (SUBJECTS as $s): ?><option value="<?= e($s) ?>"><?php endforeach; ?></datalist>
            <p class="muted small">Lade nur eigene oder freigegebene Inhalte hoch (siehe <a class="text-link" href="<?= e(url('/legal/terms-of-service/')) ?>">Nutzungsbedingungen</a>).</p>
            <button class="btn"><?= icon('upload') ?> Hochladen</button>
        </form>
    </div>
</details>
<?php layout_end();
