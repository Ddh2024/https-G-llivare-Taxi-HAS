<?php
// Aurora Taxi admin dashboard. One file, server-rendered, no external scripts.
declare(strict_types=1);
require __DIR__ . '/../app/lib/auth.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: same-origin');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");

session_boot();
$page = preg_replace('/[^a-z]/', '', (string)($_GET['p'] ?? 'dashboard'));
$method = $_SERVER['REQUEST_METHOD'];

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

function layout_start(string $title, ?string $active = null): void
{
    $u = current_user();
    $nav = [
        'dashboard' => ['Overview', 'any'],
        'bookings' => ['Bookings', 'manage'],
        'fares' => ['Prices', 'manage'],
        'coupons' => ['Coupons', 'manage'],
        'texts' => ['Site text & banner', 'texts'],
        'settings' => ['Business settings', 'manage'],
        'users' => ['Users', 'users'],
        'log' => ['Activity log', 'security'],
        'account' => ['My account & 2FA', 'any'],
    ];
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<meta name="robots" content="noindex,nofollow"><title>' . h($title) . ' · Aurora Taxi admin</title>';
    echo '<link rel="icon" href="../assets/icon.svg"><link rel="stylesheet" href="admin.css?v=1"><script src="admin.js?v=1" defer></script></head><body>';
    if ($u) {
        echo '<input type="checkbox" id="navtoggle" class="navtoggle" hidden><label for="navtoggle" class="burger" aria-label="Menu">☰</label>';
        echo '<aside class="side"><div class="logo"><b>AURORA</b><small>TAXI · ADMIN</small></div><nav>';
        foreach ($nav as $p => [$label, $perm]) {
            if ($perm !== 'any' && !can($perm)) continue;
            echo '<a href="?p=' . $p . '"' . ($p === $active ? ' class="on" aria-current="page"' : '') . '>' . h($label) . '</a>';
        }
        echo '</nav><div class="me"><span>' . h($u['name'] ?: $u['username']) . '</span><small>' . h(ROLES[$u['role']] ?? $u['role']) . '</small>';
        echo '<form method="post" action="?p=logout">' . csrf_field() . '<button class="link">Log out</button></form>';
        echo '<a class="link" href="../" target="_blank" rel="noopener">View website ↗</a></div></aside>';
    }
    echo '<main class="' . ($u ? 'main' : 'main main--auth') . '"><h1>' . h($title) . '</h1>';
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<p class="flash flash--' . h($type) . '" role="status">' . h($msg) . '</p>';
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

// ---------------------------------------------------------------- first run: create the superadmin

if (!users()) {
    $token = setup_token();
    if ($method === 'POST') {
        $username = post('username', 40);
        $pw = (string)($_POST['password'] ?? '');
        $err = null;
        if (!csrf_ok()) $err = 'The form expired. Try again.';
        elseif (!rate_limit('setup', 10, 3600)) $err = 'Too many attempts. Wait an hour.';
        elseif (!hash_equals($token, strtoupper(post('token', 40)))) $err = 'The setup code is wrong.';
        elseif (!preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username)) $err = 'Username: 3–40 letters, numbers, dot, dash or underscore.';
        elseif ($pw !== ($_POST['password2'] ?? '')) $err = 'The two passwords are different.';
        else $err = password_problem($pw, $username);
        if ($err) {
            flash($err, 'err');
            go('setup');
        }
        $u = ['id' => new_id(), 'username' => $username, 'name' => post('name', 60), 'role' => 'superadmin',
              'hash' => hash_password($pw), 'created' => now_iso(), 'sessionEpoch' => 0];
        $created = false;
        store_update('users.json', function (array $all) use ($u, &$created) {
            if ($all) return $all; // someone else finished setup first
            $created = true;
            return [$u];
        });
        if ($created) {
            @unlink(data_path('setup-token.txt'));
            start_session($u);
            audit('setup', 'Created superadmin ' . $username);
            flash('Your superadmin account is ready. Turn on two-factor login under My account next.');
        }
        go('dashboard');
    }
    layout_start('Create the superadmin account');
    echo '<form method="post" class="card narrow">' . csrf_field();
    echo '<p>This runs once. Find the setup code in the file <code>' . h(basename(data_dir())) . '/setup-token.txt</code> next to your website folder (open it in Hostinger File Manager).</p>';
    echo '<label>Setup code<input name="token" required autocomplete="off"></label>';
    echo '<label>Your name<input name="name" maxlength="60" autocomplete="name"></label>';
    echo '<label>Username<input name="username" required pattern="[A-Za-z0-9._\-]{3,40}" autocomplete="username"></label>';
    echo '<label>Password (12+ characters)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>';
    echo '<label>Repeat password<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>';
    echo '<button class="btn">Create superadmin</button></form>';
    layout_end();
    exit;
}

