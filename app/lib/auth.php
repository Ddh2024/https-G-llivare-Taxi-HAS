<?php
// Admin accounts, sessions, CSRF, login throttling, TOTP two-factor and the audit log.
declare(strict_types=1);
require_once __DIR__ . '/core.php';

const ROLES = [
    'superadmin' => 'Superadmin',  // everything, including users and security
    'admin' => 'Admin',            // everything except managing users
    'editor' => 'Editor',          // texts and banner only
];
const IDLE_TIMEOUT = 1800;        // 30 minutes without activity
const ABSOLUTE_TIMEOUT = 43200;   // 12 hours after login
const MAX_FAILS = 5;              // failed logins before lockout
const LOCKOUT = 900;              // lockout length in seconds

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function session_boot(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = is_https();
    session_name($secure ? '__Host-aurora_admin' : 'aurora_admin');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secure, 'httponly' => true, 'samesite' => 'Strict']);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.gc_maxlifetime', (string)(IDLE_TIMEOUT + 300)); // the default 24 min would end sessions early
    ini_set('session.use_only_cookies', '1');
    session_start();
}

function users(): array
{
    return store_read('users.json');
}

function find_user(string $id): ?array
{
    foreach (users() as $u) if ($u['id'] === $id) return $u;
    return null;
}

function find_user_by_name(string $username): ?array
{
    foreach (users() as $u) if (strcasecmp($u['username'], $username) === 0) return $u;
    return null;
}

function hash_password(string $pw): string
{
    return password_hash($pw, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
}

/** Returns an error message, or null when the password is strong enough. */
function password_problem(string $pw, string $username = ''): ?string
{
    if (mb_strlen($pw) < 12) return 'Use at least 12 characters.';
    if (mb_strlen($pw) > 200) return 'That password is too long.';
    if ($username !== '' && stripos($pw, $username) !== false) return 'The password must not contain the username.';
    if (count(array_unique(mb_str_split($pw))) < 5) return 'Use more different characters.';
    return null;
}

function audit(string $action, string $detail = ''): void
{
    $u = current_user();
    $line = json_encode([
        't' => now_iso(),
        'user' => $u['username'] ?? '-',
        'ip' => client_ip(),
        'action' => $action,
        'detail' => mb_substr($detail, 0, 300),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $path = data_path('audit.jsonl');
    if (is_file($path) && filesize($path) > 2_000_000) @rename($path, $path . '.1'); // keep about two files' worth
    file_put_contents($path, $line . "\n", FILE_APPEND | LOCK_EX);
}

function audit_tail(int $n = 200): array
{
    $path = data_path('audit.jsonl');
    if (!is_file($path)) return [];
    $lines = array_slice(file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], -$n);
    return array_reverse(array_values(array_filter(array_map(fn($l) => json_decode($l, true), $lines))));
}

// ---------------------------------------------------------------- session user

function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    session_boot();
    $id = $_SESSION['uid'] ?? null;
    if (!$id || empty($_SESSION['mfa_ok'])) return $cache = null;
    $t = time();
    if ($t - ($_SESSION['last'] ?? 0) > IDLE_TIMEOUT || $t - ($_SESSION['born'] ?? 0) > ABSOLUTE_TIMEOUT) {
        logout();
        return $cache = null;
    }
    $u = find_user($id);
    // A password change or disable ends every other session of that user.
    if (!$u || !empty($u['disabled']) || ($u['sessionEpoch'] ?? 0) !== ($_SESSION['epoch'] ?? -1)) {
        logout();
        return $cache = null;
    }
    $_SESSION['last'] = $t;
    return $cache = $u;
}

function can(string $perm): bool
{
    $role = current_user()['role'] ?? '';
    return match ($perm) {
        'users', 'security' => $role === 'superadmin',
        'texts' => in_array($role, ['superadmin', 'admin', 'editor'], true),
        default => in_array($role, ['superadmin', 'admin'], true),
    };
}

function logout(): void
{
    session_boot();
    $_SESSION = [];
    session_regenerate_id(true);
}

function csrf_token(): string
{
    session_boot();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_ok(): bool
{
    return hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''));
}

