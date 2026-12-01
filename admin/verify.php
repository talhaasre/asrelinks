<?php
// admin/verify.php
// ?token=...   confirms an email address from the sign-up email.
// ?resend=...  sends the confirmation link again (same reply either way, so it
//              can't be used to find out who has an account).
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
$message = '';
$ok = false;

if (isset($_GET['token'])) {
    $token = (string) $_GET['token'];
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        $stmt = $pdo->prepare("SELECT id FROM $TU WHERE verify_token = ?");
        $stmt->execute([hash('sha256', $token)]);
        $id = (int) $stmt->fetchColumn();
        if ($id) {
            $pdo->prepare("UPDATE $TU SET email_verified_at = NOW(), verify_token = NULL WHERE id = ?")->execute([$id]);
            redirect('login.php?msg=verified');
        }
    }
    $message = 'This confirmation link is not valid any more. If your email is already confirmed, just sign in.';
} elseif (isset($_GET['resend'])) {
    $email = strtolower(clean($_GET['resend']));
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_valid()) {
        if (valid_email($email) && throttle('resend', 3, 60)) {
            $stmt = $pdo->prepare("SELECT id FROM $TU WHERE email = ? AND email_verified_at IS NULL");
            $stmt->execute([$email]);
            $id = (int) $stmt->fetchColumn();
            if ($id) {
                $hash = null;
                $token = new_token($hash);
                $pdo->prepare("UPDATE $TU SET verify_token = ? WHERE id = ?")->execute([$hash, $id]);
                send_mail($email, 'Confirm your email for ' . setting('site_name'),
                    "Hi,\n\nConfirm your email to start using your link page:\n\n"
                    . site_url() . '/admin/verify.php?token=' . $token . "\n\nIf you didn't sign up, you can ignore this email.\n");
            }
        }
        $ok = true;
        $message = 'If that account still needs confirming, a new link is on its way. Check your inbox and spam folder.';
    }
} else {
    redirect('login.php');
}

$pageTitle = 'Confirm your email';
require __DIR__ . '/../app/auth_header.php';
?>
    <h1 class="auth-title">Confirm your email</h1>
    <?php if ($message !== ''): ?>
        <div class="alert <?php echo $ok ? 'ok' : 'error'; ?>"><?php echo e($message); ?></div>
    <?php else: ?>
        <form method="post">
            <?php echo csrf_field(); ?>
            <p class="muted" style="text-align:center">Send a new confirmation link to <strong><?php echo e($email); ?></strong>?</p>
            <button type="submit" class="btn primary block">Send the link</button>
        </form>
    <?php endif; ?>
    <p class="auth-links"><a href="login.php">Back to sign in</a></p>
<?php require __DIR__ . '/../app/auth_footer.php'; ?>
