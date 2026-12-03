<?php
// admin/settings.php
// Everyone: their own account (email and password, delete account).
// Admin only: site-wide settings, sign-up rules and resetting stats.
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_login();
$isAdmin = $currentUser['role'] === 'admin';
$pdo = db();
$TU = t('users');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string) ($_POST['op'] ?? '');

    if ($op === 'site' && $isAdmin) {
        $name = mb_substr(clean($_POST['site_name'] ?? ''), 0, 80);
        $home = clean($_POST['home_page'] ?? '');
        $brandText = mb_substr(clean($_POST['branding_text'] ?? ''), 0, 80);
        $brandUrl = clean($_POST['branding_url'] ?? '');
        $mailFrom = strtolower(clean($_POST['mail_from'] ?? ''));
        $days = (int) ($_POST['stats_days_kept'] ?? 730);

        if ($home !== '') {
            $exists = $pdo->prepare("SELECT 1 FROM " . t('pages') . " WHERE slug = ?");
            $exists->execute([$home]);
            if (!$exists->fetchColumn()) {
                $home = '';
            }
        }
        if ($brandUrl !== '' && link_normalize_url($brandUrl) === '') {
            flash_error('The credit link must be a web address (https://...).');
            redirect('settings.php');
        }
        if ($mailFrom !== '' && !valid_email($mailFrom)) {
            flash_error('The sender email is not a valid address.');
            redirect('settings.php');
        }
        setting_save('site_name', $name !== '' ? $name : 'AsreLinks');
        setting_save('home_page', $home);
        setting_save('branding_text', $brandText);
        setting_save('branding_url', $brandUrl === '' ? '' : link_normalize_url($brandUrl));
        setting_save('stats_days_kept', (string) min(3650, max(30, $days)));
        setting_save('allow_signup', isset($_POST['allow_signup']) ? '1' : '0');
        setting_save('require_verification', isset($_POST['require_verification']) ? '1' : '0');
        setting_save('users_can_hide_branding', isset($_POST['users_can_hide_branding']) ? '1' : '0');
        setting_save('max_pages', (string) min(1000, max(0, (int) ($_POST['max_pages'] ?? 1))));
        setting_save('max_links', (string) min(1000, max(0, (int) ($_POST['max_links'] ?? 20))));
        setting_save('mail_from', $mailFrom);
        flash('Settings saved.');
        redirect('settings.php');
    }

    if ($op === 'test_mail' && $isAdmin) {
        $to = (string) ($currentUser['email'] ?? '');
        if (!valid_email($to)) {
            flash_error('Add an email to your account first, then send the test.');
        } elseif (send_mail($to, 'Test email from ' . setting('site_name'), "This is a test. Account emails (sign-up and password reset) will look like this.\n")) {
            flash('Test email sent to ' . $to . '. Check the inbox and the spam folder.');
        } else {
            flash_error('The server could not send the email. Check that PHP mail is enabled for your hosting plan, and set a sender address on your own domain.');
        }
        redirect('settings.php');
    }

    if ($op === 'account') {
        $email = strtolower(clean($_POST['email'] ?? ''));
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $again = (string) ($_POST['new_password2'] ?? '');

        if (!password_verify($current, $currentUser['password'])) {
            flash_error('Your current password is not right.');
            redirect('settings.php#account');
        }
        if (!valid_email($email) && !($isAdmin && $email === '')) {
            flash_error('Enter a valid email address.');
            redirect('settings.php#account');
        }
        if ($email !== '') {
            $taken = $pdo->prepare("SELECT id FROM $TU WHERE (email = ? OR username = ?) AND id <> ?");
            $taken->execute([$email, $email, $currentUser['id']]);
            if ($taken->fetchColumn()) {
                flash_error('That email is already used by another account.');
                redirect('settings.php#account');
            }
        }
        $hash = $currentUser['password'];
        if ($new !== '') {
            if (strlen($new) < 8) {
                flash_error('The new password needs at least 8 characters.');
                redirect('settings.php#account');
            }
            if ($new !== $again) {
                flash_error('The two new passwords do not match.');
                redirect('settings.php#account');
            }
            $hash = password_hash($new, PASSWORD_DEFAULT);
        }
        // Normal users sign in with their email, so it doubles as the username.
        $username = $isAdmin ? $currentUser['username'] : $email;
        $pdo->prepare("UPDATE $TU SET email = ?, username = ?, password = ? WHERE id = ?")
            ->execute([$email === '' ? null : $email, $username, $hash, $currentUser['id']]);
        login_user(['id' => $currentUser['id'], 'password' => $hash]);
        flash($new !== '' ? 'Account saved. Your password was changed.' : 'Account saved.');
        redirect('settings.php#account');
    }

    if ($op === 'delete_account' && !$isAdmin) {
        if (!password_verify((string) ($_POST['current_password'] ?? ''), $currentUser['password'])) {
            flash_error('Your password is not right, so the account was not deleted.');
            redirect('settings.php#delete');
        }
        delete_user_and_pages((int) $currentUser['id']);
        $_SESSION = [];
        session_destroy();
        redirect('login.php');
    }

    if ($op === 'clear_stats' && $isAdmin) {
        $pdo->exec("DELETE FROM " . t('events'));
        flash('All views and clicks were deleted.');
        redirect('settings.php');
    }
    redirect('settings.php');
}

