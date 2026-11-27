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

function fetch_posts(string $where = '1=1', array $params = [], int $limit = 20, int $beforeId = 0): array
{
    $me = user_id();
    if ($beforeId > 0) {
        $where .= ' AND p.id < ?';
        $params[] = $beforeId;
    }
    $sql = "SELECT p.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role, u.class_name, u.last_seen,
                (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id) AS like_count,
                (SELECT COUNT(*) FROM post_likes l WHERE l.post_id = p.id AND l.user_id = ?) AS liked,
                (SELECT COUNT(*) FROM comments c WHERE c.post_id = p.id) AS comment_count
            FROM posts p JOIN users u ON u.id = p.user_id
            WHERE u.banned = 0 AND $where
            ORDER BY p.id DESC LIMIT $limit";
    return q_all($sql, array_merge([$me], $params));
}

function fetch_comments(int $postId, int $limit = 0): array
{
    $sql = 'SELECT c.*, u.username, u.display_name, u.avatar_color, u.avatar, u.role
            FROM comments c JOIN users u ON u.id = c.user_id
            WHERE c.post_id = ? AND u.banned = 0 ORDER BY c.id DESC' . ($limit > 0 ? " LIMIT $limit" : '');
    return array_reverse(q_all($sql, [$postId]));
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
                <a class="when" href="<?= e($postUrl) ?>">@<?= e($p['username']) ?><?= $p['class_name'] !== '' ? ' · ' . e($p['class_name']) : '' ?> · <?= e(time_ago((int) $p['created_at'])) ?></a>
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
        <div class="post-actions">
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
                <?php foreach ($comments as $c): ?>
                    <div class="comment" data-key="c<?= (int) $c['id'] ?>">
                        <a href="<?= e(profile_url($c)) ?>"><?= avatar($c, 'sm') ?></a>
                        <div class="comment-bubble">
                            <a href="<?= e(profile_url($c)) ?>"><strong><?= e($c['display_name']) ?></strong></a><?= rich_text($c['body']) ?>
                            <span class="when"><?= e(time_ago((int) $c['created_at'])) ?>
                                <?php if ($me && ((int) $c['user_id'] === (int) $me['id'] || is_admin($me))): ?>
                                    · <form method="post" action="<?= e(url('/home/')) ?>" class="inline-form" data-confirm="Kommentar löschen?">
                                        <?= csrf_field() ?><input type="hidden" name="do" value="delete_comment"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
                                        <button style="background:none;border:0;color:inherit;cursor:pointer;font-size:inherit;padding:0">löschen</button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if ($me): ?>
            <form method="post" action="<?= e(url('/home/')) ?>" class="comment-form">
                <?= csrf_field() ?>
                <input type="hidden" name="do" value="comment">
                <input type="hidden" name="post" value="<?= (int) $p['id'] ?>">
                <input type="hidden" name="back" value="<?= e($back) ?>#post-<?= (int) $p['id'] ?>">
                <input type="text" name="body" id="comment-<?= (int) $p['id'] ?>" maxlength="<?= COMMENT_MAX ?>" placeholder="Kommentieren…" autocomplete="off" required>
                <button class="icon-btn" aria-label="Kommentar senden" style="color:var(--brand)"><?= icon('send') ?></button>
            </form>
        <?php endif; ?>
    </article>
    <?php
    return (string) ob_get_clean();
}
