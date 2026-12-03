<?php
// app/admin_header.php
// Top of every dashboard screen: the sidebar, the top bar and flash messages.
// Expects $pageTitle and require_login() to have run. Optional: $crumbs, a
// list of [label, url] shown before the page title in the top bar.
$me = current_user();
$meAdmin = $me['role'] === 'admin';
$current = basename($_SERVER['PHP_SELF']);
$currentAction = (string) ($_GET['action'] ?? '');

// [file, label, icon, active?]
if ($meAdmin) {
    $adminNav = [
        ['dashboard.php', 'Dashboard', 'grid', $current === 'dashboard.php'],
        ['index.php', 'Link pages', 'link', $current === 'index.php'],
        ['users.php', 'Users', 'users', $current === 'users.php'],
        ['settings.php', 'Settings', 'gear', $current === 'settings.php'],
    ];
} else {
    // The member's page: the one open now, or their first one.
    $navPageId = isset($page['id']) ? (int) $page['id'] : 0;
    if (!$navPageId) {
        $navStmt = db()->prepare("SELECT id FROM " . t('pages') . " WHERE user_id = ? ORDER BY id LIMIT 1");
        $navStmt->execute([(int) $me['id']]);
        $navPageId = (int) $navStmt->fetchColumn();
    }
    $navQ = $navPageId ? '&id=' . $navPageId : '';
    $onIndex = $current === 'index.php';
    $adminNav = [
        ['index.php?action=links' . $navQ, 'My links', 'link', $onIndex && in_array($currentAction, ['links', 'item', 'list', ''], true)],
        ['index.php?action=page' . $navQ, 'Page settings', 'brush', $onIndex && $currentAction === 'page'],
        ['index.php?action=stats' . $navQ, 'Stats', 'chart', $onIndex && $currentAction === 'stats'],
        ['settings.php', 'Account', 'user', $current === 'settings.php'],
    ];
}

/** Small line icons for the sidebar. */
function admin_nav_icon($name)
{
    $paths = [
        'grid' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'link' => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
        'users' => '<path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.9"/><path d="M16 3.1a4 4 0 0 1 0 7.8"/>',
        'gear' => '<circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.7 1.7 0 0 0 .3 1.8l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.8-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.8.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.8 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.8l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.8.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.8-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.8V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1z"/>',
        'chart' => '<path d="M3 3v18h18"/><path d="M7 15l4-4 3 3 5-6"/>',
        'brush' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4z"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'out' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="M16 17l5-5-5-5"/><path d="M21 12H9"/>',
        'ext' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/><path d="M15 3h6v6"/><path d="M10 14L21 3"/>',
    ];
    return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($paths[$name] ?? '') . '</svg>';
}

$meName = $me['email'] ?: $me['username'];
$meInitial = strtoupper(substr($meName, 0, 1));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo e(($pageTitle ?? 'Dashboard') . ' — ' . setting('site_name')); ?></title>
    <link rel="stylesheet" href="../assets/admin.css?v=<?php echo LP_VERSION; ?>">
</head>
<body class="app">
<aside class="sidebar">
    <a href="<?php echo $meAdmin ? 'dashboard.php' : 'index.php'; ?>" class="logo"><span class="logo-mark">A</span><span class="logo-text"><?php echo e(setting('site_name')); ?></span></a>
    <nav class="side-nav">
        <?php foreach ($adminNav as [$href, $label, $icon, $active]): ?>
            <a href="<?php echo e($href); ?>" class="<?php echo $active ? 'active' : ''; ?>"><?php echo admin_nav_icon($icon); ?><span><?php echo e($label); ?></span></a>
        <?php endforeach; ?>
        <a href="../" target="_blank" rel="noopener"><?php echo admin_nav_icon('ext'); ?><span>View site</span></a>
    </nav>
    <div class="side-foot">
        <div class="me">
            <span class="avatar"><?php echo e($meInitial); ?></span>
            <span class="me-text"><b><?php echo e($meName); ?></b><small><?php echo $meAdmin ? 'Admin' : 'Member'; ?></small></span>
        </div>
        <form method="post" action="logout.php">
            <?php echo csrf_field(); ?>
            <button type="submit" class="side-out"><?php echo admin_nav_icon('out'); ?><span>Sign out</span></button>
        </form>
    </div>
</aside>
<div class="main">
    <header class="topbar">
        <div class="crumbs">
            <?php foreach (($crumbs ?? []) as [$cLabel, $cUrl]): ?>
                <a href="<?php echo e($cUrl); ?>"><?php echo e($cLabel); ?></a><span class="sep">/</span>
            <?php endforeach; ?>
            <strong><?php echo e($pageTitle ?? 'Dashboard'); ?></strong>
        </div>
        <span class="avatar small" title="<?php echo e($meName); ?>"><?php echo e($meInitial); ?></span>
    </header>
    <?php foreach (take_flashes() as [$type, $text]): ?>
        <div class="container" style="padding-top:20px;">
            <div class="alert <?php echo $type === 'error' ? 'alert-danger' : 'alert-success'; ?>"><?php echo e($text); ?></div>
        </div>
    <?php endforeach; ?>
