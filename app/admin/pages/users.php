<?php
// Admin page: users. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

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
layout_start('Users', 'users', 'Who can log in, and what they can change.');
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
        echo action_btn('users', $u['id'], 'disable', !empty($u['disabled']) ? 'Enable' : 'Disable', '', $u['username']);
        if (!empty($u['totpSecret'])) echo action_btn('users', $u['id'], 'reset2fa', 'Reset 2FA', 'Turn off two-factor login for this user?', $u['username']);
        echo action_btn('users', $u['id'], 'delete', 'Delete', 'Delete this user?', $u['username']);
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
