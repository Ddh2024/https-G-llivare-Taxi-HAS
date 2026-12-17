<?php
// Admin page: coupons. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

if ($method === 'POST') {
    $act = post('action', 20);
    $id = post('id', 20);
    if ($act === 'save') {
        $code = strtoupper(post('code', 32));
        $type = post('type', 10) === 'fixed' ? 'fixed' : 'percent';
        $value = num('value');
        $from = post('validFrom', 10);
        $to = post('validTo', 10);
        $err = null;
        if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) $err = 'Code: 3–32 letters, numbers, dash or underscore.';
        elseif ($value <= 0 || ($type === 'percent' && $value > 100)) $err = 'Enter a discount above 0 (at most 100 for a percentage).';
        elseif (($from && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) || ($to && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to))) $err = 'Use valid dates.';
        elseif ($from && $to && $to < $from) $err = 'The end date is before the start date.';
        else foreach (coupons() as $c) if ($c['code'] === $code && $c['id'] !== $id) $err = 'That code already exists.';
        if ($err) { flash($err, 'err'); go('coupons', $id ? ['edit' => $id] : []); }
        $data = ['code' => $code, 'type' => $type, 'value' => $value, 'minFare' => num('minFare'),
                 'validFrom' => $from, 'validTo' => $to, 'maxUses' => (int)num('maxUses'),
                 'note' => post('note', 120), 'active' => !empty($_POST['active'])];
        store_update('coupons.json', function (array $all) use ($id, $data) {
            foreach ($all as &$c) if ($id && $c['id'] === $id) { $c = $data + $c; return $all; }
            $all[] = $data + ['id' => new_id(), 'uses' => 0, 'created' => now_iso()];
            return $all;
        });
        audit($id ? 'coupon-edit' : 'coupon-add', $code);
        flash($id ? 'Coupon saved.' : 'Coupon created. Customers can use it in the booking form now.');
        go('coupons');
    }
    $label = '';
    store_update('coupons.json', function (array $all) use ($id, $act, &$label) {
        foreach ($all as $i => &$c) {
            if ($c['id'] !== $id) continue;
            $label = $c['code'];
            if ($act === 'delete') unset($all[$i]);
            elseif ($act === 'toggle') $c['active'] = empty($c['active']);
            elseif ($act === 'reset') $c['uses'] = 0;
        }
        return array_values($all);
    });
    audit('coupon-' . $act, $label);
    flash(['delete' => 'Coupon deleted.', 'toggle' => 'Coupon updated.', 'reset' => 'Use counter reset.'][$act] ?? 'Done.');
    go('coupons');
}
$edit = null;
foreach (coupons() as $c) if ($c['id'] === ($_GET['edit'] ?? '')) $edit = $c;
$e = $edit ?? ['id' => '', 'code' => '', 'type' => 'percent', 'value' => '', 'minFare' => '', 'validFrom' => '', 'validTo' => '', 'maxUses' => '', 'note' => '', 'active' => true];
layout_start('Coupons', 'coupons', 'Discount codes customers enter in step 3 of the booking form.');
if (!settings()['couponsEnabled']) echo '<p class="flash flash--warn">Coupons are switched off in <a href="?p=settings">Business settings</a>, so the booking form hides the coupon field.</p>';
echo '<section class="card"><h2>' . ($edit ? 'Edit coupon ' . h($e['code']) : 'New coupon') . '</h2>';
echo '<form method="post" class="grid">' . csrf_field() . '<input type="hidden" name="action" value="save"><input type="hidden" name="id" value="' . h($e['id']) . '">';
echo '<label>Code<input name="code" value="' . h($e['code']) . '" required pattern="[A-Za-z0-9_\-]{3,32}" placeholder="WINTER10"></label>';
echo '<label>Type<select name="type"><option value="percent"' . ($e['type'] === 'percent' ? ' selected' : '') . '>Percent off</option><option value="fixed"' . ($e['type'] === 'fixed' ? ' selected' : '') . '>Fixed SEK off</option></select></label>';
echo '<label>Discount<input name="value" value="' . h($e['value']) . '" required inputmode="decimal"></label>';
echo '<label>Minimum price (SEK, optional)<input name="minFare" value="' . h($e['minFare'] ?: '') . '" inputmode="decimal"></label>';
echo '<label>Valid from (optional)<input type="date" name="validFrom" value="' . h($e['validFrom']) . '"></label>';
echo '<label>Valid until (optional)<input type="date" name="validTo" value="' . h($e['validTo']) . '"></label>';
echo '<label>Max uses (0 = unlimited)<input name="maxUses" value="' . h($e['maxUses'] ?: '') . '" inputmode="numeric"></label>';
echo '<label>Internal note<input name="note" value="' . h($e['note']) . '" maxlength="120"></label>';
echo '<label class="check"><input type="checkbox" name="active" value="1"' . (!empty($e['active']) ? ' checked' : '') . '> Active</label>';
echo '<div class="row-actions"><button class="btn">' . ($edit ? 'Save coupon' : 'Create coupon') . '</button>' . ($edit ? ' <a class="btn btn--ghost" href="?p=coupons">Cancel</a>' : '') . '</div></form></section>';
$list = coupons();
echo '<section class="card"><h2>All coupons</h2>';
if (!$list) echo '<p class="empty">No coupons yet.</p>';
else {
    echo '<div class="tablewrap"><table><thead><tr><th>Code</th><th>Discount</th><th>Valid</th><th>Used</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($list as $c) {
        [$ok, $why] = coupon_check($c['code']);
        $state = $ok ? 'Live' : (empty($c['active']) ? 'Off' : ucfirst((string)$why));
        echo '<tr' . ($ok ? '' : ' class="off"') . '><td><b>' . h($c['code']) . '</b>' . ($c['note'] ? '<br><small class="muted">' . h($c['note']) . '</small>' : '') . '</td>';
        echo '<td>' . ($c['type'] === 'percent' ? h($c['value']) . ' %' : money((float)$c['value'])) . ($c['minFare'] ? '<br><small class="muted">min ' . money((float)$c['minFare']) . '</small>' : '') . '</td>';
        echo '<td>' . h(($c['validFrom'] ?: '…') . ' – ' . ($c['validTo'] ?: '…')) . '</td>';
        echo '<td>' . (int)($c['uses'] ?? 0) . ($c['maxUses'] ? ' / ' . (int)$c['maxUses'] : '') . '</td><td>' . h($state) . '</td><td class="actions">';
        echo '<a class="btn btn--sm btn--ghost" href="?p=coupons&amp;edit=' . h($c['id']) . '" aria-label="Edit ' . h($c['code']) . '">Edit</a>';
        echo action_btn('coupons', $c['id'], 'toggle', empty($c['active']) ? 'Turn on' : 'Turn off', '', $c['code']);
        echo action_btn('coupons', $c['id'], 'reset', 'Reset uses', 'Set the use counter back to 0?', $c['code']);
        echo action_btn('coupons', $c['id'], 'delete', 'Delete', 'Delete this coupon?', $c['code']);
        echo '</td></tr>';
    }
    echo '</tbody></table></div><p class="muted">"Used" counts booking requests sent with the code. Apply the discount when you confirm the price with the customer.</p>';
}
echo '</section>';
layout_end();
