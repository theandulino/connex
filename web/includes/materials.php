<?php
/** Learning material helpers (upload validation, rendering). */
declare(strict_types=1);

const MATERIAL_MAX_BYTES = 10 * 1024 * 1024;
const MATERIAL_MAX_IMAGES = 10;

/** Columns for material lists (incl. first photo as thumbnail). Use with "materials m JOIN users u". */
const MATERIAL_LIST_COLUMNS = 'm.*, u.display_name,
    (SELECT i.id FROM material_images i WHERE i.material_id = m.id ORDER BY i.sort, i.id LIMIT 1) AS thumb_id,
    (SELECT COUNT(*) FROM material_images i WHERE i.material_id = m.id) AS image_count';

const MATERIAL_TYPES = [
    'pdf'  => 'application/pdf',
    'doc'  => 'application/msword',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'ppt'  => 'application/vnd.ms-powerpoint',
    'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    'xls'  => 'application/vnd.ms-excel',
    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    'odt'  => 'application/vnd.oasis.opendocument.text',
    'odp'  => 'application/vnd.oasis.opendocument.presentation',
    'ods'  => 'application/vnd.oasis.opendocument.spreadsheet',
    'txt'  => 'text/plain',
    'md'   => 'text/plain',
    'csv'  => 'text/plain',
    'png'  => 'image/png',
    'jpg'  => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif'  => 'image/gif',
    'webp' => 'image/webp',
    'zip'  => 'application/zip',
];

/**
 * Validates and stores an uploaded file.
 * @return array{stored:string, original:string, mime:string, size:int}|string  data on success, error message on failure
 */
function store_upload(array $file): array|string
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err === UPLOAD_ERR_NO_FILE) {
        return 'Bitte wähle eine Datei aus.';
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        return 'Die Datei ist zu groß (max. ' . format_bytes(max_upload_bytes()) . ').';
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
        return 'Der Upload ist fehlgeschlagen. Bitte versuche es erneut.';
    }
    $size = (int) $file['size'];
    if ($size <= 0 || $size > MATERIAL_MAX_BYTES) {
        return 'Die Datei ist zu groß (max. ' . format_bytes(MATERIAL_MAX_BYTES) . ').';
    }
    $original = basename(str_replace('\\', '/', (string) $file['name']));
    $ext = strtolower(pathinfo($original, PATHINFO_EXTENSION));
    if (!isset(MATERIAL_TYPES[$ext])) {
        return 'Dieser Dateityp ist nicht erlaubt. Erlaubt: ' . implode(', ', array_keys(MATERIAL_TYPES)) . '.';
    }

    $mime = MATERIAL_TYPES[$ext];
    if (str_starts_with($mime, 'image/') && function_exists('getimagesize') && @getimagesize($file['tmp_name']) === false) {
        return 'Das Bild scheint beschädigt zu sein.';
    }
    if (class_exists('finfo')) {
        $detected = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']) ?: '';
        // Block HTML/script/SVG disguised as documents.
        if (preg_match('~(html|javascript|svg|x-php|x-sh)~i', $detected)) {
            return 'Diese Datei ist nicht erlaubt.';
        }
    }

    if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0770, true)) {
        return 'Upload-Ordner fehlt. Bitte Admin kontaktieren.';
    }
    $stored = bin2hex(random_bytes(16)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . '/' . $stored)) {
        return 'Die Datei konnte nicht gespeichert werden.';
    }
    return ['stored' => $stored, 'original' => str_cut($original, 180), 'mime' => $mime, 'size' => $size];
}

function max_upload_bytes(): int
{
    $toBytes = function (string $v): int {
        $v = trim($v);
        $n = (int) $v;
        return match (strtolower(substr($v, -1))) {
            'g' => $n * 1024 ** 3,
            'm' => $n * 1024 ** 2,
            'k' => $n * 1024,
            default => $n,
        };
    };
    $limits = array_filter([
        MATERIAL_MAX_BYTES,
        $toBytes((string) ini_get('upload_max_filesize')),
        $toBytes((string) ini_get('post_max_size')),
    ]);
    return min($limits);
}

function material_ext(array $m): string
{
    return $m['original_name'] !== '' ? strtoupper(pathinfo($m['original_name'], PATHINFO_EXTENSION)) : 'FOTO';
}

function render_material_item(array $m): string
{
    $thumb = !empty($m['thumb_id'])
        ? '<span class="thumb"><img src="' . e(material_image_url((int) $m['thumb_id'], true)) . '" alt="" loading="lazy" decoding="async">'
            . ((int) ($m['image_count'] ?? 0) > 1 ? '<span class="thumb-count">' . (int) $m['image_count'] . '</span>' : '') . '</span>'
        : '<span class="tile-icon" style="margin:0;width:42px;height:42px;font-size:10px;font-weight:800">' . e(material_ext($m)) . '</span>';
    return '<a class="list-item" href="' . e(url('/home/app/assets/', ['id' => $m['id']])) . '">'
        . $thumb
        . '<div class="grow"><div class="title">' . e($m['title']) . '</div>'
        . '<div class="sub">' . e(implode(' · ', array_filter([$m['subject'], $m['class_name'] !== '' ? 'Klasse ' . $m['class_name'] : '', $m['display_name']]))) . '</div></div>'
        . '<span class="meta">' . e(format_bytes((int) $m['size'])) . '<br>' . e(time_ago((int) $m['created_at'])) . '</span>'
        . '</a>';
}
