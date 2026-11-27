<?php
/**
 * digi4school integration (link-based).
 *
 * digi4school has no public API. CONNEX therefore only stores *links*: to a book,
 * to the digi4school start page, or to a digi4school class invitation. Students
 * sign in at digi4school themselves — CONNEX never sees credentials or book content.
 */
declare(strict_types=1);

const D4S_HOME = 'https://digi4school.at/';

/** Returns a normalised https://(*.)digi4school.at URL, '' for empty input, or null if invalid. */
function d4s_url(string $input): ?string
{
    $input = trim($input);
    if ($input === '') {
        return '';
    }
    if (!preg_match('~^https?://~i', $input)) {
        $input = 'https://' . $input;
    }
    $p = parse_url($input);
    $host = strtolower($p['host'] ?? '');
    if (!$p || !in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true)
        || !($host === 'digi4school.at' || str_ends_with($host, '.digi4school.at'))
        || isset($p['user']) || isset($p['pass']) || strlen($input) > 500) {
        return null;
    }
    return 'https://' . $host . ($p['path'] ?? '/') . (isset($p['query']) ? '?' . $p['query'] : '') . (isset($p['fragment']) ? '#' . $p['fragment'] : '');
}

function book_open_url(array $book): string
{
    return ($book['d4s_url'] ?? '') !== '' ? $book['d4s_url'] : D4S_HOME;
}

/** Books the user may see/use: own books + books assigned to their class (+ all for admins when $all). */
function books_for(array $user): array
{
    return q_all(
        "SELECT b.*, u.display_name AS owner_name FROM books b JOIN users u ON u.id = b.owner_id
         WHERE b.owner_id = ? OR (b.class_name != '' AND b.class_name = ?)
         ORDER BY CASE WHEN b.class_name != '' THEN 0 ELSE 1 END, b.subject, b.title",
        [(int) $user['id'], (string) $user['class_name']]
    );
}

function book_visible(?array $book, array $user): bool
{
    return $book !== null && ((int) $book['owner_id'] === (int) $user['id']
        || ($book['class_name'] !== '' && $book['class_name'] === $user['class_name'])
        || is_admin($user));
}

/** May the user attach this book to their material/lesson? Own books and their class's books only. */
function book_usable(?array $book, array $user): bool
{
    return $book !== null && ((int) $book['owner_id'] === (int) $user['id']
        || ($book['class_name'] !== '' && $book['class_name'] === $user['class_name']));
}

function can_edit_book(array $book, array $user): bool
{
    return (int) $book['owner_id'] === (int) $user['id'] || is_admin($user);
}

/** Generated cover (we don't hotlink publisher artwork). */
function book_cover(array $book, string $size = ''): string
{
    $palette = ['#8f0c2e', '#244b75', '#1f7a5a', '#b5651d', '#6b3fa0', '#0f7c8c', '#c2185b', '#4a5568'];
    $key = $book['subject'] !== '' ? $book['subject'] : $book['title'];
    $color = $palette[abs(crc32($key)) % count($palette)];
    $label = $book['subject'] !== '' ? $book['subject'] : 'Schulbuch';
    return '<span class="book-cover ' . e($size) . '" style="--cover:' . e($color) . '" aria-hidden="true">'
        . '<span class="book-cover-subject">' . e(str_cut($label, 18)) . '</span>'
        . '<span class="book-cover-title">' . e(str_cut($book['title'], 42)) . '</span></span>';
}

/** "📖 Mathematik 2 · S. 42" chip that opens the book in digi4school. */
function book_ref(?array $book, string $page = ''): string
{
    if (!$book) {
        return '';
    }
    $label = $book['title'] . ($page !== '' ? ' · S. ' . $page : '');
    return '<a class="book-ref" href="' . e(book_open_url($book)) . '" target="_blank" rel="noopener noreferrer" title="In digi4school öffnen">'
        . icon('book') . '<span>' . e($label) . '</span>' . icon('external', 'ext') . '</a>';
}

/** <select> of the user's books for forms. */
function book_select(array $books, ?int $selected, string $name = 'book_id', string $id = 'book_id'): string
{
    $html = '<select name="' . e($name) . '" id="' . e($id) . '"><option value="">– kein Schulbuch –</option>';
    foreach ($books as $b) {
        $html .= '<option value="' . (int) $b['id'] . '"' . ((int) $selected === (int) $b['id'] ? ' selected' : '') . '>'
            . e(($b['subject'] !== '' ? $b['subject'] . ' – ' : '') . $b['title']) . '</option>';
    }
    return $html . '</select>';
}

function class_d4s_link(string $class): ?string
{
    if ($class === '') {
        return null;
    }
    $v = q_val('SELECT d4s_url FROM class_links WHERE class_name = ?', [$class]);
    return $v ? (string) $v : null;
}
