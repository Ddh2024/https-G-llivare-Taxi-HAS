<?php
// Admin page: settings. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

if ($method === 'POST') {
    $wa = preg_replace('/\D/', '', post('whatsapp', 20));
    $tel = '+' . preg_replace('/\D/', '', post('phoneE164', 20));
    $email = post('email', 120);
    if (strlen($wa) < 8 || strlen($tel) < 9 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        flash('Check the phone, WhatsApp and e-mail fields.', 'err');
        go('settings');
    }
    store_update('settings.json', function (array $s) use ($wa, $tel, $email) {
        $s['business'] = ['name' => post('name', 80) ?: 'Aurora Taxi Kiruna', 'phoneDisplay' => post('phoneDisplay', 30) ?: $tel,
                          'phoneE164' => $tel, 'whatsapp' => $wa, 'email' => $email, 'address' => post('address', 160)];
        $s['saveBookings'] = !empty($_POST['saveBookings']);
        $s['couponsEnabled'] = !empty($_POST['couponsEnabled']);
        $s['retentionDays'] = max(7, min(365, (int)num('retentionDays') ?: 90));
        return $s;
    });
    audit('settings-save');
    flash('Settings saved.');
    go('settings');
}
$s = settings();
$bz = $s['business'];
layout_start('Business settings', 'settings', 'Contact details shown on the website, and how the booking form behaves.');
echo '<form method="post" class="card grid">' . csrf_field();
echo '<h2 class="full">Contact details on the website</h2>';
echo '<label>Business name<input name="name" value="' . h($bz['name']) . '" maxlength="80"></label>';
echo '<label>Phone as shown<input name="phoneDisplay" value="' . h($bz['phoneDisplay']) . '" maxlength="30"></label>';
echo '<label>Phone for the call button (+46…)<input name="phoneE164" value="' . h($bz['phoneE164']) . '" maxlength="20" required></label>';
echo '<label>WhatsApp number (country code, digits only)<input name="whatsapp" value="' . h($bz['whatsapp']) . '" maxlength="20" required></label>';
echo '<label>Booking e-mail<input type="email" name="email" value="' . h($bz['email']) . '" maxlength="120" required></label>';
echo '<label>Address<input name="address" value="' . h($bz['address']) . '" maxlength="160"></label>';
echo '<h2 class="full">Booking form</h2>';
echo '<label class="check"><input type="checkbox" name="couponsEnabled" value="1"' . ($s['couponsEnabled'] ? ' checked' : '') . '> Show the coupon field</label>';
echo '<label class="check"><input type="checkbox" name="saveBookings" value="1"' . ($s['saveBookings'] ? ' checked' : '') . '> Save booking requests in this dashboard</label>';
echo '<label>Delete saved requests after (days)<input name="retentionDays" value="' . (int)$s['retentionDays'] . '" inputmode="numeric"></label>';
echo '<p class="muted full">Saved requests contain customers\' names and phone numbers. Mention this in your privacy text. The booking form says so automatically while saving is on.</p>';
echo '<div class="row-actions full"><button class="btn">Save settings</button></div></form>';
layout_end();
