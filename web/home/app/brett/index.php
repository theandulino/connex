<?php
/** Schwarzes Brett — sell/give away books and tools, lost & found, car pools to the Lehrgang. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

const BOARD_KINDS = [
    'sell'   => ['Verkaufe', '💰'],
    'free'   => ['Verschenke', '🎁'],
    'search' => ['Suche', '🔎'],
    'ride'   => ['Fahrgemeinschaft', '🚗'],
    'lost'   => ['Verloren', '❓'],
    'found'  => ['Gefunden', '📦'],
];

$me = require_login();
$meId = (int) $me['id'];
$error = '';
$itemId = input_int('id');
$base = url('/home/app/brett/');

// Done items disappear after 30 days, everything else after half a year.
foreach (q_all('SELECT id, stored_name FROM board_items WHERE (done = 1 AND created_at < ?) OR created_at < ?', [time() - 86400 * 30, time() - 86400 * 180]) as $old) {
    delete_image_file(IMAGE_DIR, $old['stored_name']);
    q_exec('DELETE FROM board_items WHERE id = ?', [$old['id']]);
}

if (is_post()) {
    live_topic('board');
    $do = input('do');
    $item = $itemId ? q_one('SELECT * FROM board_items WHERE id = ?', [$itemId]) : null;
    $item = $item && course_visible((int) $item['course_id']) ? $item : null;   // Lehrgänge
    $own = $item && ((int) $item['user_id'] === $meId || is_admin($me));

    if ($do === 'delete' && $own) {
        delete_image_file(IMAGE_DIR, $item['stored_name']);
        q_exec('DELETE FROM board_items WHERE id = ?', [$item['id']]);
        flash('success', 'Eintrag gelöscht.');
        redirect($base);
    }
    if ($do === 'done' && $own) {
        q_exec('UPDATE board_items SET done = 1 - done WHERE id = ?', [$item['id']]);
        redirect(url('/home/app/brett/', ['id' => $item['id']]));
    }
    if ($do === 'reply' && $item) {
        $body = input('body');
        if ($body === '' || str_len($body) > 500) {
            flash('error', 'Die Antwort muss 1–500 Zeichen haben.');
        } elseif ((int) q_val('SELECT COUNT(*) FROM board_replies WHERE user_id = ? AND created_at > ?', [$meId, time() - 60]) >= 5) {
            flash('error', 'Nicht so schnell – warte kurz.');
        } else {
            q_exec('INSERT INTO board_replies (item_id, user_id, body, created_at) VALUES (?, ?, ?, ?)', [$item['id'], $meId, $body, time()]);
            // Owner + everybody who answered before gets told.
            $notify = array_unique(array_merge([(int) $item['user_id']], array_map(fn($r) => (int) $r['user_id'], q_all('SELECT DISTINCT user_id FROM board_replies WHERE item_id = ?', [$item['id']]))));
            push_queue(array_diff($notify, [$meId]), 'comments', [
                'title' => $me['display_name'] . ' zu „' . str_cut($item['title'], 40) . '“',
                'body' => $body,
                'url' => url('/home/app/brett/', ['id' => $item['id']]),
                'tag' => 'board-' . $item['id'],
            ]);
        }
        redirect(url('/home/app/brett/', ['id' => $item['id']]) . '#replies');
    }
    if ($do === 'delete_reply') {
        $r = q_one('SELECT * FROM board_replies WHERE id = ?', [input_int('reply')]);
        if ($r && ((int) $r['user_id'] === $meId || is_admin($me))) {
            q_exec('DELETE FROM board_replies WHERE id = ?', [$r['id']]);
        }
        redirect(url('/home/app/brett/', ['id' => (int) ($r['item_id'] ?? 0)]) . '#replies');
    }
    if ($do === 'add') {
        $kind = input('kind');
        $title = input('title');
        $body = input('body');
        $price = input('price');
        $place = input('place');
        $when = input('ride_at');
        $rideAt = $kind === 'ride' && $when !== '' ? strtotime($when) : null;
        $photo = $_FILES['photo'] ?? null;
        $hasPhoto = $photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!isset(BOARD_KINDS[$kind])) {
            $error = 'Bitte wähle, worum es geht.';
        } elseif (str_len($title) < 3 || str_len($title) > 120) {
            $error = 'Der Titel muss 3–120 Zeichen haben.';
        } elseif (str_len($body) > 1500 || str_len($price) > 30 || str_len($place) > 120) {
            $error = 'Ein Feld ist zu lang.';
        } elseif ($kind === 'ride' && ($rideAt === null || $rideAt === false || $rideAt < time() - 3600)) {
            $error = 'Bitte gib an, wann ihr fahrt.';
        } elseif ((int) q_val('SELECT COUNT(*) FROM board_items WHERE user_id = ? AND created_at > ?', [$meId, time() - 86400]) >= 10) {
            $error = 'Du hast heute schon viele Einträge erstellt.';
        } else {
            $img = $hasPhoto ? store_image($photo, IMAGE_DIR, 1600, false, 640) : null;
            if (is_string($img)) {
                $error = $img;
            } else {
                q_exec(
                    'INSERT INTO board_items (user_id, kind, title, body, price, place, ride_at, stored_name, width, height, created_at, course_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$meId, $kind, $title, $body === '' ? null : $body, $price, $place, $rideAt ?: null, $img['stored'] ?? null, $img['width'] ?? 0, $img['height'] ?? 0, time(), course_for_new($me)]
                );
                $newId = db_last_id();
                wordfilter_check('board', $newId, $title . ' ' . $body . ' ' . $place);
                flash('success', 'Eintrag veröffentlicht.');
                redirect(url('/home/app/brett/', ['id' => $newId]));
            }
        }
    }
}

$board_img = fn(array $it, bool $thumb) => url('/api/', ['action' => 'image', 'kind' => 'board', 'id' => $it['id']] + ($thumb ? ['t' => 1] : []));
$meta = function (array $it): string {
    $parts = [];
    if ($it['kind'] === 'ride' && $it['ride_at']) {
        $parts[] = '🗓 ' . day_label((int) $it['ride_at']) . ', ' . date('H:i', (int) $it['ride_at']) . ' Uhr';
    }
    if ($it['price'] !== '') {
        $parts[] = '💶 ' . $it['price'];
    }
    if ($it['place'] !== '') {
        $parts[] = ($it['kind'] === 'ride' ? '🛣 ' : '📍 ') . $it['place'];
    }
    return implode(' · ', array_map('e', $parts));
};

/* ---------- one entry ---------- */
if ($itemId && !is_post()) {
    $it = q_one('SELECT b.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, u.last_seen, u.class_name FROM board_items b JOIN users u ON u.id = b.user_id WHERE b.id = ?', [$itemId]);
    if (!$it || !course_visible((int) $it['course_id'])) {
        flash('error', 'Diesen Eintrag gibt es nicht mehr.');
        redirect($base);
    }
    [$label, $emoji] = BOARD_KINDS[$it['kind']] ?? ['Eintrag', '📌'];
    $own = (int) $it['user_id'] === $meId || is_admin($me);
    $replies = q_all('SELECT r.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role FROM board_replies r JOIN users u ON u.id = r.user_id WHERE r.item_id = ? ORDER BY r.id', [$itemId]);
    layout_start($it['title'], ['active' => 'apps', 'narrow' => true, 'back' => $base, 'topics' => ['board']]);
    ?>
    <article class="panel board-detail<?= (int) $it['done'] ? ' done' : '' ?>">
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:8px">
            <span class="badge"><?= $emoji ?> <?= e($label) ?></span>
            <?php if ((int) $it['done']): ?><span class="badge badge-admin"><?= in_array($it['kind'], ['sell', 'free'], true) ? 'Weg' : 'Erledigt' ?></span><?php endif; ?>
        </div>
        <h1 style="margin:0 0 6px;font-size:22px;line-height:1.25"><?= e($it['title']) ?></h1>
        <?php if ($m = $meta($it)): ?><p class="board-meta"><?= $m ?></p><?php endif; ?>
        <?php if ($it['stored_name']): ?>
            <a href="<?= e($board_img($it, false)) ?>" data-lightbox="board-<?= (int) $it['id'] ?>" class="board-photo"><img src="<?= e($board_img($it, true)) ?>" alt="" width="<?= (int) $it['width'] ?>" height="<?= (int) $it['height'] ?>"></a>
        <?php endif; ?>
        <?php if (!empty($it['body'])): ?><div class="post-body"><?= rich_text($it['body']) ?></div><?php endif; ?>
        <a href="<?= e(profile_url($it)) ?>" style="display:flex;gap:10px;align-items:center;margin-top:14px"><?= avatar($it, 'sm') ?><span><strong><?= e($it['display_name']) ?></strong> <?= role_badge($it) ?><br><span class="muted small"><?= $it['class_name'] !== '' ? 'Klasse ' . e($it['class_name']) . ' · ' : '' ?><?= e(time_ago((int) $it['created_at'])) ?></span></span></a>
        <?php if ((int) $it['user_id'] !== $meId): ?><p class="small" style="margin-top:10px"><?= report_link_html('board', (int) $it['id'], url('/home/app/brett/', ['id' => $it['id']])) ?> <?= course_badge((int) $it['course_id']) ?></p><?php endif; ?>
        <?php if ($own): ?>
            <div style="display:flex;gap:8px;margin-top:14px">
                <form method="post" action="<?= e(url('/home/app/brett/', ['id' => $it['id']])) ?>" style="flex:1"><?= csrf_field() ?><input type="hidden" name="do" value="done"><button class="btn btn-secondary btn-block"><?= icon('check') ?> <?= (int) $it['done'] ? 'Wieder aktiv' : 'Als erledigt markieren' ?></button></form>
                <form method="post" action="<?= e(url('/home/app/brett/', ['id' => $it['id']])) ?>" data-confirm="Eintrag löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><button class="btn btn-danger" aria-label="Löschen"><?= icon('trash') ?></button></form>
            </div>
        <?php endif; ?>
    </article>

    <h2 class="section-title" id="replies">Antworten <span class="muted small"><?= count($replies) ?></span></h2>
    <div class="panel">
        <?php if (!$replies): ?><p class="muted small" style="margin:0 0 10px">Noch keine Antworten – frag nach oder melde Interesse.</p><?php endif; ?>
        <div class="comments" style="margin:0 0 12px">
            <?php foreach ($replies as $r): ?>
                <div class="comment">
                    <a href="<?= e(profile_url($r)) ?>"><?= avatar($r, 'sm') ?></a>
                    <div class="comment-bubble"><a href="<?= e(profile_url($r)) ?>"><strong><?= e($r['display_name']) ?></strong></a><?= rich_text($r['body']) ?>
                        <span class="when"><?= e(time_ago((int) $r['created_at'])) ?>
                            <?php if ((int) $r['user_id'] === $meId || is_admin($me)): ?>
                                · <form method="post" action="<?= e(url('/home/app/brett/', ['id' => $it['id']])) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="do" value="delete_reply"><input type="hidden" name="reply" value="<?= (int) $r['id'] ?>"><button style="background:none;border:0;color:inherit;cursor:pointer;font-size:inherit;padding:0">löschen</button></form>
                            <?php endif; ?>
                        </span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <form method="post" action="<?= e(url('/home/app/brett/', ['id' => $it['id']])) ?>" class="comment-form">
            <?= csrf_field() ?><input type="hidden" name="do" value="reply">
            <input type="text" name="body" maxlength="500" placeholder="<?= $it['kind'] === 'ride' ? 'z. B. Ich fahre mit – hab noch Platz für …' : 'z. B. Ist das noch da?' ?>" autocomplete="off" required>
            <button class="icon-btn" aria-label="Antworten" style="color:var(--brand)"><?= icon('send') ?></button>
        </form>
    </div>
    <?php
    layout_end();
    exit;
}

