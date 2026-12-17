<?php
// Receives a booking request from the booking form (sent alongside WhatsApp/e-mail).
// Saves it for the dashboard when "Save booking requests" is on, and counts coupon use.
declare(strict_types=1);
require __DIR__ . '/../app/lib/core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false], 405);
require_same_origin();
if (!rate_limit('booking', 10, 3600)) json_out(['ok' => false, 'error' => 'rate'], 429);

$in = read_json_body(8192);
if (!empty($in['website'])) json_out(['ok' => true]); // honeypot: pretend success

$b = [
    'id' => new_id(),
    'created' => now_iso(),
    'status' => 'new',
    'channel' => ($in['channel'] ?? '') === 'email' ? 'email' : 'whatsapp',
    'from' => clean($in['from'] ?? '', 120),
    'to' => clean($in['to'] ?? '', 120),
    'when' => clean($in['when'] ?? '', 40),
    'pax' => max(1, min(8, (int)($in['pax'] ?? 1))),
    'bags' => max(0, min(10, (int)($in['bags'] ?? 0))),
    'ref' => preg_replace('/[^A-Za-z0-9 -]/', '', clean($in['ref'] ?? '', 20)),
    'extras' => array_values(array_intersect((array)($in['extras'] ?? []), ['child-seat', 'skis', 'return', 'invoice'])),
    'note' => clean($in['note'] ?? '', 400),
    'name' => clean($in['name'] ?? '', 60),
    'phone' => clean($in['phone'] ?? '', 20),
    'price' => clean($in['price'] ?? '', 80),
    'lang' => in_array($in['lang'] ?? '', LANGS, true) ? $in['lang'] : 'en',
    'coupon' => '',
    'adminNote' => '',
];
if ($b['from'] === '' || $b['to'] === '' || $b['name'] === '' || !preg_match('/^\+?[0-9][0-9 ()-]{5,18}$/', $b['phone'])) {
    json_out(['ok' => false, 'error' => 'invalid'], 422);
}

$code = strtoupper(clean($in['coupon'] ?? '', 32));
if ($code !== '') {
    $amount = isset($in['amount']) && is_numeric($in['amount']) ? (float)$in['amount'] : null;
    [$c] = coupon_check($code, $amount);
    if ($c) {
        $b['coupon'] = $c['code'];
        store_update('coupons.json', function (array $all) use ($c) {
            foreach ($all as &$x) {
                if ($x['id'] === $c['id']) $x['uses'] = ($x['uses'] ?? 0) + 1;
            }
            return $all;
        });
    }
}

if (settings()['saveBookings']) {
    store_update('bookings.json', function (array $all) use ($b) {
        array_unshift($all, $b);
        return array_slice($all, 0, 5000);
    });
    purge_old_bookings();
}
json_out(['ok' => true]);
