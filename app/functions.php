<?php
// app/functions.php
// General helpers: escaping, URLs, settings, sessions, CSRF, login and uploads.

/** Escape a value for HTML output. */
function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** Trim a form value and strip null bytes. Escaping happens on output with e(). */
function clean($value)
{
    if (is_array($value)) {
        return '';
    }
    return trim(str_replace(chr(0), '', (string) $value));
}

/* --------------------------------------------------------------------------
 * Addresses
 * ------------------------------------------------------------------------ */

function lp_is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443');
}

/** Folder the app is installed in, as seen from the browser ("" or "/links"). */
function lp_base_path()
{
    $docRoot = realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $root = realpath(LP_ROOT);
    if ($docRoot && $root && strpos($root, $docRoot) === 0) {
        $path = str_replace('\\', '/', substr($root, strlen($docRoot)));
        return rtrim($path, '/');
    }
    return '';
}

/** Public address of the install, without a trailing slash. */
function site_url()
{
    $config = lp_config();
    if ($config && $config['site_url'] !== '') {
        return rtrim($config['site_url'], '/');
    }
    $host = preg_replace('/[^a-z0-9.\-:\[\]]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    return (lp_is_https() ? 'https' : 'http') . '://' . $host . lp_base_path();
}

/* --------------------------------------------------------------------------
 * Settings (key/value table, editable in Admin -> Settings)
 * ------------------------------------------------------------------------ */

function setting_defaults()
{
    return [
        'site_name' => 'AsreLinks',
        'home_page' => '',               // slug shown at the site's home address, or '' for a plain home
        'branding_text' => 'Powered by Asresoft.com',
        'branding_url' => 'https://asresoft.com/?utm_source=asrelinks&utm_medium=referral',
        'stats_days_kept' => '730',      // older stats are removed automatically
        'allow_signup' => '0',           // let visitors create their own account
        'require_verification' => '1',   // new accounts must confirm their email first
        'max_pages' => '3',              // pages each normal user may create (0 = no limit)
        'users_can_hide_branding' => '0', // let normal users switch off the footer credit
        'mail_from' => '',               // sender address for account emails, e.g. no-reply@example.com
    ];
}

function setting($key)
{
    static $cache = null;
    if ($cache === null) {
        $cache = setting_defaults();
        try {
            foreach (db()->query("SELECT name, value FROM " . t('settings'))->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $v) {
                $cache[$k] = $v;
            }
        } catch (PDOException $ex) {
            // Table missing during an upgrade: fall back to defaults.
        }
    }
    return (string) ($cache[$key] ?? '');
}

function setting_save($key, $value)
{
    db()->prepare("INSERT INTO " . t('settings') . " (name, value) VALUES (?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([$key, (string) $value]);
}

/* --------------------------------------------------------------------------
 * Admin session, CSRF and login
 * ------------------------------------------------------------------------ */

function lp_start_session()
{
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }
    session_name('lp_admin');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => (lp_base_path() ?: '') . '/',
        'secure' => lp_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

function is_logged_in()
{
    return !empty($_SESSION['lp_user_id']);
}

function csrf_token()
{
    if (empty($_SESSION['lp_csrf'])) {
        $_SESSION['lp_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['lp_csrf'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function csrf_valid()
{
    $sent = $_POST['csrf_token'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

function security_headers()
{
    if (headers_sent()) {
        return;
    }
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');
}

/** The signed-in user's row (cached for the request), or null. */
function current_user()
{
    static $user = false;
    if ($user !== false) {
        return $user;
    }
    $user = null;
    if (!empty($_SESSION['lp_user_id'])) {
        $stmt = db()->prepare("SELECT * FROM " . t('users') . " WHERE id = ?");
        $stmt->execute([(int) $_SESSION['lp_user_id']]);
        $user = $stmt->fetch() ?: null;
    }
    return $user;
}

function is_admin()
{
    $user = current_user();
    return $user !== null && $user['role'] === 'admin';
}

/**
 * Dashboard pages: must be signed in with an active account, and every POST
 * must carry the CSRF token. Returns the user's row.
 */
function require_login()
{
    lp_start_session();
    security_headers();
    if (!is_logged_in()) {
        redirect('login.php');
    }
    require_once __DIR__ . '/schema.php';
    lp_upgrade_if_needed();
    $user = current_user();
    // Sign out sessions whose user was deleted or blocked, or whose password changed.
    if (!$user || $user['status'] !== 'active'
        || !hash_equals((string) ($_SESSION['lp_pw'] ?? ''), substr(hash('sha256', $user['password']), 0, 16))) {
        $_SESSION = [];
        session_destroy();
        redirect('login.php');
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !csrf_valid()) {
        http_response_code(403);
        exit('Your session expired or the request could not be verified. Go back, reload the page and try again.');
    }
    return $user;
}

/** Super-admin only screens. */
function require_admin()
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Only the site admin can open this page.');
    }
    return $user;
}

/** Marks the session as logged in as $user. */
function login_user(array $user)
{
    session_regenerate_id(true);
    $_SESSION['lp_user_id'] = (int) $user['id'];
    $_SESSION['lp_pw'] = substr(hash('sha256', $user['password']), 0, 16);
    unset($_SESSION['lp_csrf']);
}

/**
 * Simple per-IP rate limit. Returns false when $action was done $limit times
 * in the last $minutes; otherwise records it and returns true.
 */
function throttle($action, $limit, $minutes)
{
    $pdo = db();
    $ip = client_ip();
    $pdo->prepare("DELETE FROM " . t('throttle') . " WHERE created_at < (NOW() - INTERVAL 1 DAY)")->execute();
    $count = $pdo->prepare("SELECT COUNT(*) FROM " . t('throttle') . " WHERE action = ? AND ip = ? AND created_at > (NOW() - INTERVAL " . (int) $minutes . " MINUTE)");
    $count->execute([$action, $ip]);
    if ((int) $count->fetchColumn() >= $limit) {
        return false;
    }
    $pdo->prepare("INSERT INTO " . t('throttle') . " (action, ip) VALUES (?, ?)")->execute([$action, $ip]);
    return true;
}

/** A long random token for email links. The database stores only its hash. */
function new_token(&$hash)
{
    $token = bin2hex(random_bytes(32));
    $hash = hash('sha256', $token);
    return $token;
}

/** Plain-text email through PHP's mail(), which shared hosts like Hostinger support. */
function send_mail($to, $subject, $body)
{
    $from = setting('mail_from');
    if ($from === '' || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
        $host = preg_replace('/^www\./', '', (string) parse_url(site_url(), PHP_URL_HOST));
        $from = 'no-reply@' . ($host !== '' ? $host : 'localhost');
    }
    $name = str_replace(["\r", "\n", '"'], '', setting('site_name'));
    $headers = [
        'From: "' . $name . '" <' . $from . '>',
        'Reply-To: ' . $from,
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
        'Content-Transfer-Encoding: 8bit',
    ];
    $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $ok = @mail($to, $subject, $body, implode("\r\n", $headers), '-f' . $from);
    if (!$ok) {
        error_log('AsreLinks: mail() failed for ' . $to);
    }
    return $ok;
}

function valid_email($email)
{
    return is_string($email) && strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

function client_ip()
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function flash($message, $type = 'ok')
{
    $_SESSION['lp_flash'][] = [$type, $message];
}

function take_flashes()
{
    $all = $_SESSION['lp_flash'] ?? [];
    unset($_SESSION['lp_flash']);
    return $all;
}

function redirect($url)
{
    header('Location: ' . $url);
    exit;
}

/** "Summer Sale 2026!" -> "summer-sale-2026" */
function slugify($text)
{
    $text = (string) $text;
    if (function_exists('iconv')) {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if ($converted !== false) {
            $text = $converted;
        }
    }
    $text = strtolower(preg_replace('/[^A-Za-z0-9]+/', '-', $text));
    return trim(preg_replace('/-+/', '-', $text), '-');
}

/* --------------------------------------------------------------------------
 * Uploads
 *
 * Images are saved with a random name and our own extension, in a folder
 * that is not served directly (see .htaccess and storage/.htaccess). Visitors
 * get them only through media.php, which re-checks the type.
 * The database stores "<folder>/<file>", e.g. "pages/3f9a...c1.webp".
 * ------------------------------------------------------------------------ */

function upload_folders()
{
    return ['pages', 'items'];
}

function allowed_image_types()
{
    return ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];
}

/** Store one uploaded image. Returns "<folder>/<file>" or null (reason in $error). */
function upload_image($file, $folder, &$error = null)
{
    $error = null;
    if (!in_array($folder, upload_folders(), true) || !isset($file['error']) || is_array($file['error'])) {
        $error = 'Invalid upload.';
        return null;
    }
    if ($file['error'] === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        $error = in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'The image is larger than the server allows.'
            : 'The upload failed. Please try again.';
        return null;
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        $error = 'Invalid upload.';
        return null;
    }
    $maxMb = max(1, (int) lp_config()['max_upload_mb']);
    if ($file['size'] <= 0 || $file['size'] > $maxMb * 1024 * 1024) {
        $error = 'Images must be smaller than ' . $maxMb . ' MB.';
        return null;
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $types = allowed_image_types();
    if (!isset($types[$mime])) {
        $error = 'Only JPG, PNG, WebP or GIF images are allowed.';
        return null;
    }
    $info = @getimagesize($file['tmp_name']);
    if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] > 12000 || $info[1] > 12000) {
        $error = 'The file is not a valid image.';
        return null;
    }
    $dir = lp_config()['uploads_dir'] . '/' . $folder;
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('AsreLinks: cannot create upload folder ' . $dir);
        $error = 'The server could not save the file. Check that the uploads folder is writable.';
        return null;
    }
    $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) {
        $error = 'The server could not save the file. Check that the uploads folder is writable.';
        return null;
    }
    @chmod($dir . '/' . $name, 0644);
    return $folder . '/' . $name;
}

/** Absolute file path for a stored reference, or null if malformed or missing. */
function upload_path($ref)
{
    if (!is_string($ref) || !preg_match('#^([a-z]+)/([a-f0-9]{32}\.(?:jpg|png|webp|gif))$#', $ref, $m)) {
        return null;
    }
    if (!in_array($m[1], upload_folders(), true)) {
        return null;
    }
    $path = lp_config()['uploads_dir'] . '/' . $m[1] . '/' . $m[2];
    return is_file($path) ? $path : null;
}

/** Public address of a stored image. */
function media_url($ref)
{
    $ref = (string) $ref;
    return $ref === '' ? '' : site_url() . '/media.php?f=' . rawurlencode($ref);
}

function delete_upload($ref)
{
    $path = upload_path((string) $ref);
    if ($path !== null) {
        @unlink($path);
    }
}

/**
 * Save a newly uploaded image from form field $field, replacing $existing.
 * On a rejected upload the old image is kept and the reason is flashed.
 */
function replace_upload($field, $folder, $existing)
{
    if (empty($_FILES[$field]) || ($_FILES[$field]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return (string) $existing;
    }
    $error = null;
    $ref = upload_image($_FILES[$field], $folder, $error);
    if ($ref === null) {
        flash($error ?: 'The image could not be uploaded.', 'error');
        return (string) $existing;
    }
    if ($existing && $existing !== $ref) {
        delete_upload($existing);
    }
    return $ref;
}

function flash_error($message)
{
    flash($message, 'error');
}
