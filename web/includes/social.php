<?php
/** Feed / post helpers shared by the feed and profile pages. */
declare(strict_types=1);

const POST_MAX = 2000;
const COMMENT_MAX = 500;
const POST_MAX_IMAGES = 4;

function render_post_images(int $postId): string
{
    $images = q_all('SELECT id, width, height FROM post_images WHERE post_id = ? ORDER BY sort, id', [$postId]);
    if (!$images) {
        return '';
    }
    $n = count($images);
    $html = '<div class="post-photos n' . min($n, 4) . '">';
    foreach ($images as $i => $img) {
        $html .= '<a href="' . e(post_image_url((int) $img['id'])) . '" data-lightbox="post-' . $postId . '" aria-label="Foto ' . ($i + 1) . ' öffnen">'
            . '<img src="' . e(post_image_url((int) $img['id'], $n > 1)) . '" alt="" loading="lazy" decoding="async" width="' . (int) $img['width'] . '" height="' . (int) $img['height'] . '"></a>';
    }
    return $html . '</div>';
}

const POLL_MAX_OPTIONS = 6;

/** Poll of a post (or null): ['multi' => bool, 'options' => [[id, label, votes, mine]], 'total' => voters, 'voted' => bool] */
function fetch_poll(int $postId, int $meId): ?array
{
    $poll = q_one('SELECT * FROM polls WHERE post_id = ?', [$postId]);
    if (!$poll) {
        return null;
    }
    $options = q_all(
        'SELECT o.id, o.label, (SELECT COUNT(*) FROM poll_votes v WHERE v.option_id = o.id) AS votes,
                (SELECT 1 FROM poll_votes v WHERE v.option_id = o.id AND v.user_id = ?) AS mine
         FROM poll_options o WHERE o.post_id = ? ORDER BY o.sort, o.id',
        [$meId, $postId]
    );
    $total = (int) q_val('SELECT COUNT(DISTINCT user_id) FROM poll_votes WHERE post_id = ?', [$postId]);
    return ['multi' => (bool) $poll['multi'], 'options' => $options, 'total' => $total, 'voted' => (bool) array_filter(array_column($options, 'mine'))];
}

/** Counts for live updates: [option id => votes] + voters */
function poll_counts(int $postId): array
{
    $counts = [];
    foreach (q_all('SELECT o.id, (SELECT COUNT(*) FROM poll_votes v WHERE v.option_id = o.id) AS n FROM poll_options o WHERE o.post_id = ?', [$postId]) as $r) {
        $counts[(int) $r['id']] = (int) $r['n'];
    }
    return ['counts' => $counts, 'total' => (int) q_val('SELECT COUNT(DISTINCT user_id) FROM poll_votes WHERE post_id = ?', [$postId])];
}

function render_poll(int $postId, array $poll, string $back): string
{
    $max = max(1, ...array_map(fn($o) => (int) $o['votes'], $poll['options']));
    $sum = max(1, array_sum(array_map(fn($o) => (int) $o['votes'], $poll['options'])));
    $h = '<form class="poll' . ($poll['voted'] ? ' voted' : '') . '" method="post" action="' . e(url('/api/', ['action' => 'vote'])) . '" data-poll="' . $postId . '">'
        . csrf_field() . '<input type="hidden" name="post" value="' . $postId . '"><input type="hidden" name="back" value="' . e($back) . '#post-' . $postId . '">';
    foreach ($poll['options'] as $o) {
        $pct = (int) round((int) $o['votes'] / $sum * 100);
        $h .= '<button class="poll-opt' . ($o['mine'] ? ' mine' : '') . ((int) $o['votes'] === $max && (int) $o['votes'] > 0 ? ' lead' : '') . '" name="option" value="' . (int) $o['id'] . '" data-opt="' . (int) $o['id'] . '" style="--p:' . $pct . '%">'
            . '<span class="poll-check">' . icon('check') . '</span><span class="poll-label">' . e($o['label']) . '</span><span class="poll-pct">' . $pct . ' %</span></button>';
    }
    $h .= '<div class="poll-meta"><span class="poll-total">' . $poll['total'] . ' ' . ($poll['total'] === 1 ? 'Stimme' : 'Stimmen') . '</span>'
        . ($poll['multi'] ? ' · mehrere Antworten möglich' : '') . '<span class="poll-hint"> · tippe auf eine Antwort, um das Ergebnis zu sehen</span></div>';
    return $h . '</form>';
}

/** Does the post exist and may the signed-in person see it (Lehrgang)? */
function post_visible(int $postId): bool
{
    $c = q_val('SELECT course_id FROM posts WHERE id = ?', [$postId]);
    return $c !== null && course_visible((int) $c);
}

