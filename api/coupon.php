<?php
// Checks a coupon code from the booking form. Rate-limited against guessing.
declare(strict_types=1);
require __DIR__ . '/../app/lib/core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['ok' => false], 405);
require_same_origin();
if (!rate_limit('coupon', 15, 600)) json_out(['ok' => false, 'error' => 'rate'], 429);

$in = read_json_body(1024);
$price = isset($in['price']) && is_numeric($in['price']) ? (float)$in['price'] : null;
[$c, $why, $min] = coupon_check((string)($in['code'] ?? ''), $price) + [null, null, null];
header('Cache-Control: no-store');
if (!$c) json_out(['ok' => false, 'error' => $why] + ($min ? ['min' => $min] : []));
json_out(['ok' => true, 'coupon' => coupon_public($c)]);
