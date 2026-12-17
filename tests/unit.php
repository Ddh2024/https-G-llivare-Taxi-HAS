<?php
// Unit tests for app/lib (no dependencies). Run: php tests/unit.php
declare(strict_types=1);

$dir = sys_get_temp_dir() . '/aurora-test-' . bin2hex(random_bytes(4));
putenv("AURORA_DATA_DIR=$dir");
require __DIR__ . '/../app/lib/auth.php';

$fails = 0;
function check(string $name, bool $ok): void
{
    global $fails;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) $fails++;
}

echo "core\n";
check('clean strips control chars and limits length', clean("a\x00b\x07  c", 3) === 'ab ');
check('clean handles non-scalars', clean(['x']) === '');
check('h escapes quotes', h('"<x>\'') === '&quot;&lt;x&gt;&#039;');
check('data dir is created with a deny .htaccess', data_dir() === $dir && is_file("$dir/.htaccess"));
check('data_path rejects traversal', (function () { try { data_path('../x.json'); return false; } catch (InvalidArgumentException) { return true; } })());

store_write('t.json', ['a' => 1]);
store_update('t.json', fn($v) => $v + ['b' => 2]);
check('store_update reads, merges and writes', store_read('t.json') === ['a' => 1, 'b' => 2]);
check('no temp files left behind', glob("$dir/*.tmp") === []);
check('store_read default for missing file', store_read('missing.json', ['d']) === ['d']);

echo "coupons\n";
$today = local_today();
store_write('coupons.json', [
    ['id' => '1', 'code' => 'TEN', 'type' => 'percent', 'value' => 10, 'active' => true, 'uses' => 0, 'maxUses' => 0, 'minFare' => 0, 'validFrom' => '', 'validTo' => ''],
    ['id' => '2', 'code' => 'OFF', 'type' => 'fixed', 'value' => 50, 'active' => false, 'uses' => 0],
    ['id' => '3', 'code' => 'OLD', 'type' => 'fixed', 'value' => 50, 'active' => true, 'uses' => 0, 'validTo' => '2000-01-01'],
    ['id' => '4', 'code' => 'ONCE', 'type' => 'fixed', 'value' => 50, 'active' => true, 'uses' => 1, 'maxUses' => 1],
    ['id' => '5', 'code' => 'MIN', 'type' => 'fixed', 'value' => 50, 'active' => true, 'uses' => 0, 'minFare' => 500],
    ['id' => '6', 'code' => 'SOON', 'type' => 'fixed', 'value' => 50, 'active' => true, 'uses' => 0, 'validFrom' => '2999-01-01'],
    ['id' => '7', 'code' => 'TODAY', 'type' => 'fixed', 'value' => 50, 'active' => true, 'uses' => 0, 'validFrom' => $today, 'validTo' => $today],
]);
check('valid code, case-insensitive', coupon_check('ten')[0]['id'] === '1');
check('inactive code is invalid', coupon_check('OFF')[1] === 'invalid');
check('expired code', coupon_check('OLD')[1] === 'expired');
check('used-up code', coupon_check('ONCE')[1] === 'used');
check('below minimum returns the minimum', coupon_check('MIN', 300) === [null, 'minimum', 500.0]);
check('above minimum is fine', coupon_check('MIN', 600)[0]['id'] === '5');
check('not started yet', coupon_check('SOON')[1] === 'invalid');
check('valid on its first and last day (local time)', coupon_check('TODAY')[0]['id'] === '7');
check('unknown code', coupon_check('NOPE')[1] === 'invalid');

echo "auth\n";
check('RFC 6238 test vector (T=59)', totp_code(base32_encode('12345678901234567890'), 1) === '287082');
check('RFC 6238 test vector (T=1111111109)', totp_code(base32_encode('12345678901234567890'), 37037036) === '081804');
$s = totp_new_secret();
check('base32 round trip', base32_encode(base32_decode($s)) === $s);
check('short password rejected', password_problem('short') !== null);
check('password containing username rejected', password_problem('owner-is-strong-1', 'owner') !== null);
check('repetitive password rejected', password_problem('aaaaaaaaaaaaaaaa') !== null);
check('good password accepted', password_problem('Kiruna-Aurora-2027!', 'owner') === null);
check('hash verifies', password_verify('Kiruna-Aurora-2027!', hash_password('Kiruna-Aurora-2027!')));

store_write('users.json', [['id' => 'u1', 'username' => 'a', 'totpSecret' => $s]]);
$code = totp_code($s, intdiv(time(), 30));
check('TOTP accepts the current code', totp_verify(find_user('u1'), $code));
check('TOTP rejects reuse of the same code', !totp_verify(find_user('u1'), $code));
check('TOTP rejects a wrong code', !totp_verify(find_user('u1'), '000000') || $code === '000000');

echo "bookings\n";
store_write('settings.json', ['retentionDays' => 30]);
store_write('bookings.json', [['id' => 'new', 'created' => now_iso()], ['id' => 'old', 'created' => '2000-01-01T00:00:00Z']]);
purge_old_bookings();
check('old requests are purged, new ones kept', array_column(store_read('bookings.json'), 'id') === ['new']);

array_map('unlink', array_filter(glob("$dir/{,.}*", GLOB_BRACE) ?: [], 'is_file'));
@rmdir($dir);
echo $fails ? "\n$fails failed\n" : "\nall passed\n";
exit($fails ? 1 : 0);
