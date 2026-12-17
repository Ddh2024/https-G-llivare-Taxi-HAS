<?php
// Admin page: fares. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

if ($method === 'POST') {
    $act = post('action', 20);
    if ($act === 'tariff') {
        store_update('settings.json', function (array $s) {
            $s['tariff'] = ['enabled' => !empty($_POST['enabled']), 'start' => num('start'), 'perKm' => num('perKm'), 'minimum' => num('minimum')];
            return $s;
        });
        audit('tariff-save', json_encode(settings()['tariff']));
        flash('Tariff saved.');
        go('fares');
    }
    $from = post('from', 40);
    $to = post('to', 40);
    $ids = array_column(places(), 'id');
    if ($act === 'add') {
        if (!in_array($from, $ids, true) || !in_array($to, $ids, true) || $from === $to) {
            flash('Pick two different places.', 'err');
            go('fares');
        }
        $price = num('price');
        if ($price <= 0) { flash('Enter a price above 0.', 'err'); go('fares'); }
        $replaced = false;
        store_update('fares.json', function (array $all) use ($from, $to, $price, &$replaced) {
            foreach ($all as &$f) {
                if (($f['from'] === $from && $f['to'] === $to) || ($f['from'] === $to && $f['to'] === $from)) {
                    $f['price'] = $price; $f['active'] = true; $replaced = true;
                    return $all;
                }
            }
            $all[] = ['id' => new_id(), 'from' => $from, 'to' => $to, 'price' => $price, 'active' => true];
            return $all;
        });
        audit('fare-' . ($replaced ? 'update' : 'add'), place_name($from) . ' ↔ ' . place_name($to) . ' = ' . $price);
        flash($replaced ? 'That route already had a price, so it was updated.' : 'Price added. It shows on the website within a minute.');
        go('fares');
    }
    $id = post('id', 20);
    $label = '';
    store_update('fares.json', function (array $all) use ($id, $act, &$label) {
        foreach ($all as $i => &$f) {
            if ($f['id'] !== $id) continue;
            $label = place_name($f['from']) . ' ↔ ' . place_name($f['to']);
            if ($act === 'delete') unset($all[$i]);
            elseif ($act === 'toggle') $f['active'] = empty($f['active']);
            elseif ($act === 'price' && num('price') > 0) $f['price'] = num('price');
        }
        return array_values($all);
    });
    audit('fare-' . $act, $label . ($act === 'price' ? ' = ' . num('price') : ''));
    flash($act === 'delete' ? 'Price removed. The website shows "Price on booking" for that route.' : 'Price updated.');
    go('fares');
}
$t = settings()['tariff'];
layout_start('Prices', 'fares', 'What the booking form quotes. The driver still confirms every price by reply.');
echo '<section class="card"><h2>Fixed prices</h2><p class="muted">A fixed price shows in the booking form as "Fixed price" and works in both directions. Routes without one show the tariff estimate, or "Price on booking".</p>';
echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="add">';
echo '<label>From<select name="from" required><option value="">Choose…</option>' . place_options() . '</select></label>';
echo '<label>To<select name="to" required><option value="">Choose…</option>' . place_options() . '</select></label>';
echo '<label>Price (SEK)<input name="price" required inputmode="decimal" size="7"></label><button class="btn">Add price</button></form>';
$fares = fares();
usort($fares, fn($a, $b) => [place_name($a['from']), place_name($a['to'])] <=> [place_name($b['from']), place_name($b['to'])]);
if (!$fares) echo '<p class="empty">No fixed prices yet.</p>';
else {
    echo '<div class="tablewrap"><table><thead><tr><th>Route</th><th>Price</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($fares as $f) {
        $route = place_name($f['from']) . ' ↔ ' . place_name($f['to']);
        echo '<tr' . (empty($f['active']) ? ' class="off"' : '') . '><th scope="row">' . h($route) . '</th>';
        echo '<td><form method="post" class="inline tight">' . csrf_field() . '<input type="hidden" name="id" value="' . h($f['id']) . '"><input type="hidden" name="action" value="price"><input name="price" value="' . h($f['price']) . '" inputmode="decimal" size="7" aria-label="Price for ' . h($route) . '"><button class="btn btn--sm btn--ghost">Save</button></form></td>';
        echo '<td>' . (empty($f['active']) ? 'Hidden' : 'Live') . '</td><td class="actions">';
        echo action_btn('fares', $f['id'], 'toggle', empty($f['active']) ? 'Show' : 'Hide', '', $route);
        echo action_btn('fares', $f['id'], 'delete', 'Remove', 'Remove this price?', $route);
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';
echo '<section class="card"><h2>Tariff estimate</h2><p class="muted">Optional. For routes without a fixed price, the booking form shows "approx." start fee + price per km (rounded to 10 kr), never below the minimum.</p>';
echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="tariff">';
echo '<label class="check"><input type="checkbox" name="enabled" value="1"' . ($t['enabled'] ? ' checked' : '') . '> Show estimate</label>';
echo '<label>Start fee<input name="start" value="' . h($t['start']) . '" inputmode="decimal" size="6"></label>';
echo '<label>Per km<input name="perKm" value="' . h($t['perKm']) . '" inputmode="decimal" size="6"></label>';
echo '<label>Minimum<input name="minimum" value="' . h($t['minimum']) . '" inputmode="decimal" size="6"></label>';
echo '<button class="btn">Save tariff</button></form></section>';
layout_end();
