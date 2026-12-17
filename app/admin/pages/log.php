<?php
// Admin page: log. Included by admin/index.php after the permission check; $me and $method are in scope.
declare(strict_types=1);

layout_start('Activity log', 'log', 'The last 200 admin actions, newest first.');
echo '<div class="tablewrap"><table><thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead><tbody>';
foreach (audit_tail() as $l) {
    echo '<tr' . ($l['action'] === 'login-failed' ? ' class="bad"' : '') . '><td>' . h(local_time($l['t'])) . '</td><td>' . h($l['user']) . '</td><td>' . h($l['action']) . '</td><td>' . h($l['detail']) . '</td><td>' . h($l['ip']) . '</td></tr>';
}
echo '</tbody></table></div>';
layout_end();
