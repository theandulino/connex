<?php
/** Feed — the app's start screen. */
require dirname(__DIR__) . '/includes/bootstrap.php';

$me = require_login();
$meId = (int) $me['id'];

/* ---------- Actions ---------- */
if (is_post()) {
    live_topic('feed');   // posts, comments: only pages showing the feed reload
    $do = input('do');
    $back = input('back', '/home/');

    if ($do === 'post') {
        $body = input('body');
        $photos = uploaded_files('images');
        $pollOptions = array_slice(array_values(array_filter(array_map(
            fn($o) => is_string($o) ? str_cut(trim($o), 99) : '',
            (array) ($_POST['poll'] ?? [])
        ), fn($o) => $o !== '')), 0, POLL_MAX_OPTIONS);
        if ($pollOptions && count($pollOptions) < 2) {
            flash('error', 'Eine Umfrage braucht mindestens 2 Antworten.');
        } elseif ($pollOptions && $body === '') {
            flash('error', 'Schreib die Frage der Umfrage in den Beitrag.');
        } elseif (($body === '' && !$photos) || str_len($body) > POST_MAX) {
            flash('error', 'Schreib etwas oder wähle ein Foto (max. ' . POST_MAX . ' Zeichen).');
        } elseif (count($photos) > POST_MAX_IMAGES) {
            flash('error', 'Höchstens ' . POST_MAX_IMAGES . ' Fotos pro Beitrag.');
        } elseif (($_SESSION['last_post'] ?? 0) > time() - 10) {
            flash('error', 'Nicht so schnell – warte ein paar Sekunden.');
        } else {
            $saved = [];
            $error = null;
            foreach ($photos as $i => $photo) {
                $img = store_image($photo, IMAGE_DIR, 1600, false, 640);
                if (is_string($img)) {
                    $error = 'Foto ' . ($i + 1) . ': ' . $img;
                    break;
                }
                $saved[] = $img;
            }
            if ($error !== null) {
                foreach ($saved as $img) {
                    delete_image_file(IMAGE_DIR, $img['stored']);
                }
                flash('error', $error);
            } else {
                $course = course_for_new($me);
                db_tx(function () use ($meId, $body, $saved, $pollOptions, $course) {
                    q_exec('INSERT INTO posts (user_id, body, created_at, course_id) VALUES (?, ?, ?, ?)', [$meId, $body, time(), $course]);
                    $postId = db_last_id();
                    wordfilter_check('post', $postId, $body . ' ' . implode(' ', $pollOptions));
                    if ($pollOptions) {
                        q_exec('INSERT INTO polls (post_id, multi) VALUES (?, ?)', [$postId, input('poll_multi') === '1' ? 1 : 0]);
                        foreach ($pollOptions as $sort => $label) {
                            q_exec('INSERT INTO poll_options (post_id, label, sort) VALUES (?, ?, ?)', [$postId, $label, $sort]);
                        }
                    }
                    foreach ($saved as $sort => $img) {
                        q_exec(
                            'INSERT INTO post_images (post_id, stored_name, width, height, sort) VALUES (?, ?, ?, ?, ?)',
                            [$postId, $img['stored'], $img['width'], $img['height'], $sort]
                        );
                    }
                });
                $_SESSION['last_post'] = time();
                flash('success', 'Beitrag veröffentlicht.');
            }
        }
        redirect(url('/home/'));
    }

    if ($do === 'delete_post') {
        $post = q_one('SELECT * FROM posts WHERE id = ?', [input_int('id')]);
        if ($post && ((int) $post['user_id'] === $meId || is_admin($me))) {
            delete_post_files((int) $post['id']);
            q_exec('DELETE FROM posts WHERE id = ?', [$post['id']]);
            flash('success', 'Beitrag gelöscht.');
        }
        redirect(str_contains($back, 'post=') ? url('/home/') : $back);
    }

    if ($do === 'comment') {
        $postId = input_int('post');
        $body = input('body');
        if ($body !== '' && str_len($body) <= COMMENT_MAX && post_visible($postId)) {
            // An answer belongs to the first comment of its thread (answers to answers too).
            $parent = input_int('parent') ? q_one('SELECT id, post_id, parent_id, user_id FROM comments WHERE id = ?', [input_int('parent')]) : null;
            $parent = $parent && (int) $parent['post_id'] === $postId ? $parent : null;
            $parentId = $parent ? (int) ($parent['parent_id'] ?: $parent['id']) : null;
            q_exec('INSERT INTO comments (post_id, user_id, body, parent_id, created_at) VALUES (?, ?, ?, ?, ?)', [$postId, $meId, $body, $parentId, time()]);
            wordfilter_check('comment', db_last_id(), $body);
            $author = (int) q_val('SELECT user_id FROM posts WHERE id = ?', [$postId]);
            $answered = $parent ? (int) $parent['user_id'] : 0;
            if ($answered && $answered !== $meId) {
                push_queue([$answered], 'comments', [
                    'title' => $me['display_name'] . ' hat auf deinen Kommentar geantwortet',
                    'body' => $body,
                    'url' => url('/home/', ['post' => $postId]) . '#post-' . $postId,
                    'tag' => 'comment-' . $postId,
                ]);
            }
            if ($author !== $meId && $author !== $answered) {
                push_queue([$author], 'comments', [
                    'title' => $me['display_name'] . ' hat deinen Beitrag kommentiert',
                    'body' => $body,
                    'url' => url('/home/', ['post' => $postId]) . '#post-' . $postId,
                    'tag' => 'comment-' . $postId,
                ]);
            }
        }
        redirect($back);
    }

    if ($do === 'delete_comment') {
        $c = q_one('SELECT * FROM comments WHERE id = ?', [input_int('id')]);
        if ($c && ((int) $c['user_id'] === $meId || is_admin($me))) {
            q_exec('DELETE FROM comments WHERE id = ?', [$c['id']]);
        }
        redirect($back);
    }
    redirect(url('/home/'));
}

