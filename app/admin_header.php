<?php
// app/admin_header.php
// Top of every admin screen: navigation and flash messages.
// Expects $pageTitle and require_login() to have run.
$adminNav = ['index.php' => 'Link Pages'];
if (is_admin()) {
    $adminNav['users.php'] = 'Users';
    $adminNav['settings.php'] = 'Settings';
} else {
    $adminNav['settings.php'] = 'Account';
}
$current = basename($_SERVER['PHP_SELF']);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo e(($pageTitle ?? 'Admin') . ' — ' . setting('site_name')); ?></title>
    <link rel="stylesheet" href="../assets/admin.css?v=<?php echo LP_VERSION; ?>">
</head>
<body class="admin-bg">
    <header class="admin-nav">
        <div class="container admin-nav-inner">
            <a href="index.php" class="logo"><span class="logo-mark">A</span><span class="logo-text"><?php echo e(setting('site_name')); ?></span></a>
            <nav class="admin-menu">
                <?php foreach ($adminNav as $file => $label): ?>
                    <a href="<?php echo $file; ?>" class="<?php echo $current === $file ? 'active' : ''; ?>"><?php echo e($label); ?></a>
                <?php endforeach; ?>
                <a href="../" target="_blank" rel="noopener">View site ↗</a>
            </nav>
            <span class="lp-muted nav-user"><?php echo e(current_user()['email'] ?: current_user()['username']); ?></span>
            <form method="post" action="logout.php" class="lp-inline">
                <?php echo csrf_field(); ?>
                <button type="submit" class="btn btn-danger-sm">Sign out</button>
            </form>
        </div>
    </header>
    <?php foreach (take_flashes() as [$type, $text]): ?>
        <div class="container" style="padding-top:20px;">
            <div class="alert <?php echo $type === 'error' ? 'alert-danger' : 'alert-success'; ?>"><?php echo e($text); ?></div>
        </div>
    <?php endforeach; ?>