function fetch_posts(string $where = '1=1', array $params = [], int $limit = 20, int $beforeId = 0): array
{
    $me = user_id();
    if ($beforeId > 0) {
        $where .= ' AND p.id < ?';
        $params[] = $beforeId;
    }
    [$cw, $cp] = course_filter('p.course_id');   // Lehrgänge: only the own one (and posts for everybody)
    [$pw, $pp] = course_people_filter('cu');     // … and under posts for everybody only comments of the own Lehrgang
    $where .= " AND $cw";
    $params = array_merge($params, $cp);
    $sql = "SELECT p.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, u.class_name, u.last_seen,
                (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS like_count,
                (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id AND l.user_id = ?) AS liked,
                (SELECT COUNT(*) FROM comments c JOIN users cu ON cu.id = c.user_id WHERE c.post_id = p.id AND $pw) AS comment_count
            FROM posts p JOIN users u ON u.id = p.user_id
            WHERE u.banned = 0 AND $where
            ORDER BY p.id DESC LIMIT $limit";
    return q_all($sql, array_merge([$me], $pp, $params));
}

function fetch_comments(int $postId, int $limit = 0): array
{
    [$pw, $pp] = course_people_filter('u');   // Lehrgänge: comments of people one may see
    $sql = "SELECT c.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, pu.display_name AS parent_name
            FROM comments c JOIN users u ON u.id = c.user_id
            LEFT JOIN comments pc ON pc.id = c.parent_id LEFT JOIN users pu ON pu.id = pc.user_id
            WHERE c.post_id = ? AND u.banned = 0 AND $pw ORDER BY c.id DESC" . ($limit > 0 ? " LIMIT $limit" : '');
    return array_reverse(q_all($sql, array_merge([$postId], $pp)));
}

/** One comment with its "antworten" link. $label: show whom it answers (in the short list under a post). */
function render_comment(array $c, ?array $me, int $postId, string $back, bool $label): string
{
    $replyUrl = url('/home/', ['post' => $postId, 'reply' => (int) $c['id']]) . '#comment-' . $postId;
    $h = '<div class="comment" data-key="c' . (int) $c['id'] . '" id="c' . (int) $c['id'] . '">'
        . '<a href="' . e(profile_url($c)) . '">' . avatar($c, 'sm') . '</a><div class="comment-bubble">'
        . '<a href="' . e(profile_url($c)) . '"><strong>' . e($c['display_name']) . '</strong></a>'
        . ($label && !empty($c['parent_id']) && !empty($c['parent_name']) ? ' <span class="reply-to">↩ ' . e($c['parent_name']) . '</span>' : '')
        . rich_text($c['body'])
        . '<span class="when">' . e(time_ago((int) $c['created_at']));
    if ($me) {
        $h .= ' · <a class="comment-reply-link" href="' . e($replyUrl) . '" data-reply="' . (int) ($c['parent_id'] ?: $c['id']) . '"'
            . ' data-name="' . e($c['display_name']) . '" data-user="' . e($c['username']) . '" data-nested="' . (!empty($c['parent_id']) ? '1' : '0') . '">antworten</a>';
    }
    if ($me && (int) $c['user_id'] !== (int) $me['id']) {
        $h .= ' · ' . report_link_html('comment', (int) $c['id'], $back);
    }
    if ($me && ((int) $c['user_id'] === (int) $me['id'] || is_admin($me))) {
        $h .= ' · <form method="post" action="' . e(url('/home/')) . '" class="inline-form" data-confirm="Kommentar löschen?">' . csrf_field()
            . '<input type="hidden" name="do" value="delete_comment"><input type="hidden" name="id" value="' . (int) $c['id'] . '"><input type="hidden" name="back" value="' . e($back) . '">'
            . '<button style="background:none;border:0;color:inherit;cursor:pointer;font-size:inherit;padding:0">löschen</button></form>';
    }
    return $h . '</span></div></div>';
}

function render_post(array $p, bool $allComments = false, string $back = '/home/'): string
{
    $me = current_user();
    $canDelete = $me && ((int) $p['user_id'] === (int) $me['id'] || is_admin($me));
    $comments = fetch_comments((int) $p['id'], $allComments ? 0 : 2);
    $postUrl = url('/home/', ['post' => $p['id']]);

    ob_start();
    ?>
    <article class="post" id="post-<?= (int) $p['id'] ?>">
        <div class="post-head">
            <a href="<?= e(profile_url($p)) ?>"><?= avatar($p) ?></a>
            <div class="who">
                <a class="name" href="<?= e(profile_url($p)) ?>"><?= e($p['display_name']) ?> <?= role_badge($p) ?></a>
                <a class="when" href="<?= e($postUrl) ?>">@<?= e($p['username']) ?><?= $p['class_name'] !== '' ? ' · ' . e($p['class_name']) : '' ?> · <?= e(time_ago((int) $p['created_at'])) ?></a> <?= course_badge((int) ($p['course_id'] ?? 0)) ?>
            </div>
            <?php if ($canDelete): ?>
                <form method="post" action="<?= e(url('/home/')) ?>" data-confirm="Beitrag wirklich löschen?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="do" value="delete_post">
                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                    <input type="hidden" name="back" value="<?= e($back) ?>">
                    <button class="icon-btn" aria-label="Beitrag löschen" title="Löschen"><?= icon('trash') ?></button>
                </form>
            <?php endif; ?>
        </div>
        <?php if ($p['body'] !== ''): ?><div class="post-body"><?= rich_text($p['body']) ?></div><?php endif; ?>
        <?= render_post_images((int) $p['id']) ?>
        <?php if ($poll = fetch_poll((int) $p['id'], (int) ($me['id'] ?? 0))): ?><?= render_poll((int) $p['id'], $poll, $back) ?><?php endif; ?>
        <div class="post-actions">
            <?php if ($me && (int) $p['user_id'] !== (int) $me['id']): ?><span class="post-report"><?= report_link_html('post', (int) $p['id'], $back . '#post-' . (int) $p['id']) ?></span><?php endif; ?>
            <form method="post" action="<?= e(url('/api/', ['action' => 'like'])) ?>" class="like-form">
                <?= csrf_field() ?>
                <input type="hidden" name="post" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>#post-<?= (int) $p['id'] ?>">
                <button class="post-action<?= (int) $p['liked'] ? ' liked' : '' ?>" aria-pressed="<?= (int) $p['liked'] ? 'true' : 'false' ?>" aria-label="Gefällt mir">
                    <?= icon('heart') ?><span class="like-count"><?= (int) $p['like_count'] ?></span>
                </button>
            </form>
            <a class="post-action" href="<?= e($postUrl) ?>#comment-<?= (int) $p['id'] ?>"><?= icon('comment') ?><span><?= (int) $p['comment_count'] ?></span></a>
        </div>
        <?php if ($comments || $allComments): ?>
            <div class="comments">
                <?php if (!$allComments && (int) $p['comment_count'] > count($comments)): ?>
                    <a class="small text-link" href="<?= e($postUrl) ?>">Alle <?= (int) $p['comment_count'] ?> Kommentare ansehen</a>
                <?php endif; ?>
                <?php if (!$allComments):
                    // short list under a post: the newest comments, answers marked with whom they answer
                    foreach ($comments as $c) {
                        echo render_comment($c, $me, (int) $p['id'], $back, true);
                    }
                else:
                    // whole post: answers below the comment they belong to
                    $ids = array_map('intval', array_column($comments, 'id'));
                    $answers = [];
                    foreach ($comments as $c) {
                        if (!empty($c['parent_id']) && in_array((int) $c['parent_id'], $ids, true)) {
                            $answers[(int) $c['parent_id']][] = $c;
                        }
                    }
                    foreach ($comments as $c) {
                        if (!empty($c['parent_id']) && in_array((int) $c['parent_id'], $ids, true)) {
                            continue;
                        }
                        echo render_comment($c, $me, (int) $p['id'], $back, false);
                        if (!empty($answers[(int) $c['id']])) {
                            echo '<div class="comment-replies">';
                            foreach ($answers[(int) $c['id']] as $a) {
                                echo render_comment($a, $me, (int) $p['id'], $back, false);
                            }
                            echo '</div>';
                        }
                    }
                endif; ?>
            </div>
        <?php endif; ?>
        <?php if ($me): ?>
            <form method="post" action="<?= e(url('/home/')) ?>" class="comment-form">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="comment">
                <input type="hidden" name="post" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>#post-<?= (int) $p['id'] ?>">
                <?php
                // "antworten" without JavaScript: ?post=…&reply=… opens the post with the answer prepared
                $replyTo = $allComments ? input_int('reply') : 0;
                $replyRow = null;
                foreach ($replyTo ? $comments : [] as $c) {
                    if ((int) $c['id'] === $replyTo) {
                        $replyRow = $c;
                    }
                }
                ?>
                <input type="hidden" name="parent" value="<?= $replyRow ? (int) ($replyRow['parent_id'] ?: $replyRow['id']) : '' ?>">
                <?php if ($replyRow): ?><span class="replying">↩ <?= e($replyRow['display_name']) ?></span><?php endif; ?>
                <input type="text" name="body" id="comment-<?= (int) $p['id'] ?>" maxlength="<?= COMMENT_MAX ?>" placeholder="<?= $replyRow ? 'Antworten…' : 'Kommentieren…' ?>" autocomplete="off" required<?= $replyRow ? ' autofocus' : '' ?>>
                <button class="icon-btn" aria-label="Kommentar senden" style="color:var(--brand)"><?= icon('send') ?></button>
            </form>
        <?php endif; ?>
    </article>
    <?php
    return (string) ob_get_clean();
}
