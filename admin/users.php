<?php
// admin/users.php
// Super-admin: every account with its pages, links and traffic. Open one to
// set its own page and link limits, confirm its email, block it, make it an
// admin or delete it.
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_admin();
$pdo = db();
$TU = t('users');
$TP = t('pages');
$TI = t('items');
$TE = t('events');

$viewId = (int) ($_GET['id'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string) ($_POST['op'] ?? '');
    $stmt = $pdo->prepare("SELECT * FROM $TU WHERE id = ?");
    $stmt->execute([(int) ($_POST['user'] ?? 0)]);
    $user = $stmt->fetch();
    $back = $viewId ? 'users.php?id=' . $viewId : 'users.php' . (isset($_GET['q']) ? '?q=' . rawurlencode((string) $_GET['q']) : '');

    if (!$user) {
        redirect('users.php');
    }
    if ((int) $user['id'] === (int) $currentUser['id']) {
        flash_error("You can't change your own account here. Use Settings.");
        redirect($back);
    }
    $label = $user['email'] ?: $user['username'];

    if ($op === 'limits') {
        $limit = function ($name) {
            $v = trim((string) ($_POST[$name] ?? ''));
            return $v === '' ? null : min(1000, max(0, (int) $v));
        };
        $pdo->prepare("UPDATE $TU SET max_pages = ?, max_links = ? WHERE id = ?")
            ->execute([$limit('max_pages'), $limit('max_links'), $user['id']]);
        flash("Limits saved for $label.");
    } elseif ($op === 'block') {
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
        redirect('users.php');
    }
    redirect($back);
}

/** Status badge for an account. */
function users_badge(array $u)
{
    if ($u['status'] !== 'active') {
        return '<span class="badge off">Blocked</span>';
    }
    if ($u['role'] === 'admin') {
        return '<span class="badge blue">Admin</span>';
    }
    if ($u['email_verified_at'] === null) {
        return '<span class="badge warn">Unconfirmed</span>';
    }
    return '<span class="badge">Active</span>';
}

/** "7 / 20" with a small bar, or "7" when there is no limit. */
function users_meter($count, $max)
{
    if ($max <= 0) {
        return (int) $count . ' <small>/ no limit</small>';
    }
    $pct = min(100, round($count * 100 / $max));
    return (int) $count . ' <small>/ ' . (int) $max . '</small><div class="meter' . ($count >= $max ? ' full' : '') . '"><i style="width:' . $pct . '%"></i></div>';
}

$statsSql = "
    (SELECT COUNT(*) FROM $TP p WHERE p.user_id = u.id) AS page_count,
    (SELECT COUNT(*) FROM $TI i JOIN $TP pi ON pi.id = i.page_id WHERE pi.user_id = u.id AND i.style <> 'header') AS link_count,
    (SELECT MAX(c) FROM (SELECT COUNT(*) AS c, pm.user_id FROM $TI im JOIN $TP pm ON pm.id = im.page_id WHERE im.style <> 'header' GROUP BY im.page_id, pm.user_id) x WHERE x.user_id = u.id) AS most_links,
    (SELECT COUNT(*) FROM $TE e JOIN $TP p2 ON p2.id = e.page_id WHERE p2.user_id = u.id AND e.event = 'view' AND e.created_at > NOW() - INTERVAL 30 DAY) AS views_30,
    (SELECT COUNT(*) FROM $TE e2 JOIN $TP p3 ON p3.id = e2.page_id WHERE p3.user_id = u.id AND e2.event = 'click' AND e2.created_at > NOW() - INTERVAL 30 DAY) AS clicks_30,
    (SELECT p4.slug FROM $TP p4 WHERE p4.user_id = u.id ORDER BY p4.id LIMIT 1) AS first_slug";

