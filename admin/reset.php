<?php
// admin/reset.php
// Choose a new password from an emailed reset link.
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
$token = (string) ($_GET['token'] ?? '');
$user = null;
if (preg_match('/^[a-f0-9]{64}$/', $token)) {
    $stmt = $pdo->prepare("SELECT * FROM $TU WHERE reset_token = ? AND reset_expires > NOW()");
    $stmt->execute([hash('sha256', $token)]);
    $user = $stmt->fetch() ?: null;
}
$error = '';

if ($user && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string) ($_POST['password'] ?? '');
    if (!csrf_valid()) {
        $error = 'Your session expired. Please try again.';
    } elseif (strlen($password) < 8) {
        $error = 'The password needs at least 8 characters.';
    } elseif ($password !== (string) ($_POST['password2'] ?? '')) {
        $error = 'The two passwords do not match.';
    } else {
        // Opening the emailed link also proves the email address.
        $pdo->prepare("UPDATE $TU SET password = ?, reset_token = NULL, reset_expires = NULL, verify_token = NULL,
                       email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?")
            ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        redirect('login.php?msg=reset');
    }
}

$pageTitle = 'Choose a new password';
require __DIR__ . '/../app/auth_header.php';
?>
    <h1 class="auth-title">Choose a new password</h1>
    <?php if (!$user): ?>
        <div class="alert error">This reset link is not valid or has expired. <a href="forgot.php">Ask for a new one</a>.</div>
    <?php else: ?>
        <?php if ($error !== ''): ?><div class="alert error"><?php echo e($error); ?></div><?php endif; ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <label>New password<input type="password" name="password" minlength="8" required autocomplete="new-password" autofocus></label>
            <label>New password again<input type="password" name="password2" minlength="8" required autocomplete="new-password"></label>
            <button type="submit" class="btn primary block">Save new password</button>
        </form>
    <?php endif; ?>
    <p class="auth-links"><a href="login.php">Back to sign in</a></p>
<?php require __DIR__ . '/../app/auth_footer.php'; ?>