// ---------------------------------------------------------------- login throttling

function throttle_key(string $username): string
{
    return hash('sha256', strtolower($username) . '|' . client_ip());
}

function login_locked(string $username): int
{
    $all = store_read('logins.json');
    $e = $all[throttle_key($username)] ?? null;
    return ($e && ($e['lockedUntil'] ?? 0) > time()) ? $e['lockedUntil'] - time() : 0;
}

function login_failed(string $username): void
{
    $k = throttle_key($username);
    store_update('logins.json', function (array $all) use ($k) {
        $t = time();
        foreach ($all as $key => $e) if (($e['lockedUntil'] ?? 0) < $t && ($e['first'] ?? 0) < $t - LOCKOUT) unset($all[$key]);
        $e = $all[$k] ?? ['n' => 0, 'first' => $t, 'lockedUntil' => 0];
        $e['n']++;
        if ($e['n'] >= MAX_FAILS) { $e['lockedUntil'] = $t + LOCKOUT; $e['n'] = 0; $e['first'] = $t; }
        $all[$k] = $e;
        return $all;
    });
}

function login_succeeded(string $username): void
{
    $k = throttle_key($username);
    store_update('logins.json', function (array $all) use ($k) { unset($all[$k]); return $all; });
}

/** Starts a session for $u. Two-factor users still need verify_totp_step(). */
function start_session(array $u): void
{
    session_boot();
    session_regenerate_id(true);
    $_SESSION = [
        'uid' => $u['id'],
        'epoch' => $u['sessionEpoch'] ?? 0,
        'mfa_ok' => empty($u['totpSecret']),
        'born' => time(),
        'last' => time(),
        'csrf' => bin2hex(random_bytes(32)),
    ];
}

function update_user(string $id, callable $fn): void
{
    store_update('users.json', function (array $all) use ($id, $fn) {
        foreach ($all as &$u) if ($u['id'] === $id) $u = $fn($u);
        return $all;
    });
}

// ---------------------------------------------------------------- TOTP (RFC 6238)

function base32_encode(string $bin): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split($bin) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
    $out = '';
    foreach (str_split($bits, 5) as $chunk) $out .= $alpha[bindec(str_pad($chunk, 5, '0'))];
    return $out;
}

function base32_decode(string $b32): string
{
    $alpha = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $bits = '';
    foreach (str_split(strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32))) as $c) {
        $bits .= str_pad(decbin(strpos($alpha, $c)), 5, '0', STR_PAD_LEFT);
    }
    $out = '';
    foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
    return $out;
}

function totp_new_secret(): string
{
    return base32_encode(random_bytes(20));
}

function totp_code(string $secret, int $step): string
{
    $hash = hash_hmac('sha1', pack('J', $step), base32_decode($secret), true);
    $o = ord($hash[19]) & 0xf;
    $n = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
    return str_pad((string)($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Accepts the current code and one step either side for clock drift; blocks reuse. */
function totp_verify(array $u, string $code): bool
{
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6 || empty($u['totpSecret'])) return false;
    $now = intdiv(time(), 30);
    foreach ([-1, 0, 1] as $d) {
        $step = $now + $d;
        if ($step > ($u['totpLastStep'] ?? 0) && hash_equals(totp_code($u['totpSecret'], $step), $code)) {
            update_user($u['id'], fn($x) => ['totpLastStep' => $step] + $x);
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------- first-run setup

/** Path of the one-time setup code, created when no admin account exists yet. */
function setup_token(): string
{
    $path = data_path('setup-token.txt');
    if (!is_file($path)) {
        file_put_contents($path, strtoupper(bin2hex(random_bytes(8))) . "\n");
        @chmod($path, 0600);
    }
    return trim((string)file_get_contents($path));
}
