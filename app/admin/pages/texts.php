<?php
// Admin page: texts. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

$defaults = defaults('texts.json');
if ($method === 'POST') {
    $act = post('action', 20);
    if ($act === 'banner') {
        store_update('settings.json', function (array $s) {
            $s['banner'] = ['active' => !empty($_POST['active']), 'style' => post('style', 10) === 'warn' ? 'warn' : 'info',
                            'en' => post('en', 240), 'sv' => post('sv', 240), 'de' => post('de', 240)];
            return $s;
        });
        audit('banner-save', post('en', 240));
        flash('Banner saved.');
        go('texts');
    }
    $key = post('key', 80);
    if (!isset($defaults[$key])) { flash('Unknown text.', 'err'); go('texts'); }
    store_update('texts.json', function (array $all) use ($key, $act, $defaults) {
        if ($act === 'reset') { unset($all[$key]); return $all; }
        $row = [];
        foreach (LANGS as $l) {
            $v = clean($_POST[$l] ?? '', 600);
            // Only keep real changes; an unchanged default is not an override.
            if ($v !== '' && $v !== ($defaults[$key][$l] ?? '')) $row[$l] = $v;
        }
        if ($row) $all[$key] = $row; else unset($all[$key]);
        return $all;
    });
    audit('text-' . $act, $key);
    flash($act === 'reset' ? 'Text reset to the original.' : 'Text saved. It shows on the website within a minute.');
    go('texts', array_filter(['q' => $_GET['q'] ?? '', 'changed' => $_GET['changed'] ?? '']));
}
$b = settings()['banner'];
layout_start('Text & banner', 'texts', 'Change any heading, button or label in English, Swedish and German.');
echo '<section class="card"><h2>Announcement banner</h2><p class="muted">A strip at the top of every page, e.g. holiday hours or a coupon campaign. Leave a language empty to show the English text.</p>';
echo '<form method="post" class="grid">' . csrf_field() . '<input type="hidden" name="action" value="banner">';
foreach (['en' => 'English', 'sv' => 'Swedish', 'de' => 'German'] as $l => $name) {
    echo '<label>' . $name . '<input name="' . $l . '" value="' . h($b[$l]) . '" maxlength="240"></label>';
}
echo '<label>Look<select name="style"><option value="info"' . ($b['style'] === 'info' ? ' selected' : '') . '>Calm (aurora green)</option><option value="warn"' . ($b['style'] === 'warn' ? ' selected' : '') . '>Important (gold)</option></select></label>';
echo '<label class="check"><input type="checkbox" name="active" value="1"' . ($b['active'] ? ' checked' : '') . '> Show banner</label>';
echo '<div class="row-actions"><button class="btn">Save banner</button></div></form></section>';

$q = clean($_GET['q'] ?? '', 60);
$onlyChanged = !empty($_GET['changed']);
$over = texts();
echo '<section class="card"><h2>Website text</h2><p class="muted">Every heading, button and label of the site in English, Swedish and German. Change a field and click Save; empty fields keep the original. Longer destination-page paragraphs are not listed here.</p>';
echo '<form class="filters" method="get"><input type="hidden" name="p" value="texts"><input name="q" value="' . h($q) . '" placeholder="Search, e.g. airport or Book" aria-label="Search website text">';
echo '<label class="check"><input type="checkbox" name="changed" value="1"' . ($onlyChanged ? ' checked' : '') . '> Only changed</label><button class="btn btn--sm">Search</button></form>';
$shown = 0;
foreach ($defaults as $key => $d) {
    $cur = $over[$key] ?? [];
    if ($onlyChanged && !$cur) continue;
    if ($q !== '' && stripos($key . ' ' . implode(' ', $d) . ' ' . implode(' ', $cur), $q) === false) continue;
    if (++$shown > 60) { echo '<p class="muted">More results… narrow your search.</p>'; break; }
    echo '<form method="post" class="textrow' . ($cur ? ' changed' : '') . '">' . csrf_field() . '<input type="hidden" name="key" value="' . h($key) . '"><input type="hidden" name="action" value="save">';
    echo '<div class="key"><code>' . h($key) . '</code>' . ($cur ? ' <span class="tag">changed</span>' : '') . '</div>';
    foreach (['en' => 'EN', 'sv' => 'SV', 'de' => 'DE'] as $l => $tag) {
        $val = $cur[$l] ?? ($d[$l] ?? '');
        $long = mb_strlen($val) > 70;
        echo '<label><span>' . $tag . '</span>' . ($long ? '<textarea name="' . $l . '" rows="2" maxlength="600">' . h($val) . '</textarea>' : '<input name="' . $l . '" value="' . h($val) . '" maxlength="600">') . '</label>';
    }
    echo '<div class="row-actions"><button class="btn btn--sm">Save</button>';
    if ($cur) echo '<button class="btn btn--sm btn--ghost" name="action" value="reset" data-confirm="Go back to the original text?">Reset</button>';
    echo '</div></form>';
}
if (!$shown) echo '<p class="empty">Nothing matches.</p>';
echo '</section>';
layout_end();
