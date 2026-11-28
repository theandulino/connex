<?php
/** Speiseplan — weekly menu of the canteen and the boarding house (Internat). Admins and teachers edit it. */
require dirname(__DIR__, 3) . '/includes/bootstrap.php';

$me = require_login();
$canEdit = is_teacher($me);
$place = input('p') === 'internat' ? 'internat' : 'kantine';
// Weekend: the canteen shows next week right away.
$week = max(-1, min(3, (int) input('w', (int) date('N') >= 6 && $place === 'kantine' ? '1' : '0')));
$monday = strtotime('monday this week', strtotime('today')) + $week * 7 * 86400;
$days = [];
for ($i = 0; $i < ($place === 'internat' ? 7 : 5); $i++) {
    $days[] = date('Y-m-d', strtotime("+$i day", $monday));
}
$editing = $canEdit && input('edit') === '1';
$selfUrl = fn(array $q = []) => url('/home/app/speiseplan/', array_filter($q + ['p' => $place === 'internat' ? 'internat' : null, 'w' => $week], fn($v) => $v !== null));

if (is_post() && $canEdit) {
    live_topic('menu');
    $texts = (array) ($_POST['menu'] ?? []);
    $prices = (array) ($_POST['price'] ?? []);
    foreach ($days as $d) {
        foreach (array_keys(MENU_MEALS[$place]) as $meal) {
            $text = trim((string) ($texts[$d][$meal] ?? ''));
            $price = trim((string) ($prices[$d][$meal] ?? ''));
            q_exec('DELETE FROM menus WHERE place = ? AND day = ? AND meal = ?', [$place, $d, $meal]);
            if ($text !== '') {
                q_exec('INSERT INTO menus (place, day, meal, text, price, updated_by, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
                    [$place, $d, $meal, str_cut($text, 390), str_cut($price, 28), (int) $me['id'], time()]);
            }
        }
    }
    flash('success', 'Speiseplan gespeichert.');
    redirect($selfUrl());
}

$rows = q_all('SELECT * FROM menus WHERE place = ? AND day >= ? AND day <= ?', [$place, $days[0], end($days)]);
$menu = [];
foreach ($rows as $r) {
    $menu[$r['day']][$r['meal']] = $r;
}
$weekdays = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

layout_start('Speiseplan', [
    'topics' => ['menu'],
    'active' => 'apps',
    'back' => url('/home/app/'),
    'narrow' => true,
    'action' => $canEdit && !$editing ? '<a class="appbar-btn" href="' . e($selfUrl(['edit' => 1])) . '" aria-label="Bearbeiten">' . icon('edit') . '</a>' : '',
]);
?>
<div class="page-head"><div><h1>Speiseplan</h1><p><?= $place === 'internat' ? 'Internat' : 'Kantine' ?> · <?= e(date('d.m.', $monday)) ?>–<?= e(date('d.m.Y', strtotime(end($days)))) ?></p></div>
    <?php if ($canEdit && !$editing): ?><a class="btn btn-sm btn-secondary hide-mobile" href="<?= e($selfUrl(['edit' => 1])) ?>"><?= icon('edit') ?> Bearbeiten</a><?php endif; ?>
</div>

<div class="chips">
    <a class="chip <?= $place === 'kantine' ? 'active' : '' ?>" href="<?= e(url('/home/app/speiseplan/', ['w' => $week])) ?>">🍽 Kantine</a>
    <a class="chip <?= $place === 'internat' ? 'active' : '' ?>" href="<?= e(url('/home/app/speiseplan/', ['p' => 'internat', 'w' => $week])) ?>">🛏 Internat</a>
</div>
<div class="week-nav">
    <?php if ($week > -1): ?><a class="btn btn-sm btn-ghost" href="<?= e($selfUrl(['w' => $week - 1])) ?>"><?= icon('back') ?> Vorherige</a><?php else: ?><span></span><?php endif; ?>
    <strong><?= $week === 0 ? 'Diese Woche' : ($week === 1 ? 'Nächste Woche' : ($week === -1 ? 'Letzte Woche' : 'In ' . $week . ' Wochen')) ?></strong>
    <?php if ($week < 3): ?><a class="btn btn-sm btn-ghost" href="<?= e($selfUrl(['w' => $week + 1])) ?>">Nächste <?= icon('chevron') ?></a><?php else: ?><span></span><?php endif; ?>
</div>

<?php if ($editing): ?>
    <form method="post" class="form">
        <?= csrf_field() ?>
        <?php foreach ($days as $d): ?>
            <div class="panel">
                <h2><?= e($weekdays[(int) date('N', strtotime($d))]) ?> <span class="muted small"><?= e(date('d.m.', strtotime($d))) ?></span></h2>
                <?php foreach (MENU_MEALS[$place] as $meal => $label): $cur = $menu[$d][$meal] ?? null; ?>
                    <div class="form-row" style="grid-template-columns:1fr 110px">
                        <div class="field"><label><?= e($label) ?></label><textarea name="menu[<?= e($d) ?>][<?= e($meal) ?>]" rows="2" maxlength="390" placeholder="leer = nichts eintragen"><?= e($cur['text'] ?? '') ?></textarea></div>
                        <div class="field"><label>Preis</label><input type="text" name="price[<?= e($d) ?>][<?= e($meal) ?>]" maxlength="28" value="<?= e($cur['price'] ?? '') ?>" placeholder="z. B. 5,90 €"></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
        <div style="display:flex;gap:8px"><button class="btn"><?= icon('check') ?> Speichern</button><a class="btn btn-ghost" href="<?= e($selfUrl()) ?>">Abbrechen</a></div>
    </form>
<?php elseif (!$rows): ?>
    <?= empty_state('calendar', 'Noch kein Speiseplan', $canEdit ? 'Trag den Plan für diese Woche ein – alle sehen ihn sofort.' : 'Für diese Woche wurde noch nichts eingetragen.', $canEdit ? '<a class="btn" href="' . e($selfUrl(['edit' => 1])) . '">' . icon('edit') . ' Eintragen</a>' : '') ?>
<?php else: ?>
    <div class="menu-days">
        <?php foreach ($days as $d): $today = $d === date('Y-m-d'); ?>
            <div class="panel menu-day<?= $today ? ' today' : '' ?><?= $d < date('Y-m-d') ? ' past' : '' ?>"<?= $today ? ' id="heute"' : '' ?>>
                <h2><?= e($weekdays[(int) date('N', strtotime($d))]) ?><?= $today ? ' <span class="badge badge-live">Heute</span>' : '' ?> <span class="muted small"><?= e(date('d.m.', strtotime($d))) ?></span></h2>
                <?php $any = false; foreach (MENU_MEALS[$place] as $meal => $label): if (empty($menu[$d][$meal])) continue; $any = true; $m = $menu[$d][$meal]; ?>
                    <div class="menu-meal">
                        <span class="muted small"><?= e($label) ?></span>
                        <div class="menu-text"><?= nl2br(e($m['text']), false) ?></div>
                        <?php if ($m['price'] !== ''): ?><span class="menu-price"><?= e($m['price']) ?></span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
                <?php if (!$any): ?><p class="muted small" style="margin:0">Kein Eintrag</p><?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
<?php layout_end();