/* ---------- list ---------- */
$filter = input('k');
$params = [];
$where = 'b.done = 0';
if (isset(BOARD_KINDS[$filter])) {
    $where .= ' AND b.kind = ?';
    $params[] = $filter;
} elseif ($filter === 'mine') {
    $where = 'b.user_id = ?';
    $params[] = $meId;
}
// Car pools that already left are gone from the list.
$where .= ' AND (b.ride_at IS NULL OR b.ride_at > ?)';
$params[] = time() - 3600;
[$cw, $cp] = course_filter('b.course_id');   // Lehrgänge
$items = q_all(
    "SELECT b.*, u.username, u.display_name, (SELECT COUNT(*) FROM board_replies r WHERE r.item_id = b.id) AS replies
     FROM board_items b JOIN users u ON u.id = b.user_id WHERE u.banned = 0 AND $where AND $cw ORDER BY b.id DESC LIMIT 80",
    array_merge($params, $cp)
);

layout_start('Schwarzes Brett', [
    'topics' => ['board'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'action' => '<a class="appbar-btn" href="#new" data-focus="#b-title" aria-label="Neuer Eintrag">' . icon('plus') . '</a>',
]);
?>
<div class="page-head"><div><h1>Schwarzes Brett</h1><p>Bücher und Werkzeug verkaufen, Fundsachen, Fahrgemeinschaften zum Lehrgang</p></div></div>

<div class="chips">
    <a class="chip <?= $filter === '' ? 'active' : '' ?>" href="<?= e($base) ?>">Alle</a>
    <?php foreach (BOARD_KINDS as $k => [$label, $emoji]): ?>
        <a class="chip <?= $filter === $k ? 'active' : '' ?>" href="<?= e(url('/home/app/brett/', ['k' => $k])) ?>"><?= $emoji ?> <?= e($label) ?></a>
    <?php endforeach; ?>
    <a class="chip <?= $filter === 'mine' ? 'active' : '' ?>" href="<?= e(url('/home/app/brett/', ['k' => 'mine'])) ?>">Meine</a>
</div>

<?php if (!$items): ?>
    <?= empty_state('file', 'Noch nichts am Brett', 'Verkauf dein altes Fachbuch, frag nach einer Mitfahrgelegenheit oder melde eine Fundsache.') ?>
<?php else: ?>
    <div class="grid grid-3 grid-1-xs board-grid">
        <?php foreach ($items as $it): [$label, $emoji] = BOARD_KINDS[$it['kind']] ?? ['Eintrag', '📌']; ?>
            <a class="card board-card<?= (int) $it['done'] ? ' done' : '' ?>" href="<?= e(url('/home/app/brett/', ['id' => $it['id']])) ?>">
                <?php if ($it['stored_name']): ?>
                    <img class="board-thumb" src="<?= e($board_img($it, true)) ?>" alt="" loading="lazy" width="<?= (int) $it['width'] ?>" height="<?= (int) $it['height'] ?>">
                <?php else: ?>
                    <span class="board-thumb board-emoji" aria-hidden="true"><?= $emoji ?></span>
                <?php endif; ?>
                <span class="badge"><?= $emoji ?> <?= e($label) ?></span>
                <h3><?= e($it['title']) ?></h3>
                <?php if ($m = $meta($it)): ?><p class="board-meta"><?= $m ?></p><?php endif; ?>
                <p class="muted small" style="margin-top:auto"><?= e($it['display_name']) ?> · <?= e(time_ago((int) $it['created_at'])) ?><?= (int) $it['replies'] ? ' · 💬 ' . (int) $it['replies'] : '' ?></p>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="panel" id="new" style="margin-top:20px">
    <h2>Neuer Eintrag</h2>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <form method="post" class="form" enctype="multipart/form-data" data-board-form>
        <?= csrf_field() ?>
        <input type="hidden" name="do" value="add">
        <?= course_select_field($me) ?>
        <div class="field">
            <span class="label">Worum geht's?</span>
            <div class="chips wrap" role="radiogroup">
                <?php foreach (BOARD_KINDS as $k => [$label, $emoji]): ?>
                    <label class="segmented" style="padding:0;background:none;position:relative"><input type="radio" name="kind" value="<?= e($k) ?>" <?= $k === (input('kind') ?: 'sell') ? 'checked' : '' ?>><span class="chip"><?= $emoji ?> <?= e($label) ?></span></label>
                <?php endforeach; ?>
            </div>
        </div>
        <div class="field"><label for="b-title">Titel</label><input type="text" id="b-title" name="title" maxlength="120" required placeholder="z. B. Fachkunde Elektrotechnik, 2. Auflage" value="<?= e($error ? input('title') : '') ?>"></div>
        <div class="form-row">
            <div class="field" data-not-ride><label for="b-price">Preis <span class="muted">(optional)</span></label><input type="text" id="b-price" name="price" maxlength="30" placeholder="z. B. 15 € VB" value="<?= e($error ? input('price') : '') ?>"></div>
            <div class="field" data-ride hidden><label for="b-when">Wann?</label><input type="datetime-local" id="b-when" name="ride_at" value="<?= e($error ? input('ride_at') : '') ?>"></div>
            <div class="field"><label for="b-place"><span data-not-ride>Ort</span><span data-ride hidden>Strecke</span> <span class="muted">(optional)</span></label><input type="text" id="b-place" name="place" maxlength="120" placeholder="z. B. Werkstatt 2 / Bischofshofen → Salzburg" value="<?= e($error ? input('place') : '') ?>"></div>
        </div>
        <div class="field"><label for="b-body">Beschreibung <span class="muted">(optional)</span></label><textarea id="b-body" name="body" rows="3" maxlength="1500" placeholder="Zustand, Abholung, freie Plätze …"><?= e($error ? input('body') : '') ?></textarea></div>
        <div class="field"><label for="b-photo">Foto <span class="muted">(optional)</span></label><input type="file" id="b-photo" name="photo" accept="image/*" data-resize="1600"></div>
        <p class="muted small">Bitte nur Sachen rund um Schule und Lehre. Verbotenes oder Beleidigendes wird gelöscht.</p>
        <button class="btn"><?= icon('plus') ?> Veröffentlichen</button>
    </form>
</div>
<?php layout_end();
