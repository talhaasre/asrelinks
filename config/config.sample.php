<?php
/**
 * AsreLinks configuration — SAMPLE.
 *
 * The web installer (install.php) writes the real file for you. To set it up
 * by hand instead, copy this file to ONE of these places and fill it in:
 *
 *   1. ../private/asrelinks-config.php   a "private" folder next to your web
 *                                        root (e.g. next to public_html). Best,
 *                                        because it can never be downloaded.
 *   2. config/config.php                 inside the app. Blocked by .htaccess
 *                                        and ignored by git.
 *
 * You can also point the ASRELINKS_CONFIG environment variable at the file.
 */

return [
    // MySQL / MariaDB (on Hostinger: hPanel -> Databases -> MySQL Databases)
    'db_host' => 'localhost',
    'db_port' => '3306',
    'db_name' => '',
    'db_user' => '',
    'db_pass' => '',

    // Prefix for the table names, so the app can share a database.
    'table_prefix' => 'lp_',

    // Public address of the install, without a trailing slash, e.g.
    // 'https://links.example.com' or 'https://example.com/go'.
    // Leave empty to detect it from the request.
    'site_url' => '',

    // Where uploaded images are stored. Leave empty for storage/uploads
    // (blocked by .htaccess). A folder outside the web root is even better,
    // e.g. '/home/u123456789/domains/example.com/private/asrelinks-uploads'.
    'uploads_dir' => '',

    // Largest image an admin can upload, in megabytes.
    'max_upload_mb' => 8,

    // PHP time zone for schedules and stats, e.g. 'Asia/Kolkata' or 'Europe/London'.
    // Leave empty to use the server's default.
    'timezone' => '',
];
