<?php
// Aurora Taxi admin dashboard: front controller.
// Security headers, session, setup/login gate, CSRF check, then the permission-checked page.
declare(strict_types=1);

require __DIR__ . '/../app/lib/auth.php';
require __DIR__ . '/../app/admin/helpers.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");

// Page => permission needed (see can() in app/lib/auth.php).
const PAGES = [
    'dashboard' => 'any',
    'bookings' => 'manage',
    'fares' => 'manage',
    'coupons' => 'manage',
    'texts' => 'texts',
    'settings' => 'manage',
    'users' => 'users',
    'log' => 'security',
    'account' => 'any',
];

session_boot();
$method = $_SERVER['REQUEST_METHOD'];
$page = (string)($_GET['p'] ?? 'dashboard');

require __DIR__ . '/../app/admin/gate.php'; // exits unless fully logged in

$me = current_user();
if (!isset(PAGES[$page])) $page = 'dashboard';
if (PAGES[$page] !== 'any' && !can(PAGES[$page])) deny();
if ($method === 'POST' && !csrf_ok()) {
    flash('The form expired. Please try again.', 'err');
    go($page);
}
require __DIR__ . '/../app/admin/pages/' . $page . '.php';
