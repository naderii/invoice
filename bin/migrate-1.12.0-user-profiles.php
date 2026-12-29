<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
require dirname(__DIR__) . '/public/bootstrap.php';
require_once app_private_dir() . '/src/Security/AccessControl.php';
$db = db();
$db->exec("CREATE TABLE IF NOT EXISTS user_profiles (
 user_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
 company_name VARCHAR(190) NOT NULL DEFAULT '', brand_name VARCHAR(190) NULL,
 national_id VARCHAR(20) NULL, economic_code VARCHAR(30) NULL, registration_number VARCHAR(40) NULL,
 tax_id VARCHAR(40) NULL, phone VARCHAR(30) NULL, mobile VARCHAR(30) NULL, email VARCHAR(190) NULL,
 website VARCHAR(190) NULL, postal_code VARCHAR(20) NULL, address TEXT NULL, bank_name VARCHAR(100) NULL,
 iban VARCHAR(34) NULL, account_number VARCHAR(40) NULL, footer_message VARCHAR(1000) NULL,
 logo_path VARCHAR(255) NULL, updated_at DATETIME NULL,
 CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
// Preserve the existing seller details for every account that already existed at upgrade time.
$db->exec("INSERT IGNORE INTO user_profiles (user_id,company_name,brand_name,national_id,economic_code,registration_number,tax_id,phone,mobile,email,website,postal_code,address,bank_name,iban,account_number,footer_message,logo_path,updated_at)
 SELECT u.id,COALESCE(cp.company_name,''),cp.brand_name,cp.national_id,cp.economic_code,cp.registration_number,cp.tax_id,cp.phone,cp.mobile,cp.email,cp.website,cp.postal_code,cp.address,cp.bank_name,cp.iban,cp.account_number,cp.footer_message,cp.logo_path,cp.updated_at
 FROM users u LEFT JOIN company_profile cp ON cp.id=1");
$db->exec("INSERT IGNORE INTO app_migrations(version,applied_at) VALUES('1.12.0',NOW())");
echo "Migration 1.12.0 completed. Seller profiles are now per-user; shared business data is unchanged.\n";
