<?php
// Shared code for the public API and the admin dashboard.
// Data lives as JSON files outside the web root when possible: in an "aurora-taxi-data"
// folder next to the site folder (e.g. domains/example.com/aurora-taxi-data on Hostinger).
// If that folder can't be created, it falls back to app/data, which app/data/.htaccess blocks.
// Set the AURORA_DATA_DIR environment variable to choose another folder.
declare(strict_types=1);

const AURORA_ROOT = __DIR__ . '/../..';
const LANGS = ['en', 'sv', 'de'];
const BUSINESS_TZ = 'Europe/Stockholm'; // coupon dates and "today" follow local time in Kiruna

function data_dir(): string
{
    static $dir = null;
    if ($dir !== null) return $dir;
    $env = getenv('AURORA_DATA_DIR');
    $outside = dirname((string)realpath(AURORA_ROOT)) . '/aurora-taxi-data';
    foreach ($env ? [$env] : [$outside, __DIR__ . '/../data'] as $d) {
        if ((is_dir($d) || @mkdir($d, 0700, true)) && is_writable($d)) {
            $d = rtrim($d, '/');
            // Belt and braces: if the folder ever ends up inside a web root, the web server still refuses it.
            if (!is_file("$d/.htaccess")) @file_put_contents("$d/.htaccess", "Require all denied\n");
            if (!is_file("$d/index.html")) @file_put_contents("$d/index.html", '');
            return $dir = $d;
        }
    }
    throw new RuntimeException('No writable data folder');
}

function data_path(string $name): string
{
    if (!preg_match('/^[a-z0-9_-]+\.(json|jsonl|txt)$/', $name)) {
        throw new InvalidArgumentException('Bad data file name');
    }
    return data_dir() . '/' . $name;
}

