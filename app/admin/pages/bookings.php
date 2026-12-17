<?php
// Admin page: bookings. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

if ($method === 'POST') {
    $id = post('id', 20);
    $act = post('action', 20);
    store_update('bookings.json', function (array $all) use ($id, $act) {
        foreach ($all as $i => &$b) {
            if ($b['id'] !== $id) continue;
            if ($act === 'delete') unset($all[$i]);
            elseif (in_array($act, ['new', 'confirmed', 'done', 'cancelled'], true)) $b['status'] = $act;
            elseif ($act === 'note') $b['adminNote'] = post('adminNote', 400);
        }
        return array_values($all);
    });
    audit('booking-' . $act, $id);
    flash($act === 'delete' ? 'Booking request deleted.' : 'Booking updated.');
    go('bookings', array_filter(['status' => $_GET['status'] ?? '', 'q' => $_GET['q'] ?? '']));
}
purge_old_bookings();
$all = store_read('bookings.json');
$status = preg_replace('/[^a-z]/', '', (string)($_GET['status'] ?? ''));
$q = clean($_GET['q'] ?? '', 60);
$list = array_filter($all, function ($b) use ($status, $q) {
    if ($status && $b['status'] !== $status) return false;
    if ($q === '') return true;
    return stripos(implode(' ', [$b['name'], $b['phone'], $b['from'], $b['to'], $b['coupon'], $b['ref']]), $q) !== false;
});
if (($_GET['export'] ?? '') === 'csv') {
    audit('bookings-export');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="bookings-' . date('Y-m-d') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Received', 'Status', 'Name', 'Phone', 'From', 'To', 'When', 'Passengers', 'Bags', 'Flight/train', 'Extras', 'Coupon', 'Price shown', 'Message', 'Admin note']);
    foreach ($list as $b) {
        $row = [local_time($b['created']), $b['status'], $b['name'], $b['phone'], $b['from'], $b['to'], $b['when'], $b['pax'], $b['bags'], $b['ref'], implode(', ', $b['extras']), $b['coupon'], $b['price'], $b['note'], $b['adminNote']];
        // Stop spreadsheet formula injection from customer-typed text.
        fputcsv($out, array_map(fn($v) => preg_match('/^[=+\-@\t\r]/', (string)$v) ? "'" . $v : $v, $row));
    }
    exit;
}
layout_start('Bookings', 'bookings', 'Requests sent from the booking form. Confirm price and pick-up with the customer as usual.');
echo '<form class="filters" method="get"><input type="hidden" name="p" value="bookings">';
echo '<select name="status" aria-label="Status"><option value="">All statuses</option>';
foreach (['new' => 'New', 'confirmed' => 'Confirmed', 'done' => 'Done', 'cancelled' => 'Cancelled'] as $k => $v) {
    echo '<option value="' . $k . '"' . ($status === $k ? ' selected' : '') . '>' . $v . '</option>';
}
echo '</select><input name="q" value="' . h($q) . '" placeholder="Name, phone, place, coupon" aria-label="Search bookings"><button class="btn btn--sm">Filter</button>';
echo '<a class="btn btn--sm btn--ghost" href="?' . h(http_build_query(['p' => 'bookings', 'status' => $status, 'q' => $q, 'export' => 'csv'])) . '">Download CSV</a></form>';
echo '<p class="muted">Requests are kept for ' . (int)settings()['retentionDays'] . ' days, then deleted automatically. Prices and pick-up are still confirmed with the customer on WhatsApp or e-mail.</p>';
bookings_table(array_values($list), true);
layout_end();
