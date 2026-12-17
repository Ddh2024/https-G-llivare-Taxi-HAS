<?php
// Shared helpers and view pieces for the admin dashboard.
declare(strict_types=1);

function flash(string $msg, string $type = 'ok'): void
{
    $_SESSION['flash'][] = [$type, $msg];
}

function go(string $page, array $q = []): never
{
    header('Location: ?' . http_build_query(['p' => $page] + $q), true, 303);
    exit;
}

function post(string $k, int $max = 200): string
{
    return clean($_POST[$k] ?? '', $max);
}

function num(string $k): float
{
    $v = str_replace([',', ' '], ['.', ''], (string)($_POST[$k] ?? ''));
    return is_numeric($v) ? max(0, round((float)$v, 2)) : 0.0;
}

function money(float $v): string
{
    return rtrim(rtrim(number_format($v, 2, '.', ' '), '0'), '.') . ' kr';
}

function local_time(string $iso): string
{
    $d = new DateTime($iso);
    $d->setTimezone(new DateTimeZone('Europe/Stockholm'));
    return $d->format('Y-m-d H:i');
}

// ---------------------------------------------------------------- layout

const BRAND_MARK = '<svg class="mark" viewBox="0 0 64 40" aria-hidden="true"><path d="M8 14c10-9 26-11 40-4-12-2-24 0-34 7z" fill="#3ef2b0" opacity=".85"/><path d="M52 3l1.3 3.2L56.5 7.5 53.3 8.8 52 12l-1.3-3.2L47.5 7.5l3.2-1.3z" fill="#f2b632"/><path d="M2 36l14-14 7 6 9-11 9 9 6-5 15 15" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/></svg>';

const NAV = [
    'Daily work' => [
        'dashboard' => ['Overview', 'any'],
        'bookings' => ['Bookings', 'manage'],
    ],
    'Website' => [
        'fares' => ['Prices', 'manage'],
        'coupons' => ['Coupons', 'manage'],
        'texts' => ['Text & banner', 'texts'],
        'settings' => ['Business settings', 'manage'],
    ],
    'Security' => [
        'users' => ['Users', 'users'],
        'log' => ['Activity log', 'security'],
        'account' => ['My account', 'any'],
    ],
];

/** Opens the page. $lead is an optional one-line explanation under the title. */
function layout_start(string $title, ?string $active = null, string $lead = ''): void
{
    $u = current_user();
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex,nofollow"><meta name="color-scheme" content="light dark"><title>' . h($title) . ' · Aurora Taxi admin</title>';
    echo '<link rel="icon" href="../assets/icon.svg"><link rel="stylesheet" href="admin.css?v=2"><script src="admin.js?v=2" defer></script></head>';
    echo '<body class="' . ($u ? 'app' : 'auth') . '"><a class="skip" href="#content">Skip to content</a>';
    if ($u) {
        echo '<header class="topbar"><span class="brand">' . BRAND_MARK . '<b>Aurora</b> admin</span>';
        echo '<button type="button" class="menubtn" aria-expanded="false" aria-controls="sidenav">Menu</button></header>';
        echo '<aside class="side" id="sidenav"><div class="brand brand--side">' . BRAND_MARK . '<span><b>AURORA</b><small>TAXI · ADMIN</small></span></div>';
        echo '<nav aria-label="Dashboard">';
        foreach (NAV as $group => $items) {
            $links = '';
            foreach ($items as $p => [$label, $perm]) {
                if ($perm !== 'any' && !can($perm)) continue;
                $links .= '<a href="?p=' . $p . '"' . ($p === $active ? ' aria-current="page"' : '') . '>' . h($label) . '</a>';
            }
            if ($links) echo '<p class="navgroup">' . h($group) . '</p>' . $links;
        }
        echo '</nav><div class="me"><span class="me__name">' . h($u['name'] ?: $u['username']) . '</span><span class="me__role">' . h(ROLES[$u['role']] ?? $u['role']) . '</span>';
        echo '<a href="../" target="_blank" rel="noopener">Open website<span class="sr"> (new tab)</span></a>';
        echo '<form method="post" action="?p=logout">' . csrf_field() . '<button class="linkbtn">Log out</button></form></div></aside>';
    } else {
        echo '<div class="brand brand--auth">' . BRAND_MARK . '<span><b>AURORA</b><small>TAXI · ADMIN</small></span></div>';
    }
    echo '<main id="content" class="main" tabindex="-1"><header class="pagehead"><h1>' . h($title) . '</h1>' . ($lead ? '<p>' . h($lead) . '</p>' : '') . '</header>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) {
        echo '<p class="flash flash--' . h($type) . '" role="' . ($type === 'err' ? 'alert' : 'status') . '">' . h($msg) . '</p>';
    }
    unset($_SESSION['flash']);
}

function layout_end(): void
{
    echo '</main></body></html>';
}