/* ---------- One account ---------- */
if ($viewId) {
    $stmt = $pdo->prepare("SELECT u.*, $statsSql FROM $TU u WHERE u.id = ?");
    $stmt->execute([$viewId]);
    $u = $stmt->fetch();
    if (!$u) {
        redirect('users.php');
    }
    $self = (int) $u['id'] === (int) $currentUser['id'];
    $name = $u['email'] ?: $u['username'];
    $pagesStmt = $pdo->prepare("SELECT p.*,
            (SELECT COUNT(*) FROM $TI i WHERE i.page_id = p.id AND i.style <> 'header') AS link_count,
            (SELECT COUNT(*) FROM $TE e WHERE e.page_id = p.id AND e.event = 'view' AND e.created_at > NOW() - INTERVAL 30 DAY) AS views_30,
            (SELECT COUNT(*) FROM $TE e WHERE e.page_id = p.id AND e.event = 'click' AND e.created_at > NOW() - INTERVAL 30 DAY) AS clicks_30
        FROM $TP p WHERE p.user_id = ? ORDER BY p.id");
    $pagesStmt->execute([$viewId]);
    $userPages = $pagesStmt->fetchAll();
    $maxLinks = user_limit($u, 'links');

    $pageTitle = $name;
    $crumbs = [['Users', 'users.php']];
    require __DIR__ . '/../app/admin_header.php';
    $hidden = csrf_field() . '<input type="hidden" name="user" value="' . (int) $u['id'] . '">';
    ?>
    <div class="container" style="padding-top:24px; padding-bottom:40px;">
        <div class="page-head">
            <div style="display:flex; align-items:center; gap:14px; min-width:0;">
                <span class="avatar" style="width:48px; height:48px; font-size:20px;"><?php echo e(strtoupper(substr($name, 0, 1))); ?></span>
                <div style="min-width:0;">
                    <h1 style="overflow-wrap:anywhere;"><?php echo e($name); ?></h1>
                    <p><?php echo users_badge($u); ?> · Joined <?php echo $u['created_at'] ? e(date('j M Y', strtotime($u['created_at']))) : '—'; ?> · Last sign-in <?php echo $u['last_login_at'] ? e(date('j M Y, H:i', strtotime($u['last_login_at']))) : 'never'; ?></p>
                </div>
            </div>
            <?php if (!$self): ?>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <?php if ($u['email_verified_at'] === null): ?>
                    <form method="post" class="lp-inline"><?php echo $hidden; ?><input type="hidden" name="op" value="verify"><button class="btn">Confirm email</button></form>
                <?php endif; ?>
                <form method="post" class="lp-inline"><?php echo $hidden; ?><input type="hidden" name="op" value="block"><button class="btn"><?php echo $u['status'] === 'active' ? 'Block' : 'Unblock'; ?></button></form>
            </div>
            <?php endif; ?>
        </div>

        <div class="tiles">
            <div class="tile"><span>Pages</span><b><?php echo (int) $u['page_count']; ?></b><small><?php $mp = user_limit($u, 'pages'); echo $mp ? 'of ' . $mp . ' allowed' : 'no limit'; ?></small></div>
            <div class="tile"><span>Links</span><b><?php echo (int) $u['link_count']; ?></b><small><?php echo $maxLinks ? 'up to ' . $maxLinks . ' per page' : 'no limit'; ?></small></div>
            <div class="tile"><span>Views</span><b><?php echo number_format((int) $u['views_30']); ?></b><small>last 30 days</small></div>
            <div class="tile"><span>Clicks</span><b><?php echo number_format((int) $u['clicks_30']); ?></b><small><?php echo $u['views_30'] ? round($u['clicks_30'] * 100 / $u['views_30'], 1) . '% click rate' : 'last 30 days'; ?></small></div>
        </div>

        <div class="two-col">
            <div class="admin-card">
                <div class="admin-card-header"><h3>Link pages</h3></div>
                <?php if (!$userPages): ?>
                    <div class="empty">No pages yet.</div>
                <?php else: ?>
                    <div class="lp-table-wrap"><table class="admin-table">
                        <thead><tr><th>Page</th><th>Links</th><th class="num">Views</th><th class="num">Clicks</th><th></th></tr></thead>
                        <tbody>
                        <?php foreach ($userPages as $p): ?>
                            <tr>
                                <td><strong><?php echo e($p['title']); ?></strong> <?php echo $p['is_active'] ? '' : '<span class="badge grey">Off</span>'; ?><br><a href="<?php echo e(link_page_url($p['slug'])); ?>" target="_blank" rel="noopener" class="link-btn"><small>/<?php echo e($p['slug']); ?> ↗</small></a></td>
                                <td><?php echo users_meter((int) $p['link_count'], $maxLinks); ?></td>
                                <td class="num"><?php echo number_format((int) $p['views_30']); ?></td>
                                <td class="num"><?php echo number_format((int) $p['clicks_30']); ?></td>
                                <td class="num" style="white-space:nowrap;">
                                    <a href="index.php?action=links&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Links</a>
                                    <a href="index.php?action=page&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Settings</a>
                                    <a href="index.php?action=stats&id=<?php echo (int) $p['id']; ?>" class="btn btn-outline-sm">Stats</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </div>

            <div>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Limits</h3></div>
                    <?php if ($u['role'] === 'admin'): ?>
                        <div class="empty">Admins have no limits.</div>
                    <?php else: ?>
                    <form method="post" style="padding:18px 20px 20px;">
                        <?php echo $hidden; ?><input type="hidden" name="op" value="limits">
                        <div class="field">
                            <label>Pages this user may create</label>
                            <input type="number" name="max_pages" min="0" max="1000" value="<?php echo $u['max_pages'] === null ? '' : (int) $u['max_pages']; ?>" placeholder="Site default (<?php echo (int) setting('max_pages') ?: 'no limit'; ?>)">
                        </div>
                        <div class="field">
                            <label>Links per page</label>
                            <input type="number" name="max_links" min="0" max="1000" value="<?php echo $u['max_links'] === null ? '' : (int) $u['max_links']; ?>" placeholder="Site default (<?php echo (int) setting('max_links') ?: 'no limit'; ?>)">
                            <p class="form-hint">Leave empty to use the site default from Settings. 0 means no limit. Existing links stay; only adding new ones is blocked.</p>
                        </div>
                        <button type="submit" class="btn btn-primary">Save limits</button>
                    </form>
                    <?php endif; ?>
                </div>

                <?php if (!$self): ?>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Account</h3></div>
                    <div style="padding:18px 20px 20px; display:flex; gap:8px; flex-wrap:wrap;">
                        <form method="post" class="lp-inline" onsubmit="return confirm('<?php echo $u['role'] === 'admin' ? 'Make this account a normal user?' : 'Give this account full admin rights over every page and user?'; ?>')"><?php echo $hidden; ?><input type="hidden" name="op" value="role"><button class="btn btn-outline-sm"><?php echo $u['role'] === 'admin' ? 'Remove admin rights' : 'Make admin'; ?></button></form>
                        <form method="post" class="lp-inline" onsubmit="return confirm('Delete this account with all its pages, images and stats? This cannot be undone.')"><?php echo $hidden; ?><input type="hidden" name="op" value="delete"><button class="btn btn-danger-sm">Delete account</button></form>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
    require __DIR__ . '/../app/admin_footer.php';
    exit;
}

/* ---------- All accounts ---------- */
$q = clean($_GET['q'] ?? '');
$filter = (string) ($_GET['f'] ?? '');
$where = [];
$params = [];
if ($q !== '') {
    $where[] = "(u.email LIKE ? OR u.username LIKE ? OR EXISTS (SELECT 1 FROM $TP p5 WHERE p5.user_id = u.id AND (p5.slug LIKE ? OR p5.title LIKE ?)))";
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $params = [$like, $like, $like, $like];
}
$filters = [
    '' => ['All', null],
    'active' => ['Active', "u.status = 'active' AND (u.email_verified_at IS NOT NULL OR u.role = 'admin')"],
    'unconfirmed' => ['Unconfirmed', "u.email_verified_at IS NULL AND u.role <> 'admin'"],
    'blocked' => ['Blocked', "u.status <> 'active'"],
    'admins' => ['Admins', "u.role = 'admin'"],
];
if (!isset($filters[$filter])) {
    $filter = '';
}
if ($filters[$filter][1]) {
    $where[] = $filters[$filter][1];
}
$sql = "SELECT u.*, $statsSql FROM $TU u" . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY u.id DESC LIMIT 500";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();
$totals = $pdo->query("SELECT COUNT(*) AS n, SUM(created_at > NOW() - INTERVAL 7 DAY) AS week,
        SUM(status <> 'active') AS blocked, SUM(email_verified_at IS NULL AND role <> 'admin') AS unconfirmed
    FROM $TU")->fetch();
$linkTotal = (int) $pdo->query("SELECT COUNT(*) FROM $TI WHERE style <> 'header'")->fetchColumn();

$pageTitle = 'Users';
require __DIR__ . '/../app/admin_header.php';
?>
    <div class="container" style="padding-top:24px; padding-bottom:40px;">
        <div class="page-head">
            <div>
                <h1>Users</h1>
                <p>Everyone with an account. Open one to see their pages and set their limits.</p>
            </div>
        </div>

        <div class="tiles">
            <div class="tile"><span>Accounts</span><b><?php echo number_format((int) $totals['n']); ?></b><small>+<?php echo (int) $totals['week']; ?> this week</small></div>
            <div class="tile"><span>Links created</span><b><?php echo number_format($linkTotal); ?></b><small>on all pages</small></div>
            <div class="tile"><span>Unconfirmed</span><b><?php echo (int) $totals['unconfirmed']; ?></b><small>email not confirmed yet</small></div>
            <div class="tile"><span>Blocked</span><b><?php echo (int) $totals['blocked']; ?></b><small>pages offline</small></div>
        </div>

        <div class="admin-card">
            <div class="admin-card-header">
                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                    <?php foreach ($filters as $key => [$flabel]): ?>
                        <a href="users.php?<?php echo e(http_build_query(array_filter(['f' => $key, 'q' => $q]))); ?>" class="btn btn-outline-sm" style="<?php echo $filter === $key ? 'background:var(--primary-soft); border-color:#c7d2fe; color:var(--primary-blue);' : ''; ?>"><?php echo e($flabel); ?></a>
                    <?php endforeach; ?>
                </div>
                <form method="get" style="display:flex; gap:8px; flex:1; max-width:340px; min-width:200px;">
                    <?php if ($filter !== ''): ?><input type="hidden" name="f" value="<?php echo e($filter); ?>"><?php endif; ?>
                    <input type="text" name="q" value="<?php echo e($q); ?>" placeholder="Search email, page or link">
                    <button type="submit" class="btn btn-outline-sm">Search</button>
                </form>
            </div>
            <div class="lp-table-wrap">
            <table class="admin-table nowrap">
                <thead>
                    <tr><th>Account</th><th>Page</th><th>Links</th><th class="num">Views (30d)</th><th class="num">Clicks (30d)</th><th>Status</th><th></th></tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): $name = $u['email'] ?: $u['username']; ?>
                    <tr>
                        <td>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <span class="avatar small"><?php echo e(strtoupper(substr($name, 0, 1))); ?></span>
                                <span><a href="users.php?id=<?php echo (int) $u['id']; ?>" class="link-btn"><strong><?php echo e($name); ?></strong></a><br>
                                <small>Joined <?php echo $u['created_at'] ? e(date('j M Y', strtotime($u['created_at']))) : '—'; ?></small></span>
                            </div>
                        </td>
                        <td>
                            <?php if ($u['first_slug']): ?>
                                <a href="<?php echo e(link_page_url($u['first_slug'])); ?>" target="_blank" rel="noopener" class="link-btn">/<?php echo e($u['first_slug']); ?></a>
                                <?php if ((int) $u['page_count'] > 1): ?><small> +<?php echo (int) $u['page_count'] - 1; ?> more</small><?php endif; ?>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td><?php echo users_meter((int) $u['most_links'], user_limit($u, 'links')); ?></td>
                        <td class="num"><?php echo number_format((int) $u['views_30']); ?></td>
                        <td class="num"><?php echo number_format((int) $u['clicks_30']); ?></td>
                        <td><?php echo users_badge($u); ?></td>
                        <td class="num"><a href="users.php?id=<?php echo (int) $u['id']; ?>" class="btn btn-outline-sm">Manage</a></td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$users): ?><tr><td colspan="7" class="empty">No accounts match.</td></tr><?php endif; ?>
                </tbody>
            </table>
            </div>
        </div>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
