<?php
// admin/forgot.php
// Emails a password reset link that works for one hour.
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/schema.php';

if (!lp_installed()) {
    redirect('../install.php');
}
lp_start_session();
security_headers();
lp_upgrade_if_needed();
$pdo = db();
$TU = t('users');
$sent = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = strtolower(clean($_POST['email'] ?? ''));
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (!valid_email($email)) {
        $error = 'Enter the email you signed up with.';
    } else {
        if (throttle('reset', 5, 60)) {
            $stmt = $pdo->prepare("SELECT id FROM $TU WHERE email = ? AND status = 'active'");
            $stmt->execute([$email]);
            $id = (int) $stmt->fetchColumn();
            if ($id) {
                $hash = null;
                $token = new_token($hash);
                $pdo->prepare("UPDATE $TU SET reset_token = ?, reset_expires = (NOW() + INTERVAL 1 HOUR) WHERE id = ?")->execute([$hash, $id]);
                send_mail($email, 'Reset your password for ' . setting('site_name'),
                    "Hi,\n\nSomeone (hopefully you) asked to reset your password. Choose a new one here within the next hour:\n\n"
                    . site_url() . '/admin/reset.php?token=' . $token . "\n\nIf you didn't ask for this, ignore this email and your password stays the same.\n");
            }
        }
        $sent = true; // same answer whether or not the account exists
    }
}

$pageTitle = 'Reset your password';
require __DIR__ . '/../app/auth_header.php';
?>
    <h1 class="auth-title">Reset your password</h1>
    <?php if ($sent): ?>
        <div class="alert ok">If there is an account for that email, a reset link is on its way. It works for one hour.</div>
    <?php else: ?>
        <?php if ($error !== ''): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <label>Email<input type="email" name="email" required autofocus autocomplete="email"></label>
            <button type="submit" class="btn primary block">Email me a reset link</button>
        </form>
    <?php endif; ?>
    <p class="auth-links"><a href="login.php">Back to sign in</a></p>
<?php require __DIR__ . '/../app/auth_footer.php'; ?>
