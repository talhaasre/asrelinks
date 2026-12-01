<?php
// admin/users.php
// Super-admin: everyone who has an account, with block, confirm email,
// make admin and delete.
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_admin();
$pdo = db();
$TU = t('users');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string) ($_POST['op'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM $TU WHERE id = ?");
    $stmt->execute([(int) ($_POST['user'] ?? 0)]);
    $user = $stmt->fetch();
    $back = 'users.php' . (isset($_GET['q']) ? '?q=' . rawurlencode((string) $_GET['q']) : '');

    if (!$user) {
        redirect($back);
    }
    if ((int) $user['id'] === (int) $currentUser['id']) {
        flash_error("You can't change your own account here. Use Settings.");
        redirect($back);
    }
    $label = $user['email'] ?: $user['username'];

    if ($op === 'block') {
        $status = $user['status'] === 'active' ? 'blocked' : 'active';
        $pdo->prepare("UPDATE $TU SET status = ? WHERE id = ?")->execute([$status, $user['id']]);
        flash($status === 'blocked' ? "$label is blocked. Their pages are offline." : "$label is active again.");
    } elseif ($op === 'verify') {
        $pdo->prepare("UPDATE $TU SET email_verified_at = COALESCE(email_verified_at, NOW()), verify_token = NULL WHERE id = ?")->execute([$user['id']]);
        flash("$label's email is marked as confirmed.");
    } elseif ($op === 'role') {
        $role = $user['role'] === 'admin' ? 'user' : 'admin';
        $pdo->prepare("UPDATE $TU SET role = ? WHERE id = ?")->execute([$role, $user['id']]);
        flash($role === 'admin' ? "$label is now an admin." : "$label is now a normal user.");
    } elseif ($op === 'delete') {
        delete_user_and_pages((int) $user['id']);
        flash("$label and all their pages were deleted.");
    }
    redirect($back);
}

$q = clean($_GET['q'] ?? '');
$sql = "SELECT u.*,
        (SELECT COUNT(*) FROM " . t('pages') . " p WHERE p.user_id = u.id) AS page_count,
        (SELECT COUNT(*) FROM " . t('events') . " e JOIN " . t('pages') . " p2 ON p2.id = e.page_id
            WHERE p2.user_id = u.id AND e.event = 'view' AND e.created_at > NOW() - INTERVAL 30 DAY) AS views_30
        FROM $TU u";
$params = [];
if ($q !== '') {
    $sql .= " WHERE u.email LIKE ? OR u.username LIKE ? OR EXISTS (SELECT 1 FROM " . t('pages') . " p3 WHERE p3.user_id = u.id AND (p3.slug LIKE ? OR p3.title LIKE ?))";
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $params = [$like, $like, $like, $like];
}
$sql .= " ORDER BY u.id DESC LIMIT 500";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
$totals = $pdo->query("SELECT COUNT(*) AS n, SUM(created_at > NOW() - INTERVAL 7 DAY) AS week FROM $TU")->fetch();

$pageTitle = 'Users';
require __DIR__ . '/../app/admin_header.php';
?>
    <div class="container" style="padding-top:32px; padding-bottom:60px;">
        <div class="admin-card">
            <div class="admin-card-header">
                <h3>Users <span class="lp-muted" style="font-weight:400;">(<?php echo (int) $totals['n']; ?> total, <?php echo (int) $totals['week']; ?> new this week)</span></h3>
                <form method="get" style="display:flex; gap:8px;">
                    <input type="text" name="q" value="<?php echo e($q); ?>" placeholder="Search email or link" style="width:240px;">
                    <button type="submit" class="btn btn-outline-sm">Search</button>
                </form>
            </div>
            <div style="overflow-x:auto;">
            <table class="admin-table">
                <thead>
                    <tr><th>Account</th><th>Pages</th><th>Views (30 days)</th><th>Joined</th><th>Last sign-in</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): $self = (int) $u['id'] === (int) $currentUser['id']; ?>
                    <tr>
                        <td>
                            <strong><?php echo e($u['email'] ?: $u['username']); ?></strong>
                            <?php if ($u['role'] === 'admin'): ?> <span class="badge">Admin</span><?php endif; ?>
                            <?php if ($u['email_verified_at'] === null && $u['role'] !== 'admin'): ?> <span class="badge warn">Email not confirmed</span><?php endif; ?>
                        </td>
                        <td><?php echo (int) $u['page_count']; ?><?php if ((int) $u['page_count']): ?> · <a href="index.php?owner=<?php echo (int) $u['id']; ?>">view</a><?php endif; ?></td>
                        <td><?php echo (int) $u['views_30']; ?></td>
                        <td class="lp-muted"><?php echo $u['created_at'] ? e(date('M j, Y', strtotime($u['created_at']))) : '—'; ?></td>
                        <td class="lp-muted"><?php echo $u['last_login_at'] ? e(date('M j, Y', strtotime($u['last_login_at']))) : '—'; ?></td>
                        <td><?php echo $u['status'] === 'active' ? '<span class="badge">Active</span>' : '<span class="badge off">Blocked</span>'; ?></td>
                        <td style="white-space:nowrap;">
                            <?php if (!$self): ?>
                                <?php if ($u['email_verified_at'] === null): ?>
                                    <form method="post" class="lp-inline"><?php echo csrf_field(); ?><input type="hidden" name="op" value="verify"><input type="hidden" name="user" value="<?php echo (int) $u['id']; ?>"><button class="btn btn-outline-sm">Confirm email</button></form>
                                <?php endif; ?>
                                <form method="post" class="lp-inline"><?php echo csrf_field(); ?><input type="hidden" name="op" value="block"><input type="hidden" name="user" value="<?php echo (int) $u['id']; ?>"><button class="btn btn-outline-sm"><?php echo $u['status'] === 'active' ? 'Block' : 'Unblock'; ?></button></form>
                                <form method="post" class="lp-inline" onsubmit="return confirm('<?php echo $u['role'] === 'admin' ? 'Make this account a normal user?' : 'Give this account full admin rights?'; ?>')"><?php echo csrf_field(); ?><input type="hidden" name="op" value="role"><input type="hidden" name="user" value="<?php echo (int) $u['id']; ?>"><button class="btn btn-outline-sm"><?php echo $u['role'] === 'admin' ? 'Remove admin' : 'Make admin'; ?></button></form>
                                <form method="post" class="lp-inline" onsubmit="return confirm('Delete this account with all its pages, images and stats? This cannot be undone.')"><?php echo csrf_field(); ?><input type="hidden" name="op" value="delete"><input type="hidden" name="user" value="<?php echo (int) $u['id']; ?>"><button class="btn btn-danger-sm">Delete</button></form>
                            <?php else: ?>
                                <span class="lp-muted">You</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?><tr><td colspan="7" class="lp-muted">No accounts match.</td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
