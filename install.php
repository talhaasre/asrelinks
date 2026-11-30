<?php
// install.php
// One-page web installer: checks the server, tests the database, writes the
// config file, creates the tables and the first admin account.
// Once the config file exists this page refuses to run again.

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/schema.php';

security_headers();
lp_start_session();

// A config file that already has an admin account means the site is set up.
// A config file written by hand (no tables or admin yet) lets the installer
// finish the job: it then only asks for the admin account.
$finishOnly = false;
if (lp_installed()) {
    $hasAdmin = false;
    try {
        $hasAdmin = (int) db()->query("SELECT COUNT(*) FROM " . t('users'))->fetchColumn() > 0;
    } catch (PDOException $ex) {
        $hasAdmin = false; // tables not created yet
    }
    if ($hasAdmin) {
        lp_fail('AsreLinks is already installed. <a href="admin/">Go to the admin</a>.<br><br>'
            . 'To install again, delete the config file first.', 403);
    }
    $finishOnly = true;
}

/** Is $dir outside the folder the web server publishes? */
function lp_outside_web_root($dir)
{
    $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $parent = realpath(dirname($dir));
    if (!$docRoot || !$parent) {
        return false;
    }
    $docRoot = rtrim($docRoot, '/\\') . DIRECTORY_SEPARATOR;
    return strpos(rtrim($parent, '/\\') . DIRECTORY_SEPARATOR, $docRoot) !== 0;
}

/** Where the config and uploads will go: [configFile, uploadsDir, isPrivate]. */
function lp_install_targets()
{
    $private = LP_PRIVATE_DIR;
    if (lp_outside_web_root($private) && (is_dir($private) ? is_writable($private) : is_writable(dirname($private)))) {
        return [$private . '/asrelinks-config.php', $private . '/asrelinks-uploads', true];
    }
    return [LP_ROOT . '/config/config.php', LP_ROOT . '/storage/uploads', false];
}

$checks = [
    ['PHP 7.4 or newer', version_compare(PHP_VERSION, '7.4', '>='), 'This server runs PHP ' . PHP_VERSION . '. Pick a newer version in your hosting panel.'],
    ['PDO MySQL extension', extension_loaded('pdo_mysql'), 'Enable "pdo_mysql" in your hosting panel (PHP extensions).'],
    ['Fileinfo extension', extension_loaded('fileinfo'), 'Enable "fileinfo" in your hosting panel (PHP extensions). It checks uploaded images.'],
    ['Mbstring extension', extension_loaded('mbstring'), 'Enable "mbstring" in your hosting panel (PHP extensions).'],
];
[$configFile, $uploadsDir, $isPrivate] = lp_install_targets();
if ($finishOnly) {
    $configFile = '';
    $uploadsDir = lp_config()['uploads_dir'];
    $isPrivate = false;
} else $checks[] = [
    'Can write the config file',
    is_writable(dirname($configFile)) || (!is_dir(dirname($configFile)) && is_writable(dirname(dirname($configFile)))),
    'Make the folder ' . dirname($configFile) . ' writable, or create the config file by hand from config/config.sample.php.',
];
$ready = !in_array(false, array_column($checks, 1), true);

