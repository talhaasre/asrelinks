<?php
// admin/login.php
// Sign-in with a per-IP limit of 5 failed attempts in 15 minutes.
require_once __DIR__ . '/../app/bootstrap.php';

if (!lp_installed()) {
    redirect('../install.php');
}
lp_start_session();
security_headers();
if (is_logged_in()) {
    redirect('index.php');
}

$pdo = db();
$TU = t('users');
$TA = t('login_attempts');
$maxAttempts = 5;
$windowMinutes = 15;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    $pdo->exec("DELETE FROM $TA WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
    $count = $pdo->prepare("SELECT COUNT(*) FROM $TA WHERE ip = ? AND attempted_at > (NOW() - INTERVAL $windowMinutes MINUTE)");
    $count->execute([$ip]);
    $username = clean($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif ((int) $count->fetchColumn() >= $maxAttempts) {
        $error = "Too many failed attempts. Wait $windowMinutes minutes and try again.";
    } elseif ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM $TU WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                $user['password'] = password_hash($password, PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE $TU SET password = ? WHERE id = ?")->execute([$user['password'], $user['id']]);
            }
            $pdo->prepare("DELETE FROM $TA WHERE ip = ?")->execute([$ip]);
            login_user($user);
            redirect('index.php');
        }
        $pdo->prepare("INSERT INTO $TA (ip) VALUES (?)")->execute([$ip]);
        $error = 'Wrong username or password.';
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Sign in — <?php echo e(setting('site_name')); ?></title>
    <link rel="stylesheet" href="../assets/admin.css?v=<?php echo LP_VERSION; ?>">
</head>
<body class="auth">
<main class="auth-card">
    <div class="logo center"><span class="logo-mark">A</span><span class="logo-text"><?php echo e(setting('site_name')); ?></span></div>
    <?php if ($error !== ''): ?>
        <div class="alert error"><?php echo e($error); ?></div>
    <?php endif; ?>
    <form method="post" action="login.php">
        <?php echo csrf_field(); ?>
        <label>Username<input type="text" name="username" autocomplete="username" required autofocus></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
        <button type="submit" class="btn primary block">Sign in</button>
    </form>
</main>
</body>
</html>
