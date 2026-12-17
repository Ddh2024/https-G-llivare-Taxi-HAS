<?php
// First-run setup, login, two-factor step and logout. Ends the request unless a user is fully logged in.
declare(strict_types=1);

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

