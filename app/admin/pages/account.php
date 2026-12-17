<?php
// Admin page: account. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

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
layout_start('My account', 'account', 'Password and two-factor login for ' . ($me['name'] ?: $me['username']) . '.');
echo '<section class="card"><h2>Two-factor login</h2>';
if (!empty($me['totpSecret'])) {
    echo '<p><span class="pill pill--confirmed">On</span> You sign in with your password and a 6-digit code from your authenticator app.</p>';
    echo '<form method="post" class="inline">' . csrf_field() . '<input type="hidden" name="action" value="2fa-off"><label>Password to turn it off<input type="password" name="current" required autocomplete="current-password"></label><button class="btn btn--ghost" data-confirm="Turn off two-factor login?">Turn off</button></form>';
} elseif (!empty($_SESSION['totp_pending'])) {
    $secret = $_SESSION['totp_pending'];
    echo '<ol class="steps-list"><li>Open Google Authenticator, Microsoft Authenticator or 1Password on your phone.</li>';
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