/* ---------- Single post view ---------- */
$single = input_int('post');
if ($single > 0) {
    $posts = fetch_posts('p.id = ?', [$single], 1);
    layout_start('Beitrag', ['active' => 'feed', 'back' => url('/home/'), 'narrow' => true, 'topics' => ['feed']]);
    echo $posts
        ? render_post($posts[0], true, '/home/?post=' . $single)
        : empty_state('info', 'Beitrag nicht gefunden', 'Vielleicht wurde er gelöscht.', '<a class="btn" href="' . e(url('/home/')) . '">Zum Feed</a>');
    layout_end();
    exit;
}

/* ---------- Feed ---------- */
$filter = input('f') === 'friends' ? 'friends' : 'all';
$before = input_int('before');
$limit = 20;

if ($filter === 'friends') {
    $ids = array_merge([$meId], friend_ids($meId));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $posts = fetch_posts("p.user_id IN ($in)", $ids, $limit + 1, $before);
} else {
    $posts = fetch_posts('1=1', [], $limit + 1, $before);
}
$hasMore = count($posts) > $limit;
$posts = array_slice($posts, 0, $limit);

$todayLessons = schedule_today($me);
$nowNext = schedule_now_next($todayLessons);
// The lesson list switches to the next school day at 17:00 (Saturday/Sunday → Monday).
$focusDay = schedule_focus_day();
$focusLabel = schedule_day_label($focusDay);
$dayLessons = $focusLabel === 'Heute' ? $todayLessons : schedule_for_day($me, $focusDay);
$requests = pending_requests_count($meId);

// "Erste Schritte" checklist for new members (hidden once everything is done or dismissed).
$onboarding = [
    ['avatar', !empty($me['avatar']), 'Profilbild hochladen', '/home/app/mylbs/settings/'],
    ['class', $me['class_name'] !== '', 'Deine Klasse eintragen', '/home/app/mylbs/settings/#class_name'],
    ['friend', count(friend_ids($meId)) > 0, 'Erste:n Freund:in finden', '/home/app/mylbs/friends/add/'],
    ['books', count(books_for($me)) > 0, 'Schulbücher hinzufügen', '/home/app/books/'],
    ['lessons', (untis_connected($me) || (int) q_val('SELECT COUNT(*) FROM lessons WHERE user_id = ?', [$meId]) > 0), 'Stundenplan eintragen', '/home/app/mylbs/mylessons/'],
    ['post', (int) q_val('SELECT COUNT(*) FROM posts WHERE user_id = ?', [$meId]) > 0, 'Ersten Beitrag schreiben', '#composer'],
];
$onboardingDone = count(array_filter(array_column($onboarding, 1)));
// Lernhilfe calls running right now (newest first) and the ones starting within 30 minutes.
[$hw, $hp] = course_filter('course_id');   // Lehrgänge
$liveCalls = q_all("SELECT id, title, subject, live_count, live_since FROM help_rooms WHERE live_count > 0 AND $hw ORDER BY live_since DESC, id DESC LIMIT 5", $hp);
$soonCalls = q_all("SELECT id, title, subject, starts_at FROM help_rooms WHERE live_count = 0 AND starts_at BETWEEN ? AND ? AND $hw ORDER BY starts_at LIMIT 3", array_merge([time() - 600, time() + 1800], $hp));
[$uw, $up] = course_people_filter('u');
$newMembers = q_all("SELECT u.username, u.display_name, u.avatar_color, u.avatar, u.class_name, u.last_seen, u.role FROM users u WHERE u.banned = 0 AND u.id != ? AND $uw ORDER BY u.id DESC LIMIT 5", array_merge([$meId], $up));
$hour = (int) date('G');
$greeting = $hour < 11 ? 'Guten Morgen' : ($hour < 18 ? 'Hallo' : 'Guten Abend');

