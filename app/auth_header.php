<?php
// app/auth_header.php
// Shared top of the sign-in, sign-up and password screens. Expects $pageTitle.
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title><?php echo e($pageTitle . ' — ' . setting('site_name')); ?></title>
    <link rel="stylesheet" href="../assets/admin.css?v=<?php echo LP_VERSION; ?>">
</head>
<body class="auth">
<main class="auth-card">
    <a href="../" class="logo center"><span class="logo-mark">A</span><span class="logo-text"><?php echo e(setting('site_name')); ?></span></a>
