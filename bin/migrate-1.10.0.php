<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$privateDir = dirname(__DIR__);
require_once $privateDir . '/config/load.php';
$cfg = invoice_load_config($privateDir);
$dsn = getenv('DB_DSN') ?: "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4";
$db = new PDO($dsn, $cfg['db_user'], $cfg['db_pass'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$columnExists = static function(string $table, string $column) use ($db): bool {
    $q=$db->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?'); $q->execute([$table,$column]); return (bool)$q->fetchColumn();
};
$indexExists = static function(string $table, string $index) use ($db): bool {
    $q=$db->prepare('SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?'); $q->execute([$table,$index]); return (bool)$q->fetchColumn();
};
try {
    $db->exec("CREATE TABLE IF NOT EXISTS roles (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(60) NOT NULL UNIQUE, title VARCHAR(100) NOT NULL, is_system TINYINT(1) NOT NULL DEFAULT 0, created_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS permissions (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(80) NOT NULL UNIQUE, title VARCHAR(120) NOT NULL, group_name VARCHAR(60) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS role_permissions (role_id BIGINT UNSIGNED NOT NULL, permission_id BIGINT UNSIGNED NOT NULL, PRIMARY KEY(role_id,permission_id), CONSTRAINT fk_role_permissions_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE, CONSTRAINT fk_role_permissions_permission FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS password_reset_tokens (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NOT NULL, mobile VARCHAR(20) NOT NULL, code_hash VARCHAR(255) NOT NULL, expires_at DATETIME NOT NULL, attempts TINYINT UNSIGNED NOT NULL DEFAULT 0, used_at DATETIME NULL, requested_ip_hash CHAR(64) NOT NULL, created_at DATETIME NOT NULL, INDEX idx_password_reset_user_time(user_id,created_at), INDEX idx_password_reset_mobile_time(mobile,created_at), CONSTRAINT fk_password_reset_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS sms_logs (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, actor_user_id BIGINT UNSIGNED NULL, purpose VARCHAR(40) NOT NULL, recipient_masked VARCHAR(24) NOT NULL, provider_message_id VARCHAR(100) NULL, status VARCHAR(24) NOT NULL, error_code VARCHAR(60) NULL, created_at DATETIME NOT NULL, INDEX idx_sms_logs_created(created_at), INDEX idx_sms_logs_purpose(purpose,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS app_migrations (version VARCHAR(32) NOT NULL PRIMARY KEY, applied_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->exec("CREATE TABLE IF NOT EXISTS invoice_share_tokens (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, invoice_id BIGINT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE, request_key CHAR(64) NULL, expires_at DATETIME NULL, revoked_at DATETIME NULL, created_by BIGINT UNSIGNED NULL, created_at DATETIME NOT NULL, last_viewed_at DATETIME NULL, view_count INT UNSIGNED NOT NULL DEFAULT 0, UNIQUE KEY uq_invoice_share_request_key (request_key), INDEX idx_invoice_share_invoice(invoice_id,revoked_at), CONSTRAINT fk_invoice_share_invoice FOREIGN KEY(invoice_id) REFERENCES invoices(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    if (!$columnExists('invoice_share_tokens','request_key')) $db->exec('ALTER TABLE invoice_share_tokens ADD COLUMN request_key CHAR(64) NULL AFTER token_hash');
    if (!$indexExists('invoice_share_tokens','uq_invoice_share_request_key')) $db->exec('ALTER TABLE invoice_share_tokens ADD UNIQUE KEY uq_invoice_share_request_key (request_key)');
    if (!$columnExists('users','full_name')) $db->exec("ALTER TABLE users ADD COLUMN full_name VARCHAR(120) NULL AFTER username");
    if (!$columnExists('users','mobile')) $db->exec("ALTER TABLE users ADD COLUMN mobile VARCHAR(20) NULL AFTER full_name");
    if (!$columnExists('users','session_version')) $db->exec("ALTER TABLE users ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER is_active");
    $db->exec("ALTER TABLE users MODIFY role VARCHAR(60) NOT NULL DEFAULT 'admin'");
    $db->exec("UPDATE users SET mobile=NULL WHERE mobile=''");
    if (!$indexExists('users','uq_users_mobile')) {
        $duplicates=$db->query("SELECT mobile,COUNT(*) AS n FROM users WHERE mobile IS NOT NULL AND mobile<>'' GROUP BY mobile HAVING COUNT(*)>1 LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        if($duplicates) throw new RuntimeException('Duplicate user mobile numbers exist; resolve them before adding the unique mobile index.');
        $db->exec('ALTER TABLE users ADD UNIQUE KEY uq_users_mobile (mobile)');
    }

    $db->beginTransaction();
    $permissionRows = [
      ['dashboard.view','مشاهده داشبورد','داشبورد'],['reports.view','مشاهده گزارش‌های مالی','گزارش‌ها'],
      ['customers.view','مشاهده مشتریان','مشتریان'],['customers.manage','ثبت و ویرایش مشتریان','مشتریان'],
      ['catalog.view','مشاهده کالاها و خدمات','کالا و خدمات'],['catalog.manage','مدیریت کالاها و خدمات','کالا و خدمات'],
      ['invoices.view','مشاهده فاکتورها','فاکتورها'],['invoices.create','ایجاد فاکتور','فاکتورها'],['invoices.edit','ویرایش پیش‌نویس','فاکتورها'],['invoices.delete','حذف پیش‌نویس','فاکتورها'],['invoices.issue','صدور فاکتور','فاکتورها'],['invoices.pay','ثبت پرداخت و اعتبار','فاکتورها'],['invoices.cancel','ابطال فاکتور','فاکتورها'],['invoices.share','ایجاد و ارسال لینک فاکتور','فاکتورها'],
      ['settings.manage','مدیریت اطلاعات فروشنده','تنظیمات'],['users.manage','مدیریت کاربران','مدیریت'],['roles.manage','مدیریت نقش‌ها و مجوزها','مدیریت'],['sms.manage','مدیریت پیامک','مدیریت'],
    ];
    $ins=$db->prepare('INSERT INTO permissions(code,title,group_name) VALUES(?,?,?) ON DUPLICATE KEY UPDATE title=VALUES(title),group_name=VALUES(group_name)');
    foreach($permissionRows as $row) $ins->execute($row);
    $roleRows=[
      'admin'=>'مدیر کل','manager'=>'مدیر','accountant'=>'حسابدار','sales'=>'فروشنده','operator'=>'اپراتور','viewer'=>'مشاهده‌گر'
    ];
    $roleIns=$db->prepare('INSERT INTO roles(slug,title,is_system,created_at) VALUES(?,?,1,NOW()) ON DUPLICATE KEY UPDATE title=VALUES(title),is_system=1');
    foreach($roleRows as $slug=>$title) $roleIns->execute([$slug,$title]);
    $allCodes=array_column($permissionRows,0);
    $roleCodes=[
      'admin'=>$allCodes,
      'manager'=>array_values(array_diff($allCodes,['users.manage','roles.manage','sms.manage'])),
      'accountant'=>['dashboard.view','reports.view','customers.view','catalog.view','invoices.view','invoices.create','invoices.edit','invoices.issue','invoices.pay','invoices.cancel','invoices.share'],
      'sales'=>['dashboard.view','customers.view','customers.manage','catalog.view','invoices.view','invoices.create','invoices.edit','invoices.share'],
      'operator'=>['dashboard.view','customers.view','customers.manage','catalog.view','invoices.view','invoices.create'],
      'viewer'=>['dashboard.view','reports.view','customers.view','catalog.view','invoices.view'],
    ];
    $migrationCheck=$db->prepare('SELECT 1 FROM app_migrations WHERE version=? LIMIT 1');$migrationCheck->execute(['1.10.0']);
    if(!$migrationCheck->fetchColumn()){
        $getRole=$db->prepare('SELECT id FROM roles WHERE slug=?'); $getPerm=$db->prepare('SELECT id FROM permissions WHERE code=?'); $grant=$db->prepare('INSERT IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)');
        foreach($roleCodes as $slug=>$codes){$getRole->execute([$slug]);$rid=(int)$getRole->fetchColumn();foreach($codes as $code){$getPerm->execute([$code]);$pid=(int)$getPerm->fetchColumn();$grant->execute([$rid,$pid]);}}
        $db->prepare('INSERT INTO app_migrations(version,applied_at) VALUES(?,NOW())')->execute(['1.10.0']);
    }
    // Default grants are seeded once; later runs preserve administrator role customizations.
    $db->commit();
    fwrite(STDOUT,"Migration 1.10.0 completed. RBAC tables and default roles are ready.\n");
} catch(Throwable $e){if($db->inTransaction())$db->rollBack();fwrite(STDERR,"Migration failed: ".$e->getMessage()."\n");exit(1);}
