<?php
/**
 * Image uploads (profile pictures, learning material photos).
 * With GD: images are re-encoded — rotated upright, resized and stripped of
 * EXIF/GPS metadata (phone photos often contain the home location!).
 */
declare(strict_types=1);

define('AVATAR_DIR', DATA_DIR . '/avatars');
define('IMAGE_DIR', DATA_DIR . '/images');
const IMAGE_MAX_BYTES = 15 * 1024 * 1024;
const IMAGE_NAME_RE = '/^[a-f0-9]{32}(_t)?\.(webp|jpg|png|gif)$/';

function images_can_process(): bool
{
    return function_exists('imagecreatefromstring') && function_exists('imagejpeg');
}

/**
 * Validates an uploaded image and stores it (and optionally a thumbnail).
 *
 * @param array $file      one entry from $_FILES
 * @param int   $maxSide   longest side of the stored image
 * @param bool  $square    crop to a centered square (profile pictures)
 * @param int   $thumbSide also store "<name>_t.<ext>" with this longest side (0 = none)
 * @return array{stored:string, ext:string, mime:string, width:int, height:int, size:int}|string  error message on failure
 */
function store_image(array $file, string $dir, int $maxSide, bool $square = false, int $thumbSide = 0): array|string
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        return 'Bitte wähle ein Bild aus.';
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return 'Das Bild ist zu groß.';
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'Der Upload ist fehlgeschlagen.';
    }
    if ((int) $file['size'] > IMAGE_MAX_BYTES) {
        return 'Das Bild ist zu groß (max. ' . format_bytes(IMAGE_MAX_BYTES) . ').';
    }
    $info = @getimagesize($file['tmp_name']);
    $types = [IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_WEBP => 'webp'];
    if ($info === false || !isset($types[$info[2]])) {
        return 'Nur JPG, PNG, GIF oder WebP-Bilder sind erlaubt.';
    }
    if ($info[0] * $info[1] > 50_000_000) {
        return 'Das Bild hat zu viele Pixel.';
    }
    if (!is_dir($dir) && !mkdir($dir, 0770, true)) {
        return 'Bild-Ordner fehlt. Bitte Admin kontaktieren.';
    }
    $base = bin2hex(random_bytes(16));

    if (!images_can_process()) {
        // Fallback without GD: keep the original file (metadata stays in it).
        $ext = $types[$info[2]];
        if (!move_uploaded_file($file['tmp_name'], "$dir/$base.$ext")) {
            return 'Das Bild konnte nicht gespeichert werden.';
        }
        if ($thumbSide > 0) {
            copy("$dir/$base.$ext", "$dir/{$base}_t.$ext");
        }
        return ['stored' => "$base.$ext", 'ext' => $ext, 'mime' => $info['mime'], 'width' => $info[0], 'height' => $info[1], 'size' => (int) filesize("$dir/$base.$ext")];
    }

    @ini_set('memory_limit', '384M');
    $src = @imagecreatefromstring((string) file_get_contents($file['tmp_name']));
    if (!$src) {
        return 'Das Bild konnte nicht gelesen werden.';
    }
    $src = image_fix_orientation($src, $file['tmp_name'], $info[2]);

    $w = imagesx($src);
    $h = imagesy($src);
    if ($square) {
        $side = min($w, $h);
        $cropped = imagecrop($src, ['x' => intdiv($w - $side, 2), 'y' => intdiv($h - $side, 2), 'width' => $side, 'height' => $side]);
        if ($cropped) {
            $src = $cropped;
            $w = $h = $side;
        }
    }

    $useWebp = function_exists('imagewebp');
    $ext = $useWebp ? 'webp' : 'jpg';
    $mime = $useWebp ? 'image/webp' : 'image/jpeg';

    $main = image_resize($src, $maxSide);
    image_save($main, "$dir/$base.$ext", $useWebp);
    if ($thumbSide > 0) {
        $thumb = image_resize($src, $thumbSide);
        image_save($thumb, "$dir/{$base}_t.$ext", $useWebp);
    }
    $out = ['stored' => "$base.$ext", 'ext' => $ext, 'mime' => $mime, 'width' => imagesx($main), 'height' => imagesy($main), 'size' => (int) filesize("$dir/$base.$ext")];
    // GD images are freed automatically (imagedestroy() has had no effect since PHP 8).
    return $out;
}

