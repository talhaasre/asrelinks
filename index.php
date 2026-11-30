<?php
// index.php
// The site's home address. Shows the link page chosen in Admin -> Settings,
// or a plain page when none is chosen. Short links are handled by page.php.

require_once __DIR__ . '/app/bootstrap.php';

if (!lp_installed()) {
    header('Location: install.php');
    exit;
}

$home = setting('home_page');
if ($home !== '' && link_slug_valid($home)) {
    $lpSlug = $home;
    require __DIR__ . '/page.php';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
$name = setting('site_name');
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo e($name); ?></title>
    <style>
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #0b1020; color: #e2e8f0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; text-align: center; padding: 16px; box-sizing: border-box; }
        h1 { font-size: 24px; margin: 0 0 8px; }
        p { color: #94a3b8; margin: 0 0 18px; }
        a { color: #93c5fd; }
    </style>
</head>
<body>
    <main>
        <h1><?php echo e($name); ?></h1>
        <p>Open a short link to see a page of links.</p>
        <a href="admin/">Sign in to manage pages</a>
        <p style="margin-top:28px;font-size:13px">Powered by <a href="https://asresoft.com/?utm_source=asrelinks&amp;utm_medium=referral" rel="noopener">Asresoft.com</a></p>
    </main>
</body>
</html>