layout_start('Feed', [
    'topics' => ['feed', 'help'],
    'active' => 'feed',
    'action' => '<a class="appbar-btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '" aria-label="Leute finden">' . icon('search') . '</a>',
]);
?>
<div class="layout-2">
    <div>
        <div class="page-head keep">
            <div>
                <h1><?= e($greeting) ?>, <?= e(explode(' ', $me['display_name'])[0]) ?> 👋</h1>
                <p class="hide-mobile">Was gibt's Neues an der LBS1?</p>
            </div>
        </div>

        <?php if ($onboardingDone < count($onboarding)): ?>
            <section class="panel onboarding" data-onboarding>
                <div class="onboarding-head">
                    <div>
                        <h2>Erste Schritte 🚀</h2>
                        <p class="muted small"><?= $onboardingDone ?> von <?= count($onboarding) ?> erledigt – so holst du alles aus CONNEX raus.</p>
                    </div>
                    <button type="button" class="icon-btn" data-dismiss-onboarding aria-label="Ausblenden" title="Ausblenden"><?= icon('x') ?></button>
                </div>
                <div class="progress" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($onboarding) ?>" aria-valuenow="<?= $onboardingDone ?>"><span style="width:<?= round($onboardingDone / count($onboarding) * 100) ?>%"></span></div>
                <ul class="checklist">
                    <?php foreach ($onboarding as [$key, $done, $label, $href]): ?>
                        <li class="<?= $done ? 'done' : '' ?>">
                            <a href="<?= e(str_starts_with($href, '#') ? $href : url($href)) ?>"<?= $href === '#composer' ? ' data-focus="#composer"' : '' ?>>
                                <span class="check-dot"><?= $done ? icon('check') : '' ?></span>
                                <span class="grow"><?= e($label) ?></span>
                                <?= $done ? '' : icon('chevron', 'chev') ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <p class="small"><a class="text-link" href="<?= e(url('/help/')) ?>">Wie geht das? → Hilfe &amp; Anleitungen</a></p>
            </section>
        <?php endif; ?>

        <?php if ($nowNext['now'] || $nowNext['next']):
            $n = $nowNext['now'];
            $x = $nowNext['next'];
            $toMin = fn(string $t) => (int) substr($t, 0, 2) * 60 + (int) substr($t, 3, 2);
            $nowMin = (int) date('G') * 60 + (int) date('i'); ?>
            <a class="panel now-next" href="<?= e(url('/home/app/mylbs/mylessons/')) ?>" aria-label="Stundenplan öffnen">
                <?php if ($n):
                    $len = max(1, $toMin($n['end_time']) - $toMin($n['start_time']));
                    $done = min(100, max(0, round(($nowMin - $toMin($n['start_time'])) / $len * 100))); ?>
                    <div class="nn-now">
                        <span class="nn-label">Jetzt</span>
                        <strong><?= e($n['subject']) ?></strong>
                        <span class="muted small"><?= e(trim(($n['room'] !== '' ? 'Raum ' . $n['room'] . ' · ' : '') . 'bis ' . $n['end_time'])) ?> · noch <?= max(0, $toMin($n['end_time']) - $nowMin) ?> Min.</span>
                        <span class="nn-bar"><span style="width:<?= $done ?>%"></span></span>
                    </div>
                <?php endif; ?>
                <?php if ($x): ?>
                    <div class="nn-next">
                        <span class="nn-label"><?= $n ? 'Als Nächstes' : 'Gleich' ?> · <?= e($x['start_time']) ?></span>
                        <strong><?= e($x['subject']) ?></strong>
                        <?php if ($x['room'] !== ''): ?><span class="muted small">Raum <?= e($x['room']) ?></span><?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="nn-next"><span class="nn-label">Danach</span><span class="muted small">Schluss für heute 🎉</span></div>
                <?php endif; ?>
            </a>
        <?php endif; ?>

        <div class="panel push-cta" data-push-cta data-live-skip hidden>
            <span class="tile-icon" style="margin:0"><?= icon('bell') ?></span>
            <div class="grow"><strong>Nichts mehr verpassen</strong><p class="muted small">Bekomm eine Benachrichtigung bei neuen Nachrichten und Anfragen – auch wenn CONNEX geschlossen ist.</p></div>
            <div class="push-cta-actions">
                <button type="button" class="btn btn-sm" data-push-on data-key="<?= e(push_public_key()) ?>">Einschalten</button>
                <button type="button" class="btn btn-sm btn-ghost" data-push-dismiss>Später</button>
            </div>
        </div>
        <div class="panel composer">
            <?= avatar($me) ?>
            <form method="post" enctype="multipart/form-data">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="post">
                <textarea name="body" id="composer" maxlength="<?= POST_MAX ?>" placeholder="Teile etwas mit deiner Schule…" data-autogrow data-counter="#composer-count"<?= input('compose') === '1' ? ' autofocus data-compose' : '' ?>><?= e(str_cut(input('draft'), POST_MAX - 1)) ?></textarea>
                <div class="photo-preview" id="post-photos"></div>
                <?= course_select_field($me) ?>
                <details class="poll-editor" id="poll-editor">
                    <summary class="visually-hidden">Umfrage</summary>
                    <div class="poll-fields">
                        <?php for ($i = 1; $i <= POLL_MAX_OPTIONS; $i++): ?>
                            <input type="text" name="poll[]" maxlength="99" placeholder="Antwort <?= $i ?><?= $i > 2 ? ' (optional)' : '' ?>" autocomplete="off"<?= $i > 3 ? ' data-more' : '' ?>>
                        <?php endfor; ?>
                        <label class="poll-multi"><input type="checkbox" name="poll_multi" value="1"> Mehrere Antworten erlauben</label>
                    </div>
                </details>
                <div class="composer-foot">
                    <label class="icon-btn" for="post-images" title="Fotos hinzufügen" style="color:var(--brand)"><?= icon('image') ?></label>
                    <button type="button" class="icon-btn" data-poll-toggle title="Umfrage hinzufügen" aria-controls="poll-editor" style="color:var(--brand)"><?= icon('chart') ?></button>
                    <input type="file" id="post-images" name="images[]" accept="image/*" multiple data-resize="1600" data-preview="#post-photos" data-max="<?= POST_MAX_IMAGES ?>" class="visually-hidden" aria-label="Fotos hinzufügen">
                    <span id="composer-count" style="flex:1"></span>
                    <button class="btn btn-sm"><?= icon('send') ?> Posten</button>
                </div>
            </form>
        </div>

        <div class="chips">
            <a class="chip <?= $filter === 'all' ? 'active' : '' ?>" href="<?= e(url('/home/')) ?>">Alle</a>
            <a class="chip <?= $filter === 'friends' ? 'active' : '' ?>" href="<?= e(url('/home/', ['f' => 'friends'])) ?>">Freunde</a>
            <?php if ($dayLessons): ?>
                <a class="chip show-mobile" href="<?= e(url('/home/app/mylbs/mylessons/')) ?>"><?= icon('calendar') ?> <?= e($focusLabel) ?> <?= count($dayLessons) ?> Stunden</a>
            <?php endif; ?>
            <?php if ($requests): ?>
                <a class="chip show-mobile" href="<?= e(url('/home/app/mylbs/friends/')) ?>"><?= icon('user-plus') ?> <?= $requests ?> Anfrage<?= $requests > 1 ? 'n' : '' ?></a>
            <?php endif; ?>
        </div>

        <?php if (!$posts): ?>
            <?= $filter === 'friends'
                ? empty_state('users', 'Noch nichts von deinen Freunden', 'Füge Mitschüler:innen hinzu, um ihre Beiträge hier zu sehen.', '<a class="btn" href="' . e(url('/home/app/mylbs/friends/add/')) . '">Leute finden</a>')
                : empty_state('comment', 'Noch keine Beiträge', 'Sei die erste Person, die etwas postet!') ?>
        <?php endif; ?>

        <?php foreach ($posts as $p) {
            echo render_post($p, false, '/home/' . ($filter === 'friends' ? '?f=friends' : ''));
        } ?>

        <?php if ($hasMore): ?>
            <a class="btn btn-secondary btn-block" href="<?= e(url('/home/', array_filter(['f' => $filter === 'friends' ? 'friends' : null, 'before' => end($posts)['id']]))) ?>">Ältere Beiträge laden</a>
        <?php endif; ?>
    </div>

    <aside class="sidebar-sticky">
        <?php if ($liveCalls || $soonCalls): ?>
            <div class="panel live-calls" id="live-calls">
                <h2 class="section-title">Live-Calls <a href="<?= e(url('/home/app/lernhilfe/')) ?>">Lernhilfe</a></h2>
                <?php foreach ($liveCalls as $c): ?>
                    <a class="live-call" id="call-<?= (int) $c['id'] ?>" href="<?= e(url('/home/app/lernhilfe/call/', ['id' => $c['id']])) ?>">
                        <span class="live-dot" aria-hidden="true"></span>
                        <span class="grow"><strong class="small"><?= e($c['title']) ?></strong><span class="muted small"><?= e($c['subject']) ?> · <?= (int) $c['live_count'] ?> im Call · seit <?= e(date('H:i', (int) $c['live_since'])) ?></span></span>
                        <span class="btn btn-sm">Dazu</span>
                    </a>
                <?php endforeach; ?>
                <?php foreach ($soonCalls as $c): ?>
                    <a class="live-call" id="call-<?= (int) $c['id'] ?>" href="<?= e(url('/home/app/lernhilfe/call/', ['id' => $c['id']])) ?>">
                        <span class="live-dot soon" aria-hidden="true"></span>
                        <span class="grow"><strong class="small"><?= e($c['title']) ?></strong><span class="muted small"><?= e($c['subject']) ?> · gleich, <?= e(date('H:i', (int) $c['starts_at'])) ?> Uhr</span></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="panel">
            <h2 class="section-title"><?= e($focusLabel) ?> <a href="<?= e(url('/home/app/mylbs/mylessons/')) ?>">Stundenplan</a></h2>
            <?php if ($dayLessons): foreach ($dayLessons as $l): ?>
                <div class="lesson<?= !empty($l['cancelled']) ? ' cancelled' : '' ?>"><span class="time"><?= e($l['start_time']) ?>–<?= e($l['end_time']) ?></span><strong><?= e($l['subject']) ?></strong><span class="where"><?= e(trim($l['room'] . ' ' . $l['teacher'])) ?></span></div>
            <?php endforeach; else: ?>
                <p class="muted small"><?= e($focusLabel) ?> keine Stunden eingetragen.</p>
            <?php endif; ?>
        </div>
        <?php if ($requests): ?>
            <a class="panel card" href="<?= e(url('/home/app/mylbs/friends/')) ?>" style="display:flex;gap:12px;align-items:center">
                <span class="tile-icon" style="margin:0"><?= icon('user-plus') ?></span>
                <span><strong><?= $requests ?> Freundschaftsanfrage<?= $requests > 1 ? 'n' : '' ?></strong><br><span class="muted small">Jetzt ansehen</span></span>
            </a>
        <?php endif; ?>
        <div class="panel">
            <h2 class="section-title">Neu bei CONNEX</h2>
            <?php foreach ($newMembers as $u): ?>
                <a href="<?= e(profile_url($u)) ?>" style="display:flex;gap:10px;align-items:center;padding:6px 0">
                    <?= avatar($u, 'sm') ?><span><strong class="small"><?= e($u['display_name']) ?></strong><br><span class="muted small">@<?= e($u['username']) ?></span></span>
                </a>
            <?php endforeach; ?>
            <?php if (!$newMembers): ?><p class="muted small">Lade deine Klasse ein!</p><?php endif; ?>
        </div>
    </aside>
</div>

<button class="fab" data-focus="#composer" aria-label="Neuer Beitrag"><?= icon('plus') ?></button>
<?php layout_end();
