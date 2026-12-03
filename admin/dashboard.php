<?php
// admin/dashboard.php
// Super-admin overview: accounts, pages, links and traffic across the site.
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_admin();
$pdo = db();
$TU = t('users');
$TP = t('pages');
$TI = t('items');
$TE = t('events');

$users = $pdo->query("SELECT COUNT(*) AS n,
        SUM(created_at > NOW() - INTERVAL 7 DAY) AS week,
        SUM(status <> 'active') AS blocked,
        SUM(email_verified_at IS NULL AND role <> 'admin') AS unconfirmed
    FROM $TU")->fetch();
$pages = $pdo->query("SELECT COUNT(*) AS n, SUM(is_active = 1) AS live FROM $TP")->fetch();
$links = (int) $pdo->query("SELECT COUNT(*) FROM $TI WHERE style <> 'header'")->fetchColumn();
$traffic = $pdo->query("SELECT SUM(event = 'view') AS views, SUM(event = 'click') AS clicks
    FROM $TE WHERE created_at > NOW() - INTERVAL 30 DAY")->fetch();
$views30 = (int) $traffic['views'];
$clicks30 = (int) $traffic['clicks'];

// Views per day, last 14 days (days without views show as 0).
$since = date('Y-m-d', strtotime('-13 days'));
$q = $pdo->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM $TE WHERE event = 'view' AND created_at >= ? GROUP BY DATE(created_at)");
$q->execute([$since . ' 00:00:00']);
$perDay = $q->fetchAll(PDO::FETCH_KEY_PAIR);
$days = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $days[$d] = (int) ($perDay[$d] ?? 0);
}
$maxDay = max(1, max($days));

$recent = $pdo->query("SELECT u.*, (SELECT p.slug FROM $TP p WHERE p.user_id = u.id ORDER BY p.id LIMIT 1) AS slug
    FROM $TU u ORDER BY u.id DESC LIMIT 8")->fetchAll();
$top = $pdo->query("SELECT p.id, p.slug, p.title, u.email AS owner,
        SUM(e.event = 'view') AS views, SUM(e.event = 'click') AS clicks
    FROM $TE e JOIN $TP p ON p.id = e.page_id LEFT JOIN $TU u ON u.id = p.user_id
    WHERE e.created_at > NOW() - INTERVAL 30 DAY
    GROUP BY p.id, p.slug, p.title, u.email ORDER BY views DESC LIMIT 8")->fetchAll();

$pageTitle = 'Dashboard';
require __DIR__ . '/../app/admin_header.php';
?>
    <div class="container" style="padding-top:24px; padding-bottom:40px;">
        <div class="page-head">
            <div>
                <h1>Dashboard</h1>
                <p>Everything happening on <?php echo e(preg_replace('#^https?://#', '', site_url())); ?>.</p>
            </div>
            <div style="display:flex; gap:8px; flex-wrap:wrap;">
                <a href="users.php" class="btn">Manage users</a>
                <a href="index.php?action=page" class="btn btn-primary">+ New link page</a>
            </div>
        </div>

        <div class="tiles">
            <div class="tile"><span>Users</span><b><?php echo number_format((int) $users['n']); ?></b><small>+<?php echo (int) $users['week']; ?> this week</small></div>
            <div class="tile"><span>Link pages</span><b><?php echo number_format((int) $pages['n']); ?></b><small><?php echo (int) $pages['live']; ?> live</small></div>
            <div class="tile"><span>Links</span><b><?php echo number_format($links); ?></b><small>on all pages</small></div>
            <div class="tile"><span>Views</span><b><?php echo number_format($views30); ?></b><small>last 30 days</small></div>
            <div class="tile"><span>Clicks</span><b><?php echo number_format($clicks30); ?></b><small><?php echo $views30 ? round($clicks30 * 100 / $views30, 1) . '% click rate' : 'last 30 days'; ?></small></div>
            <div class="tile"><span>Need attention</span><b><?php echo (int) $users['unconfirmed'] + (int) $users['blocked']; ?></b><small><?php echo (int) $users['unconfirmed']; ?> unconfirmed · <?php echo (int) $users['blocked']; ?> blocked</small></div>
        </div>

        <div class="two-col">
            <div>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Page views, last 14 days</h3><span class="muted"><?php echo number_format(array_sum($days)); ?> in total</span></div>
                    <div class="bars">
                        <?php foreach ($days as $d => $n): ?>
                            <div title="<?php echo e(date('D j M', strtotime($d)) . ': ' . $n . ' views'); ?>"><i style="height:<?php echo round($n * 100 / $maxDay); ?>%"></i><em><?php echo e(date('j', strtotime($d))); ?></em></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Top pages, last 30 days</h3><a href="index.php" class="btn btn-outline-sm">All pages</a></div>
                    <?php if (!$top): ?>
                        <div class="empty">No visits yet. Share a page link to see numbers here.</div>
                    <?php else: ?>
                        <div class="lp-table-wrap"><table class="admin-table">
                            <thead><tr><th>Page</th><th>Owner</th><th class="num">Views</th><th class="num">Clicks</th></tr></thead>
                            <tbody>
                            <?php foreach ($top as $t): ?>
                                <tr>
                                    <td><a href="index.php?action=stats&id=<?php echo (int) $t['id']; ?>" class="link-btn"><strong><?php echo e($t['title']); ?></strong></a><br><small>/<?php echo e($t['slug']); ?></small></td>
                                    <td class="muted"><?php echo e($t['owner'] ?: '—'); ?></td>
                                    <td class="num"><?php echo number_format((int) $t['views']); ?></td>
                                    <td class="num"><?php echo number_format((int) $t['clicks']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table></div>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Newest accounts</h3><a href="users.php" class="btn btn-outline-sm">All users</a></div>
                    <div class="lp-table-wrap"><table class="admin-table">
                        <tbody>
                        <?php foreach ($recent as $u): $name = $u['email'] ?: $u['username']; ?>
                            <tr>
                                <td><div style="display:flex; align-items:center; gap:10px;">
                                    <span class="avatar small"><?php echo e(strtoupper(substr($name, 0, 1))); ?></span>
                                    <span style="min-width:0;"><a href="users.php?id=<?php echo (int) $u['id']; ?>" class="link-btn"><strong style="overflow-wrap:anywhere;"><?php echo e($name); ?></strong></a><br>
                                    <small><?php echo $u['slug'] ? '/' . e($u['slug']) . ' · ' : ''; ?><?php echo $u['created_at'] ? e(date('j M Y', strtotime($u['created_at']))) : ''; ?></small></span>
                                </div></td>
                                <td class="num">
                                    <?php if ($u['status'] !== 'active'): ?><span class="badge off">Blocked</span>
                                    <?php elseif ($u['role'] === 'admin'): ?><span class="badge blue">Admin</span>
                                    <?php elseif ($u['email_verified_at'] === null): ?><span class="badge warn">Unconfirmed</span>
                                    <?php else: ?><span class="badge">Active</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table></div>
                </div>
                <div class="admin-card">
                    <div class="admin-card-header"><h3>Sign-up</h3><a href="settings.php" class="btn btn-outline-sm">Change</a></div>
                    <dl class="dl">
                        <dt>Sign-up</dt><dd><?php echo setting('allow_signup') === '1' ? '<span class="badge">Open</span>' : '<span class="badge grey">Closed</span>'; ?></dd>
                        <dt>Pages per user</dt><dd><?php echo (int) setting('max_pages') ?: 'No limit'; ?></dd>
                        <dt>Links per page</dt><dd><?php echo (int) setting('max_links') ?: 'No limit'; ?></dd>
                        <dt>Email confirmation</dt><dd><?php echo setting('require_verification') === '1' ? 'Required' : 'Not required'; ?></dd>
                    </dl>
                </div>
            </div>
        </div>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
