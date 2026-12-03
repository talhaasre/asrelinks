<?php
// admin/signup.php
// Free sign-up: email, password and the short link for the first page.
require_once __DIR__ . '/../app/bootstrap.php';
require_once __DIR__ . '/../app/schema.php';

if (!lp_installed()) {
    redirect('../install.php');
}
lp_start_session();
security_headers();
lp_upgrade_if_needed();
if (is_logged_in() && current_user()) {
    auth_already_signed_in('signup');
}
if (setting('allow_signup') !== '1') {
    lp_fail('Sign-up is closed on this site. <a href="login.php">Sign in</a> if you already have an account.', 403);
}

$pdo = db();
$form = ['email' => '', 'name' => '', 'slug' => strtolower(clean($_GET['slug'] ?? ''))];
$errors = [];
$sentTo = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $form['email'] = strtolower(clean($_POST['email'] ?? ''));
    $form['name'] = mb_substr(clean($_POST['name'] ?? ''), 0, 120);
    $form['slug'] = strtolower(clean($_POST['slug'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    } elseif (clean($_POST['website'] ?? '') !== '') {
        $errors[] = 'Something went wrong. Please try again.'; // honeypot filled in: a bot
    }
    if (!valid_email($form['email'])) {
        $errors[] = 'Enter a valid email address.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'The password needs at least 8 characters.';
    }
    if ($form['name'] === '') {
        $errors[] = 'Enter a name for your page.';
    }
    if ($form['slug'] === '') {
        $form['slug'] = substr(slugify($form['name']), 0, 60);
    }
    if (!link_slug_valid($form['slug']) || link_slug_reserved($form['slug'])) {
        $errors[] = 'Your link can use lowercase letters, numbers and dashes (2 to 60 characters).';
    } else {
        $taken = $pdo->prepare("SELECT 1 FROM " . t('pages') . " WHERE slug = ?");
        $taken->execute([$form['slug']]);
        if ($taken->fetchColumn()) {
            $errors[] = 'The link /' . $form['slug'] . ' is already taken. Try another.';
        }
    }
    if (!$errors) {
        $exists = $pdo->prepare("SELECT 1 FROM " . t('users') . " WHERE email = ? OR username = ?");
        $exists->execute([$form['email'], $form['email']]);
        if ($exists->fetchColumn()) {
            $errors[] = 'There is already an account with this email. Sign in, or reset your password.';
        }
    }
    if (!$errors && !throttle('signup', 5, 60)) {
        $errors[] = 'Too many sign-ups from your network. Please try again in an hour.';
    }

    if (!$errors) {
        $needsVerify = setting('require_verification') === '1';
        $tokenHash = null;
        $token = $needsVerify ? new_token($tokenHash) : '';
        $pdo->beginTransaction();
        try {
            $pdo->prepare("INSERT INTO " . t('users') . " (username, email, password, role, status, email_verified_at, verify_token) VALUES (?, ?, ?, 'user', 'active', ?, ?)")
                ->execute([$form['email'], $form['email'], password_hash($password, PASSWORD_DEFAULT), $needsVerify ? null : date('Y-m-d H:i:s'), $tokenHash]);
            $userId = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO " . t('pages') . " (user_id, slug, title) VALUES (?, ?, ?)")->execute([$userId, $form['slug'], $form['name']]);
            $pageId = (int) $pdo->lastInsertId();
            $pdo->commit();
        } catch (PDOException $ex) {
            $pdo->rollBack();
            error_log('AsreLinks sign-up: ' . $ex->getMessage());
            $errors[] = 'That email or link was just taken. Please try again.';
        }
        if (!$errors) {
            if ($needsVerify) {
                send_mail($form['email'], 'Confirm your email for ' . setting('site_name'),
                    "Hi,\n\nThanks for signing up. Confirm your email to start using your link page:\n\n"
                    . site_url() . '/admin/verify.php?token=' . $token . "\n\n"
                    . "Your page will be at " . link_page_url($form['slug']) . "\n\n"
                    . "If you didn't sign up, you can ignore this email.\n");
                $sentTo = $form['email'];
            } else {
                $stmt = $pdo->prepare("SELECT * FROM " . t('users') . " WHERE id = ?");
                $stmt->execute([$userId]);
                login_user($stmt->fetch());
                flash('Welcome! Your page is ready. Add your first links below.');
                redirect('index.php?action=links&id=' . $pageId);
            }
        }
    }
}

$pageTitle = 'Create your free link page';
require __DIR__ . '/../app/auth_header.php';
?>
    <?php if ($sentTo !== ''): ?>
        <h1 class="auth-title">Check your email</h1>
        <div class="alert ok">We sent a confirmation link to <strong><?php echo e($sentTo); ?></strong>. Open it to start using your page.</div>
        <p class="auth-links">No email after a few minutes? Check spam, or <a href="verify.php?resend=<?php echo e(rawurlencode($sentTo)); ?>">send it again</a>.</p>
    <?php else: ?>
        <h1 class="auth-title">Create your free link page</h1>
        <?php foreach ($errors as $err): ?><div class="alert error"><?php echo e($err); ?></div><?php endforeach; ?>
        <form method="post" action="signup.php" autocomplete="on">
            <?php echo csrf_field(); ?>
            <label>Page name<input type="text" name="name" maxlength="120" required value="<?php echo e($form['name']); ?>" placeholder="e.g. Sunrise Bakery"></label>
            <label>Your link
                <span class="slug-field"><span><?php echo e(preg_replace('#^https?://#', '', site_url())); ?>/</span><input type="text" name="slug" maxlength="60" value="<?php echo e($form['slug']); ?>" placeholder="sunrise-bakery" pattern="[a-z0-9][a-z0-9\-]*[a-z0-9]"></span>
                <span class="hint">Lowercase letters, numbers and dashes. Leave empty to make it from the name.</span>
            </label>
            <label>Email<input type="email" name="email" required autocomplete="email" value="<?php echo e($form['email']); ?>"></label>
            <label>Password<input type="password" name="password" minlength="8" required autocomplete="new-password"><span class="hint">At least 8 characters.</span></label>
            <div class="hp" aria-hidden="true"><label>Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
            <button type="submit" class="btn primary block">Create my page</button>
        </form>
        <p class="auth-links">Already have an account? <a href="login.php">Sign in</a></p>
    <?php endif; ?>
<?php require __DIR__ . '/../app/auth_footer.php'; ?>
