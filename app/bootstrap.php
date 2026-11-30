<?php
// app/bootstrap.php
// Finds the configuration, opens the database and starts the admin session.
// Every entry point (page.php, media.php, admin/*) loads this file.

if (defined('LP_ROOT')) {
    return;
}

define('LP_VERSION', '1.0.0');
define('LP_ROOT', dirname(__DIR__));
// On shared hosting the web root is usually public_html. A "private" folder
// next to it is not reachable from the web, so config and uploads go there.
define('LP_PRIVATE_DIR', dirname(LP_ROOT) . '/private');

/** Places the config file may live, most private first. */
function lp_config_candidates()
{
    return array_values(array_filter([
        getenv('ASRELINKS_CONFIG') ?: null,
        LP_PRIVATE_DIR . '/asrelinks-config.php',
        LP_ROOT . '/config/config.php',
    ]));
}

/** The loaded configuration, or null when the app is not installed yet. */
function lp_config()
{
    static $config = false;
    if ($config !== false) {
        return $config;
    }
    $config = null;
    foreach (lp_config_candidates() as $file) {
        if (is_file($file) && is_readable($file)) {
            $loaded = require $file;
            if (is_array($loaded)) {
                $config = $loaded;
                break;
            }
        }
    }
    if ($config === null) {
        return null;
    }
    $config = array_merge([
        'db_host' => '127.0.0.1',
        'db_port' => '3306',
        'db_name' => '',
        'db_user' => '',
        'db_pass' => '',
        'table_prefix' => 'lp_',
        'site_url' => '',
        'uploads_dir' => '',
        'max_upload_mb' => 8,
        'timezone' => '',
    ], $config);
    if ($config['uploads_dir'] === '') {
        $config['uploads_dir'] = LP_ROOT . '/storage/uploads';
    }
    $config['uploads_dir'] = rtrim($config['uploads_dir'], '/\\');
    $config['table_prefix'] = preg_replace('/[^a-z0-9_]/i', '', (string) $config['table_prefix']);
    return $config;
}

function lp_installed()
{
    return lp_config() !== null;
}

/** Stops with a short message (used before the app is set up). */
function lp_fail($message, $code = 503)
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>AsreLinks</title><body style="font-family:system-ui,sans-serif;max-width:560px;margin:60px auto;padding:0 16px;color:#1e293b">'
        . '<h1 style="font-size:20px">AsreLinks</h1><p>' . $message . '</p></body>';
    exit;
}

/** Table name with the configured prefix, e.g. t('pages') -> "lp_pages". */
function t($name)
{
    $config = lp_config();
    return ($config['table_prefix'] ?? 'lp_') . $name;
}

/** Shared PDO connection. */
function db()
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }
    $c = lp_config();
    if ($c === null) {
        lp_fail('This site is not set up yet. Open <a href="install.php">install.php</a> to install it.');
    }
    try {
        $pdo = new PDO(
            'mysql:host=' . $c['db_host'] . ';port=' . $c['db_port'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
            $c['db_user'],
            $c['db_pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    } catch (PDOException $e) {
        error_log('AsreLinks: database connection failed: ' . $e->getMessage());
        lp_fail('The database is not reachable right now. Please try again in a minute.');
    }
    // Keep PHP and MySQL on the same clock so schedules and stats line up.
    $offset = (new DateTime())->format('P');
    try {
        $pdo->exec("SET time_zone = " . $pdo->quote($offset));
    } catch (PDOException $e) {
        // Some hosts do not allow it; times are then in the server's zone.
    }
    return $pdo;
}

$lpConfig = lp_config();
if ($lpConfig && $lpConfig['timezone'] !== '' && in_array($lpConfig['timezone'], timezone_identifiers_list(), true)) {
    date_default_timezone_set($lpConfig['timezone']);
}

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/links.php';
