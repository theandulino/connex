<?php
/** "Was ist neu" — the changelog (CHANGELOG.md in the repository root) as a page. */
require dirname(__DIR__, 2) . '/includes/bootstrap.php';

$user = current_user();

/** Inline Markdown we use in the changelog: **bold**, `code`, [text](link) → text. */
function changelog_inline(string $text): string
{
    $h = e($text);
    $h = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $h) ?? $h;
    $h = preg_replace('/`([^`]+)`/u', '<code>$1</code>', $h) ?? $h;
    return preg_replace('/\[([^\]]+)\]\([^)]+\)/u', '$1', $h) ?? $h;
}

/**
 * Versions from CHANGELOG.md: [['title' => '2.2.0 – 01.12.2026', 'html' => '…'], …].
 * Only what the changelog uses: "## " headings, paragraphs and "- " lists (one level of nesting).
 */
function changelog_versions(string $md): array
{
    $versions = [];
    $cur = null;
    $html = '';
    $depth = 0;
    $close = function () use (&$html, &$depth) {
        while ($depth > 0) {
            $html .= '</li></ul>';
            $depth--;
        }
    };
    foreach (preg_split('/\R/', $md) as $line) {
        if (str_starts_with($line, '## ')) {
            if ($cur !== null) {
                $close();
                $versions[] = ['title' => $cur, 'html' => $html];
            }
            $cur = trim(substr($line, 3));
            $html = '';
            continue;
        }
        if ($cur === null) {
            continue;   // title and notes for developers above the first version
        }
        if (preg_match('/^( *)- (.*)$/', $line, $m)) {
            $level = intdiv(strlen($m[1]), 2) + 1;
            if ($level > $depth) {
                while ($depth < $level) {
                    $html .= '<ul>';
                    $depth++;
                }
            } else {
                while ($depth > $level) {
                    $html .= '</li></ul>';
                    $depth--;
                }
                $html .= '</li>';
            }
            $html .= '<li>' . changelog_inline($m[2]);
        } elseif (preg_match('/^ {2,}(\S.*)$/', $line, $m) && $depth > 0) {
            $html .= ' ' . changelog_inline($m[1]);   // continuation of a list item
        } elseif (trim($line) === '') {
            continue;
        } else {
            $close();
            $html .= '<p>' . changelog_inline(trim($line)) . '</p>';
        }
    }
    if ($cur !== null) {
        $close();
        $versions[] = ['title' => $cur, 'html' => $html];
    }
    return $versions;
}

$file = dirname(APP_ROOT) . '/CHANGELOG.md';
$versions = is_readable($file) ? changelog_versions((string) file_get_contents($file)) : [];

layout_start('Was ist neu', ['back' => url('/help/'), 'narrow' => true, 'active' => $user ? 'apps' : '', 'live' => false]);
?>
<div class="page-head keep"><div><h1>Was ist neu</h1><p>Alle Versionen von CONNEX – du nutzt gerade <strong>v<?= e(APP_VERSION) ?></strong>.</p></div></div>
<?php if (!$versions): ?>
    <?= empty_state('info', 'Noch keine Einträge') ?>
<?php endif; ?>
<?php foreach ($versions as $i => $v): ?>
    <section class="panel changelog<?= $i === 0 ? ' changelog-latest' : '' ?>">
        <h2><?= e($v['title']) ?><?= str_starts_with($v['title'], APP_VERSION . ' ') ? ' <span class="badge badge-ok">aktuell</span>' : '' ?></h2>
        <?= $v['html'] ?>
    </section>
<?php endforeach; ?>
<?php layout_end();