$form = [
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'table_prefix' => 'lp_',
    'site_url' => site_url(),
    'site_name' => 'AsreLinks',
    'timezone' => $finishOnly && lp_config()['timezone'] !== '' ? lp_config()['timezone'] : date_default_timezone_get(),
    'admin_user' => 'admin',
    'admin_email' => '',
    'allow_signup' => '',
];
$errors = [];
$done = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $ready) {
    foreach ($form as $k => $v) {
        $form[$k] = clean($_POST[$k] ?? '');
    }
    if ($finishOnly) {
        // Database and site come from the hand-written config file.
        $c = lp_config();
        foreach (['db_host', 'db_port', 'db_name', 'db_user', 'table_prefix'] as $k) {
            $form[$k] = (string) $c[$k];
        }
        $form['site_url'] = $c['site_url'] !== '' ? $c['site_url'] : site_url();
        $_POST['db_pass'] = $c['db_pass'];
        $form['timezone'] = $c['timezone'] !== '' ? $c['timezone'] : date_default_timezone_get();
    }
    $dbPass = (string) ($_POST['db_pass'] ?? '');
    $adminPass = (string) ($_POST['admin_pass'] ?? '');

    if (!csrf_valid()) {
        $errors[] = 'Your session expired. Please submit the form again.';
    }
    if ($form['db_name'] === '' || $form['db_user'] === '') {
        $errors[] = 'Enter the database name and user.';
    }
    if (!preg_match('/^[0-9]{1,5}$/', $form['db_port'])) {
        $errors[] = 'The database port must be a number (usually 3306).';
    }
    if (!preg_match('/^[a-z][a-z0-9_]{0,19}$/i', $form['table_prefix'])) {
        $errors[] = 'The table prefix can use letters, numbers and _ (e.g. lp_).';
    }
    $form['site_url'] = rtrim($form['site_url'], '/');
    if (!preg_match('#^https?://[^\s/]+(/[^\s]*)?$#i', $form['site_url'])) {
        $errors[] = 'The site address must start with http:// or https://.';
    }
    if (!in_array($form['timezone'], timezone_identifiers_list(), true)) {
        $errors[] = 'Pick a time zone from the list.';
    }
    $form['admin_email'] = strtolower($form['admin_email']);
    if (!valid_email($form['admin_email'])) {
        $errors[] = 'Enter a valid admin email (used for password resets and test emails).';
    }
    if (!preg_match('/^[A-Za-z0-9_.@-]{3,50}$/', $form['admin_user'])) {
        $errors[] = 'The admin username needs 3 to 50 letters, numbers or . _ @ -';
    }
    if (strlen($adminPass) < 10) {
        $errors[] = 'The admin password needs at least 10 characters.';
    } elseif ($adminPass !== (string) ($_POST['admin_pass2'] ?? '')) {
        $errors[] = 'The two admin passwords do not match.';
    }

    $pdo = null;
    if (!$errors) {
        try {
            $pdo = new PDO(
                'mysql:host=' . $form['db_host'] . ';port=' . $form['db_port'] . ';dbname=' . $form['db_name'] . ';charset=utf8mb4',
                $form['db_user'],
                $dbPass,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]
            );
        } catch (PDOException $ex) {
            $errors[] = 'Could not connect to the database: ' . $ex->getMessage();
        }
    }

    if (!$errors && $pdo) {
        try {
            date_default_timezone_set($form['timezone']);
            try {
                $pdo->exec("SET time_zone = " . $pdo->quote((new DateTime())->format('P')));
            } catch (PDOException $ex) {
                // Not allowed on some hosts; fine.
            }
            lp_migrate($pdo, $form['table_prefix']);
            $p = $form['table_prefix'];

            $exists = $pdo->prepare("SELECT id FROM {$p}users WHERE username = ?");
            $exists->execute([$form['admin_user']]);
            $hash = password_hash($adminPass, PASSWORD_DEFAULT);
            if ($exists->fetchColumn()) {
                $pdo->prepare("UPDATE {$p}users SET password = ?, email = ?, role = 'admin', status = 'active', email_verified_at = NOW() WHERE username = ?")
                    ->execute([$hash, $form['admin_email'], $form['admin_user']]);
            } else {
                $pdo->prepare("INSERT INTO {$p}users (username, email, password, role, status, email_verified_at) VALUES (?, ?, ?, 'admin', 'active', NOW())")
                    ->execute([$form['admin_user'], $form['admin_email'], $hash]);
            }
            $pdo->prepare("INSERT INTO {$p}settings (name, value) VALUES ('allow_signup', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
                ->execute([$form['allow_signup'] === '1' ? '1' : '0']);
            $pdo->prepare("INSERT INTO {$p}settings (name, value) VALUES ('site_name', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
                ->execute([mb_substr($form['site_name'] !== '' ? $form['site_name'] : 'AsreLinks', 0, 80)]);

            if ($finishOnly) {
                $done = true;
                unset($_SESSION['lp_csrf']);
                throw new LogicException('finish-only');
            }
            $config = [
                'db_host' => $form['db_host'],
                'db_port' => $form['db_port'],
                'db_name' => $form['db_name'],
                'db_user' => $form['db_user'],
                'db_pass' => $dbPass,
                'table_prefix' => $form['table_prefix'],
                'site_url' => $form['site_url'],
                'uploads_dir' => $uploadsDir,
                'max_upload_mb' => 8,
                'timezone' => $form['timezone'],
            ];

            foreach ([dirname($configFile), $uploadsDir] as $dir) {
                if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
                    throw new RuntimeException('Could not create the folder ' . $dir);
                }
            }
            if ($isPrivate && !is_file(dirname($configFile) . '/.htaccess')) {
                @file_put_contents(dirname($configFile) . '/.htaccess', "Require all denied\n");
            }
            $php = "<?php\n// AsreLinks configuration, written by install.php on " . date('Y-m-d H:i') . ".\n"
                . "// See config/config.sample.php for what each setting does.\n\nreturn " . var_export($config, true) . ";\n";
            if (@file_put_contents($configFile, $php, LOCK_EX) === false) {
                throw new RuntimeException('Could not write ' . $configFile);
            }
            @chmod($configFile, 0640);
            $done = true;
            unset($_SESSION['lp_csrf']);
        } catch (LogicException $ex) {
            // Finished a hand-written config: nothing more to write.
        } catch (Throwable $ex) {
            $errors[] = 'Setup failed: ' . $ex->getMessage();
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Install AsreLinks</title>
    <link rel="stylesheet" href="assets/admin.css?v=<?php echo LP_VERSION; ?>">
</head>
<body class="auth">
<main class="auth-card wide">
    <h1 class="brand-title">Install AsreLinks</h1>

    <?php if ($done): ?>
        <div class="alert ok">Done. AsreLinks is installed.</div>
        <?php if ($configFile !== ''): ?>
        <p>Config saved to <code><?php echo e($configFile); ?></code><?php echo $isPrivate ? ' (outside the web root).' : '.'; ?><br>
           Uploads will be stored in <code><?php echo e($uploadsDir); ?></code>.</p>
        <?php endif; ?>
        <p class="muted">This installer is now locked. You can delete <code>install.php</code> from the server if you like.</p>
        <p><a class="btn primary" href="admin/login.php">Go to the admin and sign in</a></p>
    <?php else: ?>
        <h2>1. Server check</h2>
        <ul class="checks">
            <?php foreach ($checks as [$label, $ok, $help]): ?>
                <li class="<?php echo $ok ? 'ok' : 'bad'; ?>"><?php echo $ok ? '✓' : '✗'; ?> <?php echo e($label); ?>
                    <?php if (!$ok): ?><br><small><?php echo e($help); ?></small><?php endif; ?></li>
            <?php endforeach; ?>
        </ul>

        <?php foreach ($errors as $err): ?>
            <div class="alert error"><?php echo e($err); ?></div>
        <?php endforeach; ?>

        <?php if ($ready): ?>
        <form method="post" autocomplete="off">
            <?php echo csrf_field(); ?>
            <?php if ($finishOnly): ?>
            <div class="alert ok">Found your config file. Create the admin account to finish.</div>
            <?php else: ?>
            <h2>2. Database</h2>
            <p class="muted">Create an empty MySQL database and user in your hosting panel first (on Hostinger: hPanel → Databases → MySQL Databases).</p>
            <div class="row">
                <label>Database host<input name="db_host" value="<?php echo e($form['db_host']); ?>" required></label>
                <label class="narrow">Port<input name="db_port" value="<?php echo e($form['db_port']); ?>" required></label>
            </div>
            <div class="row">
                <label>Database name<input name="db_name" value="<?php echo e($form['db_name']); ?>" required></label>
                <label>Database user<input name="db_user" value="<?php echo e($form['db_user']); ?>" required></label>
            </div>
            <div class="row">
                <label>Database password<input type="password" name="db_pass"></label>
                <label class="narrow">Table prefix<input name="table_prefix" value="<?php echo e($form['table_prefix']); ?>" required></label>
            </div>

            <h2>3. Site</h2>
            <label>Site address<input name="site_url" value="<?php echo e($form['site_url']); ?>" required>
                <small>Short links will look like <?php echo e($form['site_url']); ?>/your-name</small></label>
            <div class="row">
                <label>Site name<input name="site_name" value="<?php echo e($form['site_name']); ?>" maxlength="80"></label>
                <label>Time zone
                    <select name="timezone">
                        <?php foreach (timezone_identifiers_list() as $tz): ?>
                            <option <?php echo $tz === $form['timezone'] ? 'selected' : ''; ?>><?php echo e($tz); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </div>

            <?php endif; ?>
            <h2><?php echo $finishOnly ? 'Admin account' : '4. Admin account'; ?></h2>
            <div class="row">
                <label>Username<input name="admin_user" value="<?php echo e($form['admin_user']); ?>" required autocomplete="off"></label>
                <label>Email<input type="email" name="admin_email" value="<?php echo e($form['admin_email']); ?>" required autocomplete="off"></label>
            </div>
            <div class="row">
                <label>Password<input type="password" name="admin_pass" minlength="10" required autocomplete="new-password"></label>
                <label>Password again<input type="password" name="admin_pass2" minlength="10" required autocomplete="new-password"></label>
            </div>

            <h2><?php echo $finishOnly ? 'Who can use it' : '5. Who can use it'; ?></h2>
            <label class="check"><input type="checkbox" name="allow_signup" value="1" <?php echo $form['allow_signup'] === '1' ? 'checked' : ''; ?>>
                Let visitors sign up and make their own link pages
                <small>Leave off if only you will make pages. You can change this later in Settings.</small></label>

            <?php if (!$finishOnly): ?>
            <p class="muted">The config file will be saved to <code><?php echo e($configFile); ?></code><?php echo $isPrivate ? ', outside the web root.' : ', which .htaccess blocks from the web.'; ?></p>
            <?php endif; ?>
            <button class="btn primary" type="submit">Install</button>
        </form>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