function image_resize(GdImage $src, int $maxSide): GdImage
{
    $w = imagesx($src);
    $h = imagesy($src);
    $scale = min(1, $maxSide / max($w, $h));
    if ($scale >= 1) {
        return $src;
    }
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $dst = imagecreatetruecolor($nw, $nh);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
    return $dst;
}

function image_save(GdImage $img, string $path, bool $webp): void
{
    if ($webp) {
        imagesavealpha($img, true);
        imagewebp($img, $path, 82);
        return;
    }
    // JPEG has no transparency → put it on white.
    $w = imagesx($img);
    $h = imagesy($img);
    $bg = imagecreatetruecolor($w, $h);
    imagefill($bg, 0, 0, imagecolorallocate($bg, 255, 255, 255));
    imagecopy($bg, $img, 0, 0, 0, 0, $w, $h);
    imagejpeg($bg, $path, 84);
}

/** Phone cameras store rotation in EXIF instead of rotating pixels. */
function image_fix_orientation(GdImage $img, string $path, int $type): GdImage
{
    if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
        return $img;
    }
    $exif = @exif_read_data($path);
    $o = (int) ($exif['Orientation'] ?? 1);
    $rotated = match ($o) {
        3, 4 => imagerotate($img, 180, 0),
        5, 6 => imagerotate($img, -90, 0),
        7, 8 => imagerotate($img, 90, 0),
        default => $img,
    };
    if ($rotated && in_array($o, [2, 4, 5, 7], true)) {
        imageflip($rotated, IMG_FLIP_HORIZONTAL);
    }
    return $rotated ?: $img;
}

function delete_image_file(string $dir, ?string $stored): void
{
    if (!$stored || !preg_match(IMAGE_NAME_RE, $stored)) {
        return;
    }
    @unlink("$dir/$stored");
    @unlink($dir . '/' . preg_replace('/\.(\w+)$/', '_t.$1', $stored));
}

function avatar_url(string $stored): string
{
    return url('/api/', ['action' => 'avatar', 'f' => $stored]);
}

function material_image_url(int $id, bool $thumb = false): string
{
    return url('/api/', array_filter(['action' => 'image', 'id' => $id, 't' => $thumb ? 1 : null]));
}

function post_image_url(int $id, bool $thumb = false): string
{
    return url('/api/', array_filter(['action' => 'image', 'kind' => 'post', 'id' => $id, 't' => $thumb ? 1 : null]));
}

function delete_post_files(int $postId): void
{
    foreach (q_all('SELECT stored_name FROM post_images WHERE post_id = ?', [$postId]) as $img) {
        delete_image_file(IMAGE_DIR, $img['stored_name']);
    }
}

/** Remove every file a user uploaded (before deleting the account). */
function delete_user_files(int $userId): void
{
    $user = q_one('SELECT avatar FROM users WHERE id = ?', [$userId]);
    delete_image_file(AVATAR_DIR, $user['avatar'] ?? null);
    foreach (q_all('SELECT id FROM posts WHERE user_id = ?', [$userId]) as $p) {
        delete_post_files((int) $p['id']);
    }
    foreach (q_all('SELECT id, stored_name FROM materials WHERE user_id = ?', [$userId]) as $m) {
        delete_material_files($m);
    }
    // Photos and voice messages in chats (the messages themselves go with the account).
    if (function_exists('chat_delete_file')) {
        foreach (q_all('SELECT file FROM messages WHERE file IS NOT NULL AND (sender_id = ? OR recipient_id = ?)', [$userId, $userId]) as $m) {
            chat_delete_file($m['file']);
        }
        foreach (q_all('SELECT file FROM group_messages WHERE file IS NOT NULL AND sender_id = ?', [$userId]) as $m) {
            chat_delete_file($m['file']);
        }
    }
}

function delete_material_files(array $material): void
{
    if (($material['stored_name'] ?? '') !== '') {
        @unlink(UPLOAD_DIR . '/' . basename($material['stored_name']));
    }
    foreach (q_all('SELECT stored_name FROM material_images WHERE material_id = ?', [(int) $material['id']]) as $img) {
        delete_image_file(IMAGE_DIR, $img['stored_name']);
    }
}

/** Normalises $_FILES['x'] for <input type=file multiple name="x[]"> into a list. */
function uploaded_files(string $field): array
{
    $f = $_FILES[$field] ?? null;
    if (!$f || !is_array($f['name'])) {
        return $f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE ? [$f] : [];
    }
    $list = [];
    foreach ($f['name'] as $i => $name) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $list[] = ['name' => $name, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $list;
}