/** Reads a JSON data file, returning $default when it does not exist yet. */
function store_read(string $name, array $default = []): array
{
    $path = data_path($name);
    if (!is_file($path)) return $default;
    $fh = fopen($path, 'rb');
    if (!$fh) return $default;
    flock($fh, LOCK_SH);
    $raw = stream_get_contents($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    $val = json_decode((string)$raw, true);
    return is_array($val) ? $val : $default;
}

/**
 * Read-modify-write under an exclusive lock, then an atomic replace.
 * $fn receives the current value and returns the new one.
 */
function store_update(string $name, callable $fn, array $default = []): array
{
    $path = data_path($name);
    $lock = fopen($path . '.lock', 'c');
    if (!$lock) throw new RuntimeException('Cannot lock data file');
    flock($lock, LOCK_EX);
    try {
        $cur = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
        $new = $fn(is_array($cur) ? $cur : $default);
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        $json = json_encode($new, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (file_put_contents($tmp, $json) === false) throw new RuntimeException('Cannot write data file');
        @chmod($tmp, 0600);
        rename($tmp, $path);
        return $new;
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function store_write(string $name, array $value): void
{
    store_update($name, fn() => $value);
}

function defaults(string $name): array
{
    $path = __DIR__ . '/../defaults/' . basename($name);
    $val = is_file($path) ? json_decode((string)file_get_contents($path), true) : null;
    return is_array($val) ? $val : [];
}

/** Trims, strips control characters and limits length. */
function clean(mixed $v, int $max = 200): string
{
    $s = is_scalar($v) ? (string)$v : '';
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';
    $s = trim(preg_replace('/[ \t]+/u', ' ', $s) ?? '');
    return mb_substr($s, 0, $max);
}

function h(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now_iso(): string
{
    return gmdate('Y-m-d\TH:i:s\Z');
}

function local_today(): string
{
    return (new DateTimeImmutable('now', new DateTimeZone(BUSINESS_TZ)))->format('Y-m-d');
}

function new_id(): string
{
    return bin2hex(random_bytes(6));
}

function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/**
 * Simple fixed-window rate limit. Returns false when $bucket has exceeded
 * $max hits in $window seconds. IPs are stored hashed.
 */
function rate_limit(string $bucket, int $max, int $window): bool
{
    $key = hash('sha256', $bucket . '|' . client_ip());
    $ok = true;
    store_update('ratelimit.json', function (array $all) use ($key, $max, $window, &$ok) {
        $t = time();
        foreach ($all as $k => $e) {
            if ($e['until'] < $t) unset($all[$k]);
        }
        $e = $all[$key] ?? ['n' => 0, 'until' => $t + $window];
        $e['n']++;
        $all[$key] = $e;
        $ok = $e['n'] <= $max;
        return $all;
    });
    return $ok;
}

// ---------------------------------------------------------------- site settings

function default_settings(): array
{
    return [
        'business' => [
            'name' => 'Aurora Taxi Kiruna',
            'phoneDisplay' => '+46 73 672 65 63',
            'phoneE164' => '+46736726563',
            'whatsapp' => '46736726563',
            'email' => 'booking@aurorataxi.se',
            'address' => 'Kyrkogatan 21a, 981 42 Kiruna, Sweden',
        ],
        'tariff' => ['enabled' => false, 'start' => 0, 'perKm' => 0, 'minimum' => 0],
        'banner' => ['active' => false, 'style' => 'info', 'en' => '', 'sv' => '', 'de' => ''],
        'saveBookings' => true,
        'retentionDays' => 90,
        'couponsEnabled' => true,
    ];
}

function settings(): array
{
    $s = store_read('settings.json');
    $d = default_settings();
    foreach ($d as $k => $v) {
        if (!array_key_exists($k, $s)) $s[$k] = $v;
        elseif (is_array($v) && is_array($s[$k])) $s[$k] += $v;
    }
    return $s;
}

function fares(): array
{
    return store_read('fares.json');
}

function places(): array
{
    return defaults('places.json');
}

function place_name(string $id): string
{
    foreach (places() as $p) {
        if ($p['id'] === $id) return $p['name'];
    }
    return $id;
}

function texts(): array
{
    return store_read('texts.json');
}

function coupons(): array
{
    return store_read('coupons.json');
}

/**
 * Checks a coupon code. Returns [coupon, null] when usable, or [null, reason]
 * ([null, 'minimum', minFare] when the price is too low).
 */
function coupon_check(string $code, ?float $price = null): array
{
    $code = strtoupper(clean($code, 32));
    if ($code === '' || !settings()['couponsEnabled']) return [null, 'invalid'];
    foreach (coupons() as $c) {
        if (strcasecmp($c['code'], $code) !== 0) continue;
        if (empty($c['active'])) return [null, 'invalid'];
        $today = local_today();
        if (!empty($c['validFrom']) && $today < $c['validFrom']) return [null, 'invalid'];
        if (!empty($c['validTo']) && $today > $c['validTo']) return [null, 'expired'];
        if (!empty($c['maxUses']) && ($c['uses'] ?? 0) >= $c['maxUses']) return [null, 'used'];
        if ($price !== null && !empty($c['minFare']) && $price < $c['minFare']) return [null, 'minimum', (float)$c['minFare']];
        return [$c, null];
    }
    return [null, 'invalid'];
}

function coupon_public(array $c): array
{
    return [
        'code' => $c['code'],
        'type' => $c['type'],
        'value' => (float)$c['value'],
        'minFare' => (float)($c['minFare'] ?? 0),
    ];
}

/** Deletes booking requests older than the retention period. */
function purge_old_bookings(): void
{
    $days = max(1, (int)settings()['retentionDays']);
    $cut = gmdate('Y-m-d\TH:i:s\Z', time() - $days * 86400);
    $all = store_read('bookings.json');
    if (!$all || min(array_column($all, 'created')) >= $cut) return; // nothing to delete, skip the write
    store_update('bookings.json', fn(array $all) => array_values(array_filter($all, fn($b) => ($b['created'] ?? '') >= $cut)));
}

function json_out(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function read_json_body(int $maxBytes = 8192): array
{
    $raw = file_get_contents('php://input', false, null, 0, $maxBytes + 1);
    if ($raw === false || strlen($raw) > $maxBytes) json_out(['ok' => false, 'error' => 'too_large'], 413);
    $val = json_decode($raw, true);
    return is_array($val) ? $val : [];
}

/** Rejects cross-site POSTs to the public API. */
function require_same_origin(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . $host, PHP_URL_HOST)) {
        json_out(['ok' => false, 'error' => 'origin'], 403);
    }
}
