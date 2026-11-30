<?php
// admin/settings.php
// Site-wide settings and the admin account (username and password).
require_once __DIR__ . '/../app/bootstrap.php';
$currentUser = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $op = (string) ($_POST['op'] ?? '');

    if ($op === 'site') {
        $name = mb_substr(clean($_POST['site_name'] ?? ''), 0, 80);
        $home = clean($_POST['home_page'] ?? '');
        $brandText = mb_substr(clean($_POST['branding_text'] ?? ''), 0, 80);
        $brandUrl = clean($_POST['branding_url'] ?? '');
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
        setting_save('site_name', $name !== '' ? $name : 'AsreLinks');
        setting_save('home_page', $home);
        setting_save('branding_text', $brandText);
        setting_save('branding_url', $brandUrl === '' ? '' : link_normalize_url($brandUrl));
        setting_save('stats_days_kept', (string) min(3650, max(30, $days)));
        flash('Settings saved.');
        redirect('settings.php');
    }

    if ($op === 'account') {
        $username = clean($_POST['username'] ?? '');
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $again = (string) ($_POST['new_password2'] ?? '');

        if (!password_verify($current, $currentUser['password'])) {
            flash_error('Your current password is not right.');
            redirect('settings.php#account');
        }
        if (!preg_match('/^[A-Za-z0-9_.@-]{3,50}$/', $username)) {
            flash_error('The username needs 3 to 50 letters, numbers or . _ @ -');
            redirect('settings.php#account');
        }
        $taken = $pdo->prepare("SELECT id FROM " . t('users') . " WHERE username = ? AND id <> ?");
        $taken->execute([$username, $currentUser['id']]);
        if ($taken->fetchColumn()) {
            flash_error('That username is already used.');
            redirect('settings.php#account');
        }
        $hash = $currentUser['password'];
        if ($new !== '') {
            if (strlen($new) < 10) {
                flash_error('The new password needs at least 10 characters.');
                redirect('settings.php#account');
            }
            if ($new !== $again) {
                flash_error('The two new passwords do not match.');
                redirect('settings.php#account');
            }
            $hash = password_hash($new, PASSWORD_DEFAULT);
        }
        $pdo->prepare("UPDATE " . t('users') . " SET username = ?, password = ? WHERE id = ?")->execute([$username, $hash, $currentUser['id']]);
        login_user(['id' => $currentUser['id'], 'username' => $username, 'password' => $hash]);
        flash($new !== '' ? 'Account saved. Your password was changed.' : 'Account saved.');
        redirect('settings.php#account');
    }

    if ($op === 'clear_stats') {
        $pdo->exec("DELETE FROM " . t('events'));
        flash('All views and clicks were deleted.');
        redirect('settings.php');
    }
    redirect('settings.php');
}

$pages = $pdo->query("SELECT slug, title FROM " . t('pages') . " ORDER BY title")->fetchAll();
$pageTitle = 'Settings';
require __DIR__ . '/../app/admin_header.php';
?>
    <div class="container" style="padding-top:32px; padding-bottom:60px;">
        <div class="admin-card">
            <div class="admin-card-header"><h3>Site</h3></div>
            <form method="post" class="lp-pad">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="site">
                <div class="form-row">
                    <div class="field">
                        <label>Site name</label>
                        <input type="text" name="site_name" maxlength="80" value="<?php echo e(setting('site_name')); ?>">
                        <p class="form-hint">Shown in the admin and on the plain home page.</p>
                    </div>
                    <div class="field">
                        <label>Home page</label>
                        <select name="home_page">
                            <option value="">None (a plain page with the site name)</option>
                            <?php foreach ($pages as $p): ?>
                                <option value="<?php echo e($p['slug']); ?>" <?php echo setting('home_page') === $p['slug'] ? 'selected' : ''; ?>><?php echo e($p['title']); ?> (/<?php echo e($p['slug']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <p class="form-hint">Show one of your link pages at <?php echo e(site_url()); ?>/</p>
                    </div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>Footer credit text</label>
                        <input type="text" name="branding_text" maxlength="80" value="<?php echo e(setting('branding_text')); ?>">
                        <p class="form-hint">Shown at the bottom of pages that have "Show the footer credit" ticked. Leave empty to show nothing.</p>
                    </div>
                    <div class="field">
                        <label>Footer credit link (optional)</label>
                        <input type="text" name="branding_url" maxlength="300" value="<?php echo e(setting('branding_url')); ?>" placeholder="https://example.com">
                    </div>
                </div>
                <div class="field" style="max-width:260px;">
                    <label>Keep stats for (days)</label>
                    <input type="number" name="stats_days_kept" min="30" max="3650" value="<?php echo e(setting('stats_days_kept')); ?>">
                    <p class="form-hint">Older views and clicks are removed automatically. Visitor IPs are kept for one day only, to stop count flooding.</p>
                </div>
                <button type="submit" class="btn btn-primary">Save settings</button>
            </form>
        </div>

        <div class="admin-card" id="account">
            <div class="admin-card-header"><h3>Your account</h3></div>
            <form method="post" class="lp-pad" autocomplete="off">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="account">
                <div class="form-row">
                    <div class="field">
                        <label>Username</label>
                        <input type="text" name="username" value="<?php echo e($currentUser['username']); ?>" required autocomplete="username">
                    </div>
                    <div class="field">
                        <label>Current password *</label>
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label>New password</label>
                        <input type="password" name="new_password" minlength="10" autocomplete="new-password">
                        <p class="form-hint">At least 10 characters. Leave empty to keep the current one.</p>
                    </div>
                    <div class="field">
                        <label>New password again</label>
                        <input type="password" name="new_password2" minlength="10" autocomplete="new-password">
                    </div>
                </div>
                <button type="submit" class="btn btn-primary">Save account</button>
            </form>
        </div>

        <div class="admin-card">
            <div class="admin-card-header"><h3>Reset stats</h3></div>
            <form method="post" class="lp-pad" onsubmit="return confirm('Delete all views and clicks for every page? This cannot be undone.')">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="op" value="clear_stats">
                <p class="lp-muted" style="margin-bottom:10px;">Deletes every recorded view and click. Pages and links are kept.</p>
                <button type="submit" class="btn btn-danger-sm">Delete all stats</button>
            </form>
        </div>
    </div>
<?php require __DIR__ . '/../app/admin_footer.php'; ?>