$pages = $isAdmin ? $pdo->query("SELECT slug, title FROM " . t('pages') . " ORDER BY title")->fetchAll() : [];
$pageTitle = $isAdmin ? 'Settings' : 'Account';
require __DIR__ . '/../app/admin_header.php';
$check = function ($key) {
    return setting($key) === '1' ? 'checked' : '';
};
?>
    <div class="container" style="padding-top:32px; padding-bottom:60px;">
        <?php if ($isAdmin): ?>
        <div class="admin-card">
            <div class="admin-card-header"><h3>Site</h3></div>
            <form method="post" class="lp-pad">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="site">
                <div class="form-row">
                    <div class="field">
                        <label>Site name</label>
                        <input type="text" name="site_name" maxlength="80" value="<?php echo e(setting('site_name')); ?>">
                        <p class="form-hint">Shown on the home page, the sign-in screens and in emails.</p>
                    </div>
                    <div class="field">
                        <label>Home page</label>
                        <select name="home_page">
                            <option value="">The sign-up landing page (or a plain page when sign-up is off)</option>
                            <?php foreach ($pages as $p): ?>
                                <option value="<?php echo e($p['slug']); ?>" <?php echo setting('home_page') === $p['slug'] ? 'selected' : ''; ?>><?php echo e($p['title']); ?> (/<?php echo e($p['slug']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">What visitors see at <?php echo e(site_url()); ?>/</p>
                    </div>
                </div>

                <h4 class="lp-sub">Sign-up</h4>
                <div class="field" style="display:flex; gap:24px; flex-wrap:wrap;">
                    <label><input type="checkbox" name="allow_signup" value="1" <?php echo $check('allow_signup'); ?>> Anyone can create a free account</label>
                    <label><input type="checkbox" name="require_verification" value="1" <?php echo $check('require_verification'); ?>> New accounts must confirm their email</label>
                    <label><input type="checkbox" name="users_can_hide_branding" value="1" <?php echo $check('users_can_hide_branding'); ?>> Users may switch off the footer credit</label>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>Pages per user</label>
                        <input type="number" name="max_pages" min="0" max="1000" value="<?php echo e(setting('max_pages')); ?>">
                        <p class="form-hint">Usually 1: one profile page per account. 0 means no limit.</p>
                    </div>
                    <div class="field">
                        <label>Links per page</label>
                        <input type="number" name="max_links" min="0" max="1000" value="<?php echo e(setting('max_links')); ?>">
                        <p class="form-hint">0 means no limit. Admins have no limits, and you can change them per user on the Users screen.</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>Send account emails from</label>
                        <input type="email" name="mail_from" maxlength="190" value="<?php echo e(setting('mail_from')); ?>" placeholder="no-reply@<?php echo e(preg_replace('/^www\./', '', (string) parse_url(site_url(), PHP_URL_HOST))); ?>">
                        <p class="form-hint">Use an address on this site's domain, so emails don't land in spam.</p>
                    </div>
                </div>

                <h4 class="lp-sub">Footer credit and stats</h4>
                <div class="form-row">
                    <div class="field">
                        <label>Footer credit text</label>
                        <input type="text" name="branding_text" maxlength="80" value="<?php echo e(setting('branding_text')); ?>">
                        <p class="form-hint">Shown at the bottom of link pages. Leave empty to show nothing.</p>
                    </div>
                    <div class="field">
                        <label>Footer credit link (optional)</label>
                        <input type="text" name="branding_url" maxlength="300" value="<?php echo e(setting('branding_url')); ?>" placeholder="https://example.com">
                    </div>
                </div>
                <div class="field" style="max-width:260px;">
                    <label>Keep stats for (days)</label>
                    <input type="number" name="stats_days_kept" min="30" max="3650" value="<?php echo e(setting('stats_days_kept')); ?>">
                    <p class="form-hint">Older views and clicks are removed automatically. Visitor IPs are kept for one day only.</p>
                </div>
                <button type="submit" class="btn btn-primary">Save settings</button>
            </form>
            <form method="post" class="lp-pad" style="padding-top:0;">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="test_mail">
                <button type="submit" class="btn btn-outline-sm">Send me a test email</button>
            </form>
        </div>
        <?php endif; ?>

        <div class="admin-card" id="account">
            <div class="admin-card-header"><h3>Your account</h3></div>
            <form method="post" class="lp-pad" autocomplete="off">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="account">
                <div class="form-row">
                    <div class="field">
                        <label>Email<?php echo $isAdmin ? '' : ' *'; ?></label>
                        <input type="email" name="email" value="<?php echo e($currentUser['email'] ?? ''); ?>" <?php echo $isAdmin ? '' : 'required'; ?> autocomplete="email">
                        <?php if ($isAdmin): ?><p class="form-hint">You can also sign in with the username <strong><?php echo e($currentUser['username']); ?></strong>.</p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label>Current password *</label>
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>New password</label>
                        <input type="password" name="new_password" minlength="8" autocomplete="new-password">
                        <p class="form-hint">At least 8 characters. Leave empty to keep the current one.</p>
                    </div>
                    <div class="field">
                        <label>New password again</label>
                        <input type="password" name="new_password2" minlength="8" autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save account</button>
            </form>
        </div>

        <?php if ($isAdmin): ?>
        <div class="admin-card">
            <div class="admin-card-header"><h3>Reset stats</h3></div>
            <form method="post" class="lp-pad" onsubmit="return confirm('Delete all views and clicks for every page? This cannot be undone.')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="clear_stats">
                <p class="lp-muted" style="margin-bottom:10px;">Deletes every recorded view and click. Pages and links are kept.</p>
                <button type="submit" class="btn btn-danger-sm">Delete all stats</button>
            </form>
        </div>
        <?php else: ?>
        <div class="admin-card" id="delete">
            <div class="admin-card-header"><h3>Delete my account</h3></div>
            <form method="post" class="lp-pad" onsubmit="return confirm('Delete your account, all your pages, images and stats? This cannot be undone.')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="delete_account">
                <p class="lp-muted" style="margin-bottom:10px;">Removes your account and everything in it. Your short links will stop working.</p>
                <div class="field" style="max-width:320px;">
                    <label>Your password</label>
                    <input type="password" name="current_password" required autocomplete="current-password">
                </div>
                <button type="submit" class="btn btn-danger-sm">Delete my account</button>
            </form>
        </div>
        <?php endif; ?>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
