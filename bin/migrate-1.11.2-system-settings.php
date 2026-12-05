<?php
declare(strict_types=1);
/**
 * Adds system_settings table for admin UI SMS configuration.
 * Safe to re-run. Does not modify existing data.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI only\n");
}

$privateDir = dirname(__DIR__);
require_once $privateDir . '/config/load.php';
$cfg = invoice_load_config($privateDir);
$dsn = getenv('DB_DSN') ?: "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4";
$db = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$db->exec(
    "CREATE TABLE IF NOT EXISTS system_settings (
        setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
        setting_value TEXT NOT NULL,
        updated_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
);

// Ensure sms.manage permission exists (already seeded in 1.10.0; keep idempotent).
$ins = $db->prepare('INSERT INTO permissions(code,title,group_name) VALUES(?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),group_name=VALUES(group_name)');
$ins->execute(['sms.manage', 'مدیریت پیامک', 'مدیریت']);

echo "OK: system_settings ready; sms.manage permission ensured.\n";