// ---------------------------------------------------------------- login, two-factor, logout

if ($page === 'logout' && $method === 'POST') {
    if (csrf_ok()) {
        audit('logout');
        logout();
    }
    go('login');
}

if (!current_user()) {
    $pending = isset($_SESSION['uid']) && empty($_SESSION['mfa_ok']) ? find_user($_SESSION['uid']) : null;
    if ($pending && ($_SESSION['mfa_started'] ?? 0) < time() - 300) { logout(); $pending = null; }

    if ($method === 'POST' && $pending) {
        if (csrf_ok() && login_locked($pending['username']) === 0 && totp_verify($pending, post('code', 10))) {
            login_succeeded($pending['username']);
            $_SESSION['mfa_ok'] = true;
            session_regenerate_id(true);
            update_user($pending['id'], fn($x) => ['lastLogin' => now_iso()] + $x);
            audit('login', '2FA');
            go('dashboard');
        }
        login_failed($pending['username']);
        flash('That code is not right. Check the time on your phone and try again.', 'err');
        go('login');
    }
    if ($method === 'POST') {
        $username = post('username', 40);
        $pw = (string)($_POST['password'] ?? '');
        $wait = login_locked($username);
        if (!csrf_ok()) {
            flash('The form expired. Try again.', 'err');
        } elseif ($wait > 0 || !rate_limit('login', 30, 900)) {
            flash('Too many failed attempts. Try again in ' . max(1, (int)ceil($wait / 60)) . ' minutes.', 'err');
        } else {
            $u = find_user_by_name($username);
            // Always run a hash check so timing doesn't reveal which usernames exist.
            $ok = password_verify($pw, $u['hash'] ?? hash_password('timing-equaliser'));
            if ($u && $ok && empty($u['disabled'])) {
                if (password_needs_rehash($u['hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
                    update_user($u['id'], fn($x) => ['hash' => hash_password($pw)] + $x);
                }
                start_session($u);
                if (!empty($u['totpSecret'])) {
                    $_SESSION['mfa_started'] = time();
                    go('login');
                }
                login_succeeded($username);
                update_user($u['id'], fn($x) => ['lastLogin' => now_iso()] + $x);
                audit('login');
                go('dashboard');
            }
            login_failed($username);
            audit('login-failed', $username);
            flash('Wrong username or password.', 'err');
        }
        go('login');
    }
    layout_start($pending ? 'Two-factor code' : 'Log in');
    echo '<form method="post" action="?p=login" class="card narrow">' . csrf_field();
    if ($pending) {
        echo '<p>Open your authenticator app and type the 6-digit code for Aurora Taxi.</p>';
        echo '<label>Code<input name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" autocomplete="one-time-code" autofocus></label>';
        echo '<button class="btn">Verify</button>';
    } else {
        echo '<label>Username<input name="username" required autocomplete="username" autofocus></label>';
        echo '<label>Password<input type="password" name="password" required autocomplete="current-password"></label>';
        echo '<button class="btn">Log in</button>';
    }
    echo '</form>';
    layout_end();
    exit;
}

$me = current_user();
if ($method === 'POST' && !csrf_ok()) {
    flash('The form expired. Please try again.', 'err');
    go($page);
}

// ---------------------------------------------------------------- pages

switch ($page) {

// ======================================================= overview
case 'dashboard':
default:
    if (!can('manage')) {
        layout_start('Overview', 'dashboard');
        echo '<section class="card"><p>Welcome. As an editor you can change the <a href="?p=texts">website text and banner</a>.</p></section>';
        if (empty($me['totpSecret'])) echo '<p class="flash flash--warn">Two-factor login is off. <a href="?p=account">Turn it on</a>.</p>';
        layout_end();
        break;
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
    echo '<h2>Latest booking requests</h2>';
    bookings_table(array_slice($bookings, 0, 8), false);
    layout_end();
    break;

// ======================================================= bookings
case 'bookings':
    if (!can('manage')) deny();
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
    layout_start('Bookings', 'bookings');
    echo '<form class="filters" method="get"><input type="hidden" name="p" value="bookings">';
    echo '<select name="status"><option value="">All statuses</option>';
    foreach (['new' => 'New', 'confirmed' => 'Confirmed', 'done' => 'Done', 'cancelled' => 'Cancelled'] as $k => $v) {
        echo '<option value="' . $k . '"' . ($status === $k ? ' selected' : '') . '>' . $v . '</option>';
    }
    echo '</select><input name="q" value="' . h($q) . '" placeholder="Search name, phone, place, coupon"><button class="btn btn--sm">Filter</button>';
    echo '<a class="btn btn--sm btn--ghost" href="?' . h(http_build_query(['p' => 'bookings', 'status' => $status, 'q' => $q, 'export' => 'csv'])) . '">Download CSV</a></form>';
    echo '<p class="muted">Requests are kept for ' . (int)settings()['retentionDays'] . ' days, then deleted automatically. Prices and pick-up are still confirmed with the customer on WhatsApp or e-mail.</p>';
    bookings_table(array_values($list), true);
    layout_end();
    break;

// ======================================================= prices
case 'fares':
    if (!can('manage')) deny();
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
    layout_start('Prices', 'fares');
    echo '<section class="card"><h2>Fixed prices</h2><p class="muted">A fixed price shows in the booking form as "Fixed price" and works in both directions. Routes without one show the tariff estimate, or "Price on booking".</p>';
    echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="add">';
    echo '<label>From<select name="from" required><option value="">Choose…</option>' . place_options() . '</select></label>';
    echo '<label>To<select name="to" required><option value="">Choose…</option>' . place_options() . '</select></label>';
    echo '<label>Price (SEK)<input name="price" required inputmode="decimal" size="7"></label><button class="btn">Add price</button></form>';
    $fares = fares();
    if (!$fares) echo '<p class="empty">No fixed prices yet.</p>';
    else {
        echo '<div class="tablewrap"><table><thead><tr><th>Route</th><th>Price</th><th>Status</th><th></th></tr></thead><tbody>';
        foreach ($fares as $f) {
            echo '<tr' . (empty($f['active']) ? ' class="off"' : '') . '><td>' . h(place_name($f['from'])) . ' ↔ ' . h(place_name($f['to'])) . '</td>';
            echo '<td><form method="post" class="inline tight">' . csrf_field() . '<input type="hidden" name="id" value="' . h($f['id']) . '"><input type="hidden" name="action" value="price"><input name="price" value="' . h($f['price']) . '" inputmode="decimal" size="7" aria-label="Price"><button class="btn btn--sm btn--ghost">Save</button></form></td>';
            echo '<td>' . (empty($f['active']) ? 'Hidden' : 'Live') . '</td><td class="actions">';
            echo action_btn('fares', $f['id'], 'toggle', empty($f['active']) ? 'Show' : 'Hide');
            echo action_btn('fares', $f['id'], 'delete', 'Remove', 'Remove this price?');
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
    break;

// ======================================================= coupons
case 'coupons':
    if (!can('manage')) deny();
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
    layout_start('Coupons', 'coupons');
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
            echo '<a class="btn btn--sm btn--ghost" href="?p=coupons&edit=' . h($c['id']) . '">Edit</a>';
            echo action_btn('coupons', $c['id'], 'toggle', empty($c['active']) ? 'Turn on' : 'Turn off');
            echo action_btn('coupons', $c['id'], 'reset', 'Reset uses', 'Set the use counter back to 0?');
            echo action_btn('coupons', $c['id'], 'delete', 'Delete', 'Delete this coupon?');
            echo '</td></tr>';
        }
        echo '</tbody></table></div><p class="muted">"Used" counts booking requests sent with the code. Apply the discount when you confirm the price with the customer.</p>';
    }
    echo '</section>';
    layout_end();
    break;

// ======================================================= texts and banner
case 'texts':
    if (!can('texts')) deny();
    $defaults = defaults('texts.json');
    if ($method === 'POST') {
        $act = post('action', 20);
        if ($act === 'banner') {
            store_update('settings.json', function (array $s) {
                $s['banner'] = ['active' => !empty($_POST['active']), 'style' => post('style', 10) === 'warn' ? 'warn' : 'info',
                                'en' => post('en', 240), 'sv' => post('sv', 240), 'de' => post('de', 240)];
                return $s;
            });
            audit('banner-save', post('en', 240));
            flash('Banner saved.');
            go('texts');
        }
        $key = post('key', 80);
        if (!isset($defaults[$key])) { flash('Unknown text.', 'err'); go('texts'); }
        store_update('texts.json', function (array $all) use ($key, $act, $defaults) {
            if ($act === 'reset') { unset($all[$key]); return $all; }
            $row = [];
            foreach (LANGS as $l) {
                $v = clean($_POST[$l] ?? '', 600);
                // Only keep real changes; an unchanged default is not an override.
                if ($v !== '' && $v !== ($defaults[$key][$l] ?? '')) $row[$l] = $v;
            }
            if ($row) $all[$key] = $row; else unset($all[$key]);
            return $all;
        });
        audit('text-' . $act, $key);
        flash($act === 'reset' ? 'Text reset to the original.' : 'Text saved. It shows on the website within a minute.');
        go('texts', array_filter(['q' => $_GET['q'] ?? '', 'changed' => $_GET['changed'] ?? '']));
    }
    $b = settings()['banner'];
    layout_start('Site text & banner', 'texts');
    echo '<section class="card"><h2>Announcement banner</h2><p class="muted">A strip at the top of every page, e.g. holiday hours or a coupon campaign. Leave a language empty to show the English text.</p>';
    echo '<form method="post" class="grid">' . csrf_field() . '<input type="hidden" name="action" value="banner">';
    foreach (['en' => 'English', 'sv' => 'Swedish', 'de' => 'German'] as $l => $name) {
        echo '<label>' . $name . '<input name="' . $l . '" value="' . h($b[$l]) . '" maxlength="240"></label>';
    }
    echo '<label>Look<select name="style"><option value="info"' . ($b['style'] === 'info' ? ' selected' : '') . '>Calm (aurora green)</option><option value="warn"' . ($b['style'] === 'warn' ? ' selected' : '') . '>Important (gold)</option></select></label>';
    echo '<label class="check"><input type="checkbox" name="active" value="1"' . ($b['active'] ? ' checked' : '') . '> Show banner</label>';
    echo '<div class="row-actions"><button class="btn">Save banner</button></div></form></section>';

    $q = clean($_GET['q'] ?? '', 60);
    $onlyChanged = !empty($_GET['changed']);
    $over = texts();
    echo '<section class="card"><h2>Website text</h2><p class="muted">Every heading, button and label of the site in English, Swedish and German. Change a field and click Save; empty fields keep the original. Longer destination-page paragraphs are not listed here.</p>';
    echo '<form class="filters" method="get"><input type="hidden" name="p" value="texts"><input name="q" value="' . h($q) . '" placeholder="Search text, e.g. airport or Book">';
    echo '<label class="check"><input type="checkbox" name="changed" value="1"' . ($onlyChanged ? ' checked' : '') . '> Only changed</label><button class="btn btn--sm">Search</button></form>';
    $shown = 0;
    foreach ($defaults as $key => $d) {
        $cur = $over[$key] ?? [];
        if ($onlyChanged && !$cur) continue;
        if ($q !== '' && stripos($key . ' ' . implode(' ', $d) . ' ' . implode(' ', $cur), $q) === false) continue;
        if (++$shown > 60) { echo '<p class="muted">More results… narrow your search.</p>'; break; }
        echo '<form method="post" class="textrow' . ($cur ? ' changed' : '') . '">' . csrf_field() . '<input type="hidden" name="key" value="' . h($key) . '"><input type="hidden" name="action" value="save">';
        echo '<div class="key"><code>' . h($key) . '</code>' . ($cur ? ' <span class="tag">changed</span>' : '') . '</div>';
        foreach (['en' => 'EN', 'sv' => 'SV', 'de' => 'DE'] as $l => $tag) {
            $val = $cur[$l] ?? ($d[$l] ?? '');
            $long = mb_strlen($val) > 70;
            echo '<label><span>' . $tag . '</span>' . ($long ? '<textarea name="' . $l . '" rows="2" maxlength="600">' . h($val) . '</textarea>' : '<input name="' . $l . '" value="' . h($val) . '" maxlength="600">') . '</label>';
        }
        echo '<div class="row-actions"><button class="btn btn--sm">Save</button>';
        if ($cur) echo '<button class="btn btn--sm btn--ghost" name="action" value="reset" data-confirm="Go back to the original text?">Reset</button>';
        echo '</div></form>';
    }
    if (!$shown) echo '<p class="empty">Nothing matches.</p>';
    echo '</section>';
    layout_end();
    break;

// ======================================================= business settings
case 'settings':
    if (!can('manage')) deny();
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
    layout_start('Business settings', 'settings');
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
    break;

// ======================================================= users
case 'users':
    if (!can('users')) deny();
    if ($method === 'POST') {
        $act = post('action', 20);
        $id = post('id', 20);
        if ($act === 'add') {
            $username = post('username', 40);
            $pw = (string)($_POST['password'] ?? '');
            $role = array_key_exists(post('role', 20), ROLES) ? post('role', 20) : 'editor';
            $err = !preg_match('/^[A-Za-z0-9._-]{3,40}$/', $username) ? 'Username: 3–40 letters, numbers, dot, dash or underscore.'
                : (find_user_by_name($username) ? 'That username is taken.' : password_problem($pw, $username));
            if ($err) { flash($err, 'err'); go('users'); }
            store_update('users.json', function (array $all) use ($username, $pw, $role) {
                $all[] = ['id' => new_id(), 'username' => $username, 'name' => post('name', 60), 'role' => $role,
                          'hash' => hash_password($pw), 'created' => now_iso(), 'sessionEpoch' => 0];
                return $all;
            });
            audit('user-add', "$username ($role)");
            flash("User $username created. Ask them to turn on two-factor login.");
            go('users');
        }
        $target = find_user($id);
        if (!$target) go('users');
        $supers = array_filter(users(), fn($u) => $u['role'] === 'superadmin' && empty($u['disabled']));
        $lastSuper = $target['role'] === 'superadmin' && count($supers) <= 1;
        if ($lastSuper && in_array($act, ['delete', 'disable', 'role'], true) && !($act === 'role' && post('role', 20) === 'superadmin')) {
            flash('You cannot remove or demote the last superadmin.', 'err');
            go('users');
        }
        if ($act === 'password') {
            $pw = (string)($_POST['password'] ?? '');
            if ($err = password_problem($pw, $target['username'])) { flash($err, 'err'); go('users'); }
            update_user($id, fn($u) => ['hash' => hash_password($pw), 'sessionEpoch' => ($u['sessionEpoch'] ?? 0) + 1] + $u);
        } elseif ($act === 'role') {
            $role = array_key_exists(post('role', 20), ROLES) ? post('role', 20) : $target['role'];
            update_user($id, fn($u) => ['role' => $role] + $u);
        } elseif ($act === 'disable') {
            update_user($id, fn($u) => ['disabled' => empty($u['disabled']), 'sessionEpoch' => ($u['sessionEpoch'] ?? 0) + 1] + $u);
        } elseif ($act === 'reset2fa') {
            update_user($id, function ($u) { unset($u['totpSecret'], $u['totpLastStep']); return $u; });
        } elseif ($act === 'delete') {
            if ($id === $me['id']) { flash('You cannot delete yourself.', 'err'); go('users'); }
            store_update('users.json', fn(array $all) => array_values(array_filter($all, fn($u) => $u['id'] !== $id)));
        }
        audit('user-' . $act, $target['username']);
        flash('User updated.');
        go('users');
    }
    layout_start('Users', 'users');
    echo '<section class="card"><h2>Team</h2><p class="muted"><b>Superadmin</b>: everything. <b>Admin</b>: bookings, prices, coupons, text, settings. <b>Editor</b>: site text and banner only.</p>';
    echo '<div class="tablewrap"><table><thead><tr><th>User</th><th>Role</th><th>2FA</th><th>Last login</th><th></th></tr></thead><tbody>';
    foreach (users() as $u) {
        echo '<tr' . (!empty($u['disabled']) ? ' class="off"' : '') . '><td><b>' . h($u['username']) . '</b>' . ($u['name'] ? '<br><small class="muted">' . h($u['name']) . '</small>' : '') . (!empty($u['disabled']) ? ' <span class="tag">disabled</span>' : '') . '</td>';
        echo '<td><form method="post" class="inline tight">' . csrf_field() . '<input type="hidden" name="id" value="' . h($u['id']) . '"><input type="hidden" name="action" value="role"><select name="role" aria-label="Role">';
        foreach (ROLES as $k => $v) echo '<option value="' . $k . '"' . ($u['role'] === $k ? ' selected' : '') . '>' . $v . '</option>';
        echo '</select><button class="btn btn--sm btn--ghost">Set</button></form></td>';
        echo '<td>' . (!empty($u['totpSecret']) ? 'On' : '<span class="warn">Off</span>') . '</td><td>' . (!empty($u['lastLogin']) ? h(local_time($u['lastLogin'])) : '–') . '</td><td class="actions">';
        echo '<form method="post" class="inline tight">' . csrf_field() . '<input type="hidden" name="id" value="' . h($u['id']) . '"><input type="hidden" name="action" value="password"><input type="password" name="password" placeholder="New password" minlength="12" autocomplete="new-password" aria-label="New password"><button class="btn btn--sm btn--ghost">Set password</button></form>';
        if ($u['id'] !== $me['id']) {
            echo action_btn('users', $u['id'], 'disable', !empty($u['disabled']) ? 'Enable' : 'Disable');
            if (!empty($u['totpSecret'])) echo action_btn('users', $u['id'], 'reset2fa', 'Reset 2FA', 'Turn off two-factor login for this user?');
            echo action_btn('users', $u['id'], 'delete', 'Delete', 'Delete this user?');
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div></section>';
    echo '<section class="card"><h2>Add user</h2><form method="post" class="grid">' . csrf_field() . '<input type="hidden" name="action" value="add">';
    echo '<label>Name<input name="name" maxlength="60"></label><label>Username<input name="username" required pattern="[A-Za-z0-9._\-]{3,40}" autocomplete="off"></label>';
    echo '<label>Password (12+ characters)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>';
    echo '<label>Role<select name="role">';
    foreach (ROLES as $k => $v) echo '<option value="' . $k . '"' . ($k === 'admin' ? ' selected' : '') . '>' . $v . '</option>';
    echo '</select></label><div class="row-actions full"><button class="btn">Add user</button></div></form></section>';
    layout_end();
    break;

// ======================================================= activity log
case 'log':
    if (!can('security')) deny();
    layout_start('Activity log', 'log');
    echo '<p class="muted">The last 200 admin actions, newest first.</p><div class="tablewrap"><table><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead><tbody>';
    foreach (audit_tail() as $l) {
        echo '<tr' . ($l['action'] === 'login-failed' ? ' class="bad"' : '') . '><td>' . h(local_time($l['t'])) . '</td><td>' . h($l['user']) . '</td><td>' . h($l['action']) . '</td><td>' . h($l['detail']) . '</td><td>' . h($l['ip']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
    layout_end();
    break;

// ======================================================= my account
case 'account':
    if ($method === 'POST') {
        $act = post('action', 20);
        if ($act === 'password') {
            $pw = (string)($_POST['password'] ?? '');
            if (!password_verify((string)($_POST['current'] ?? ''), $me['hash'])) { flash('Your current password is wrong.', 'err'); go('account'); }
            if ($pw !== ($_POST['password2'] ?? '')) { flash('The two new passwords are different.', 'err'); go('account'); }
            if ($err = password_problem($pw, $me['username'])) { flash($err, 'err'); go('account'); }
            $epoch = ($me['sessionEpoch'] ?? 0) + 1;
            update_user($me['id'], fn($u) => ['hash' => hash_password($pw), 'sessionEpoch' => $epoch] + $u);
            $_SESSION['epoch'] = $epoch; // keep this session, end all others
            session_regenerate_id(true);
            audit('password-change');
            flash('Password changed. Other devices were logged out.');
            go('account');
        }
        if ($act === '2fa-start') {
            $_SESSION['totp_pending'] = totp_new_secret();
            go('account');
        }
        if ($act === '2fa-confirm') {
            $secret = $_SESSION['totp_pending'] ?? '';
            if ($secret && totp_verify(['id' => $me['id'], 'totpSecret' => $secret], post('code', 10))) {
                update_user($me['id'], fn($u) => ['totpSecret' => $secret] + $u);
                unset($_SESSION['totp_pending']);
                audit('2fa-on');
                flash('Two-factor login is on. You need a code from your app at every login.');
            } else {
                flash('That code did not match. Check the key and your phone clock, then try again.', 'err');
            }
            go('account');
        }
        if ($act === '2fa-off') {
            if (!password_verify((string)($_POST['current'] ?? ''), $me['hash'])) { flash('Your password is wrong.', 'err'); go('account'); }
            update_user($me['id'], function ($u) { unset($u['totpSecret'], $u['totpLastStep']); return $u; });
            audit('2fa-off');
            flash('Two-factor login is off.', 'warn');
            go('account');
        }
        go('account');
    }
    layout_start('My account & 2FA', 'account');
    echo '<section class="card"><h2>Two-factor login</h2>';
    if (!empty($me['totpSecret'])) {
        echo '<p>✅ On. You sign in with your password and a 6-digit code from your authenticator app.</p>';
        echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="2fa-off"><label>Password to turn it off<input type="password" name="current" required autocomplete="current-password"></label><button class="btn btn--ghost" data-confirm="Turn off two-factor login?">Turn off</button></form>';
    } elseif (!empty($_SESSION['totp_pending'])) {
        $secret = $_SESSION['totp_pending'];
        echo '<ol><li>Open Google Authenticator, Microsoft Authenticator or 1Password on your phone.</li>';
        echo '<li>Add an account → <b>Enter a setup key</b>. Name: <b>Aurora Taxi</b>. Key:<div class="secret">' . h(trim(chunk_split($secret, 4, ' '))) . '</div>Type: time-based.</li>';
        echo '<li>Type the 6-digit code the app shows:</li></ol>';
        echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="2fa-confirm"><label>Code<input name="code" required inputmode="numeric" pattern="[0-9 ]{6,7}" autocomplete="one-time-code"></label><button class="btn">Turn on</button></form>';
    } else {
        echo '<p>Off. With full access, this account is what an attacker would go after. Two-factor login stops someone who learns your password.</p>';
        echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="2fa-start"><button class="btn">Set up two-factor login</button></form>';
    }
    echo '</section><section class="card"><h2>Change password</h2><form method="post" class="grid">' . csrf_field() . '<input type="hidden" name="action" value="password">';
    echo '<label>Current password<input type="password" name="current" required autocomplete="current-password"></label>';
    echo '<label>New password (12+ characters)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>';
    echo '<label>Repeat new password<input type="password" name="password2" required minlength="12" autocomplete="new-password"></label>';
    echo '<div class="row-actions full"><button class="btn">Change password</button></div></form></section>';
    layout_end();
    break;
}

// ---------------------------------------------------------------- shared pieces

function action_btn(string $page, string $id, string $action, string $label, string $confirm = ''): string
{
    return '<form method="post" action="?p=' . h($page) . '" class="inline tight">' . csrf_field()
        . '<input type="hidden" name="id" value="' . h($id) . '"><input type="hidden" name="action" value="' . h($action) . '">'
        . '<button class="btn btn--sm ' . ($action === 'delete' ? 'btn--danger' : 'btn--ghost') . '"' . ($confirm ? ' data-confirm="' . h($confirm) . '"' : '') . '>' . h($label) . '</button></form>';
}

function bookings_table(array $list, bool $full): void
{
    if (!$list) { echo '<p class="empty">No booking requests yet.</p>'; return; }
    $labels = ['new' => 'New', 'confirmed' => 'Confirmed', 'done' => 'Done', 'cancelled' => 'Cancelled'];
    echo '<div class="bookings">';
    foreach ($list as $b) {
        $wa = 'https://wa.me/' . preg_replace('/\D/', '', $b['phone']);
        echo '<article class="bk bk--' . h($b['status']) . '"><header><span class="badge">' . h($labels[$b['status']] ?? $b['status']) . '</span>';
        echo '<time>' . h(local_time($b['created'])) . '</time></header>';
        echo '<p class="route"><b>' . h($b['from']) . '</b> → <b>' . h($b['to']) . '</b></p>';
        echo '<p>' . h($b['when']) . ' · ' . (int)$b['pax'] . ' pax · ' . (int)$b['bags'] . ' bags' . ($b['ref'] ? ' · ' . h($b['ref']) : '') . '</p>';
        if ($b['extras']) echo '<p class="muted">Extras: ' . h(implode(', ', $b['extras'])) . '</p>';
        if ($b['price'] || $b['coupon']) echo '<p>' . h($b['price']) . ($b['coupon'] ? ' <span class="tag">coupon ' . h($b['coupon']) . '</span>' : '') . '</p>';
        if ($b['note']) echo '<blockquote>' . h($b['note']) . '</blockquote>';
        echo '<p class="who">' . h($b['name']) . ' · <a href="tel:' . h(preg_replace('/[^\d+]/', '', $b['phone'])) . '">' . h($b['phone']) . '</a> · <a href="' . h($wa) . '" target="_blank" rel="noopener">WhatsApp</a></p>';
        if ($full) {
            echo '<div class="actions">';
            foreach (['confirmed' => 'Confirm', 'done' => 'Done', 'cancelled' => 'Cancel', 'new' => 'Mark new'] as $s => $l) {
                if ($s !== $b['status']) echo action_btn('bookings', $b['id'], $s, $l);
            }
            echo action_btn('bookings', $b['id'], 'delete', 'Delete', 'Delete this booking request?') . '</div>';
            echo '<form method="post" action="?p=bookings" class="inline note">' . csrf_field() . '<input type="hidden" name="id" value="' . h($b['id']) . '"><input type="hidden" name="action" value="note"><input name="adminNote" value="' . h($b['adminNote']) . '" placeholder="Internal note (driver, agreed price…)" maxlength="400" aria-label="Internal note"><button class="btn btn--sm btn--ghost">Save note</button></form>';
        } elseif ($b['adminNote']) {
            echo '<p class="muted">Note: ' . h($b['adminNote']) . '</p>';
        }
        echo '</article>';
    }
    echo '</div>';
}
