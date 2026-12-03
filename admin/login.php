<?php
// admin/login.php
// Sign-in by email or username, with a per-IP limit of 5 failed attempts in 15 minutes.
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/schema.php';

if (!lp_installed()) {
    redirect('../install.php');
}
lp_start_session();
security_headers();
lp_upgrade_if_needed();
if (is_logged_in() && current_user()) {
    auth_already_signed_in('login');
}

$pdo = db();
$TU = t('users');
$TA = t('login_attempts');
$maxAttempts = 5;
$windowMinutes = 15;
$error = '';
$unverifiedEmail = '';
$notice = [
    'verified' => 'Your email is confirmed. You can sign in now.',
    'reset' => 'Your password was changed. Sign in with the new one.',
    'blocked' => 'This account is switched off. Contact the site admin.',
][$_GET['msg'] ?? ''] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ip = client_ip();
    $pdo->exec("DELETE FROM $TA WHERE attempted_at < (NOW() - INTERVAL 1 DAY)");
    $count = $pdo->prepare("SELECT COUNT(*) FROM $TA WHERE ip = ? AND attempted_at > (NOW() - INTERVAL $windowMinutes MINUTE)");
    $count->execute([$ip]);
    $login = clean($_POST['login'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif ((int) $count->fetchColumn() >= $maxAttempts) {
        $error = "Too many failed attempts. Wait $windowMinutes minutes and try again.";
    } elseif ($login === '' || $password === '') {
        $error = 'Enter your email and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM $TU WHERE email = ? OR username = ? LIMIT 1");
        $stmt->execute([strtolower($login), $login]);
        $user = $stmt->fetch();
        if ($user && password_verify($password, $user['password'])) {
            $pdo->prepare("DELETE FROM $TA WHERE ip = ?")->execute([$ip]);
            if ($user['status'] !== 'active') {
                $error = 'This account is switched off. Contact the site admin.';
            } elseif ($user['role'] !== 'admin' && $user['email_verified_at'] === null && setting('require_verification') === '1') {
                $error = 'Please confirm your email first. We sent you a link when you signed up.';
                $unverifiedEmail = (string) $user['email'];
            } else {
                if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
                    $user['password'] = password_hash($password, PASSWORD_DEFAULT);
                    $pdo->prepare("UPDATE $TU SET password = ? WHERE id = ?")->execute([$user['password'], $user['id']]);
                }
                $pdo->prepare("UPDATE $TU SET last_login_at = NOW() WHERE id = ?")->execute([$user['id']]);
                login_user($user);
                redirect($user['role'] === 'admin' ? 'dashboard.php' : 'index.php');
            }
        } else {
            $pdo->prepare("INSERT INTO $TA (ip) VALUES (?)")->execute([$ip]);
            $error = 'Wrong email or password.';
        }
    }
}
$pageTitle = 'Sign in';
require __DIR__ . '/../app/auth_header.php';
?>
    <h1 class="auth-title">Sign in</h1>
    <?php if ($notice !== ''): ?><div class="alert ok"><?php echo e($notice); ?></div><?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="alert error"><?php echo e($error); ?>
            <?php if ($unverifiedEmail !== ''): ?><br><a href="verify.php?resend=<?php echo e(rawurlencode($unverifiedEmail)); ?>">Send the link again</a><?php endif; ?>
        </div>
    <?php endif; ?>
    <form method="post" action="login.php">
        <?php echo csrf_field(); ?>
        <label>Email<input type="text" name="login" autocomplete="username" required autofocus value="<?php echo e($_POST['login'] ?? ''); ?>"></label>
        <label>Password<input type="password" name="password" autocomplete="current-password" required></label>
        <button type="submit" class="btn primary block">Sign in</button>
    </form>
    <p class="auth-links">
        <a href="forgot.php">Forgot your password?</a>
        <?php if (setting('allow_signup') === '1'): ?><br>New here? <a href="signup.php">Create a free account</a><?php endif; ?>
    </p>
<?php require __DIR__ . '/../app/auth_footer.php'; ?>
