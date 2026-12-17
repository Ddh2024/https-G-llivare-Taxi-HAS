<?php
// Admin page: dashboard. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

if (!can('manage')) {
    layout_start('Overview', 'dashboard');
    echo '<section class="card"><p>Welcome. As an editor you can change the <a href="?p=texts">website text and banner</a>.</p></section>';
    if (empty($me['totpSecret'])) echo '<p class="flash flash--warn">Two-factor login is off. <a href="?p=account">Turn it on</a>.</p>';
    layout_end();
    return;
}
purge_old_bookings();
$bookings = store_read('bookings.json');
$coupons = coupons();
$today = (new DateTime('now', new DateTimeZone('Europe/Stockholm')))->format('Y-m-d');
$new = count(array_filter($bookings, fn($b) => $b['status'] === 'new'));
$todayN = count(array_filter($bookings, fn($b) => str_starts_with(local_time($b['created']), $today)));
$activeC = count(array_filter($coupons, fn($c) => !empty($c['active'])));
$s = settings();
layout_start('Overview', 'dashboard');
echo '<div class="kpis">';
echo '<a class="kpi" href="?p=bookings&status=new"><b>' . $new . '</b><span>New booking requests</span></a>';
echo '<div class="kpi"><b>' . $todayN . '</b><span>Requests today</span></div>';
echo '<a class="kpi" href="?p=fares"><b>' . count(array_filter(fares(), fn($f) => !empty($f['active']))) . '</b><span>Active fixed prices</span></a>';
echo '<a class="kpi" href="?p=coupons"><b>' . $activeC . '</b><span>Active coupons</span></a>';
echo '</div>';
if (empty($me['totpSecret'])) echo '<p class="flash flash--warn">Two-factor login is off for your account. <a href="?p=account">Turn it on</a> to protect full admin access.</p>';
if (!$s['saveBookings']) echo '<p class="flash flash--info">Saving booking requests is off, so this list stays empty. Change it in <a href="?p=settings">Business settings</a>.</p>';
echo '<h2 class="section-title">Latest booking requests</h2>';
bookings_table(array_slice($bookings, 0, 8), false);
layout_end();
