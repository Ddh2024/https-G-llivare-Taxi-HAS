<?php
// Public, read-only site settings for the booking page: prices, coupon switch,
// contact details, edited texts and the announcement banner. No personal data.
declare(strict_types=1);
require __DIR__ . '/../app/lib/core.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') json_out(['ok' => false], 405);

$s = settings();
$fares = [];
foreach (fares() as $f) {
    if (!empty($f['active'])) $fares[$f['from'] . '>' . $f['to']] = (float)$f['price'];
}
$texts = [];
foreach (texts() as $key => $byLang) {
    foreach (LANGS as $l) {
        if (isset($byLang[$l]) && $byLang[$l] !== '') $texts[$l][$key] = $byLang[$l];
    }
}
$banner = $s['banner'];

header('Cache-Control: public, max-age=60');
json_out([
    'ok' => true,
    'business' => $s['business'],
    'fixedFares' => (object)$fares,
    'tariff' => $s['tariff']['enabled'] ? [
        'start' => (float)$s['tariff']['start'],
        'perKm' => (float)$s['tariff']['perKm'],
        'minimum' => (float)$s['tariff']['minimum'],
    ] : null,
    'texts' => (object)$texts,
    'banner' => $banner['active'] ? ['style' => $banner['style'], 'en' => $banner['en'], 'sv' => $banner['sv'], 'de' => $banner['de']] : null,
    'coupons' => (bool)$s['couponsEnabled'],
    'saveBookings' => (bool)$s['saveBookings'],
    'retentionDays' => (int)$s['retentionDays'],
]);
