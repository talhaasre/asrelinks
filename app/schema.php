<?php
// app/schema.php
// Creates and upgrades the database tables. Safe to run more than once:
// install.php runs it, and the admin runs it after an upgrade.

define('LP_SCHEMA_VERSION', 1);

function lp_migrate(PDO $pdo, $prefix)
{
    $p = preg_replace('/[^a-z0-9_]/i', '', (string) $prefix);
    $engine = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL,
        password VARCHAR(255) NOT NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_username (username)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}login_attempts (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ip VARCHAR(45) NOT NULL,
        attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ip_time (ip, attempted_at)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}settings (
        name VARCHAR(50) NOT NULL PRIMARY KEY,
        value TEXT NOT NULL
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}pages (
        id INT AUTO_INCREMENT PRIMARY KEY,
        slug VARCHAR(60) NOT NULL,
        title VARCHAR(120) NOT NULL,
        bio VARCHAR(400) NOT NULL DEFAULT '',
        avatar VARCHAR(255) NOT NULL DEFAULT '',
        cover VARCHAR(255) NOT NULL DEFAULT '',
        theme VARCHAR(20) NOT NULL DEFAULT 'dark',
        accent VARCHAR(7) NOT NULL DEFAULT '#3b82f6',
        button_shape VARCHAR(10) NOT NULL DEFAULT 'rounded',
        show_share TINYINT(1) NOT NULL DEFAULT 1,
        show_branding TINYINT(1) NOT NULL DEFAULT 1,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uniq_slug (slug)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL,
        style VARCHAR(10) NOT NULL DEFAULT 'button',
        title VARCHAR(150) NOT NULL DEFAULT '',
        description VARCHAR(400) NOT NULL DEFAULT '',
        url VARCHAR(1000) NOT NULL DEFAULT '',
        image VARCHAR(255) NOT NULL DEFAULT '',
        highlight TINYINT(1) NOT NULL DEFAULT 0,
        sort_order INT NOT NULL DEFAULT 0,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        starts_at DATETIME NULL,
        ends_at DATETIME NULL,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_page_order (page_id, sort_order)
    ) $engine");

    $pdo->exec("CREATE TABLE IF NOT EXISTS {$p}events (
        id INT AUTO_INCREMENT PRIMARY KEY,
        page_id INT NOT NULL,
        item_id INT NULL,
        event ENUM('view', 'click') NOT NULL,
        ip VARCHAR(45) NULL,
        device VARCHAR(10) NOT NULL DEFAULT '',
        referrer VARCHAR(100) NOT NULL DEFAULT '',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_page_time (page_id, created_at),
        INDEX idx_item (item_id),
        INDEX idx_ip_time (ip, created_at)
    ) $engine");

    $pdo->prepare("INSERT INTO {$p}settings (name, value) VALUES ('schema_version', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)")
        ->execute([(string) LP_SCHEMA_VERSION]);
}