function deny(): never
{
    http_response_code(403);
    layout_start('No access');
    echo '<p>Your role does not allow this page.</p>';
    layout_end();
    exit;
}

function place_options(string $selected = ''): string
{
    $out = '';
    foreach (places() as $p) {
        $out .= '<option value="' . h($p['id']) . '"' . ($p['id'] === $selected ? ' selected' : '') . '>' . h($p['name']) . '</option>';
    }
    return $out;
}

/** A one-button POST form. $context names the item for screen readers, e.g. the coupon code. */
function action_btn(string $page, string $id, string $action, string $label, string $confirm = '', string $context = ''): string
{
    $cls = $action === 'delete' ? 'btn btn--sm btn--danger' : 'btn btn--sm btn--ghost';
    return '<form method="post" action="?p=' . h($page) . '" class="inline tight">' . csrf_field()
        . '<input type="hidden" name="id" value="' . h($id) . '"><input type="hidden" name="action" value="' . h($action) . '">'
        . '<button class="' . $cls . '"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '')
        . ($context ? ' aria-label="' . h($label . ': ' . $context) . '"' : '') . '>' . h($label) . '</button></form>';
}

const BOOKING_STATUS = ['new' => 'New', 'confirmed' => 'Confirmed', 'done' => 'Done', 'cancelled' => 'Cancelled'];
const EXTRAS = ['child-seat' => 'Child seat', 'skis' => 'Skis / sports gear', 'return' => 'Return trip', 'invoice' => 'Company invoice'];

/** Booking request cards. $full adds the status buttons and the internal note. */
function bookings_table(array $list, bool $full): void
{
    if (!$list) { echo '<p class="empty">No booking requests yet.</p>'; return; }
    echo '<ul class="bookings" role="list">';
    foreach ($list as $b) {
        $who = $b['name'] . ', ' . $b['from'] . ' to ' . $b['to'];
        $tel = preg_replace('/[^\d+]/', '', $b['phone']);
        echo '<li class="bk bk--' . h($b['status']) . '"><article aria-label="' . h($who) . '">';
        echo '<header class="bk__head"><span class="pill pill--' . h($b['status']) . '">' . h(BOOKING_STATUS[$b['status']] ?? $b['status']) . '</span>';
        echo '<time datetime="' . h($b['created']) . '">' . h(local_time($b['created'])) . '</time></header>';
        echo '<p class="bk__route">' . h($b['from']) . ' <span aria-hidden="true">→</span><span class="sr">to</span> ' . h($b['to']) . '</p>';
        echo '<p class="bk__meta">' . h($b['when']) . ' · ' . (int)$b['pax'] . ' pax · ' . (int)$b['bags'] . ' bags' . ($b['ref'] ? ' · ' . h($b['ref']) : '') . '</p>';
        if ($b['extras']) echo '<p class="bk__meta">' . h(implode(' · ', array_map(fn($x) => EXTRAS[$x] ?? $x, $b['extras']))) . '</p>';
        if ($b['price'] || $b['coupon']) echo '<p class="bk__price">' . h($b['price'] ?: 'Price on booking') . ($b['coupon'] && !str_contains($b['price'], $b['coupon']) ? ' <span class="tag">' . h($b['coupon']) . '</span>' : '') . '</p>';
        if ($b['note']) echo '<blockquote>' . h($b['note']) . '</blockquote>';
        echo '<p class="bk__who"><span>' . h($b['name']) . '</span> <a href="tel:' . h($tel) . '">' . h($b['phone']) . '</a> <a href="https://wa.me/' . h(ltrim($tel, '+')) . '" target="_blank" rel="noopener">WhatsApp<span class="sr"> (new tab)</span></a></p>';
        if ($full) {
            echo '<div class="bk__actions">';
            foreach (['confirmed' => 'Confirm', 'done' => 'Done', 'cancelled' => 'Cancel', 'new' => 'Mark new'] as $s => $l) {
                if ($s !== $b['status']) echo action_btn('bookings', $b['id'], $s, $l, '', $who);
            }
            echo action_btn('bookings', $b['id'], 'delete', 'Delete', 'Delete this booking request?', $who) . '</div>';
            echo '<form method="post" action="?p=bookings" class="inline note">' . csrf_field() . '<input type="hidden" name="id" value="' . h($b['id']) . '"><input type="hidden" name="action" value="note">';
            echo '<input name="adminNote" value="' . h($b['adminNote']) . '" placeholder="Internal note: driver, agreed price…" maxlength="400" aria-label="Internal note for ' . h($who) . '"><button class="btn btn--sm btn--ghost">Save note</button></form>';
        } elseif ($b['adminNote']) {
            echo '<p class="bk__meta">Note: ' . h($b['adminNote']) . '</p>';
        }
        echo '</article></li>';
    }
    echo '</ul>';
}
