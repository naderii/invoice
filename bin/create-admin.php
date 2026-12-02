<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit("CLI only\n"); }
$privateDir = dirname(__DIR__);
require_once $privateDir . '/config/load.php';
try {
    $cfg = invoice_load_config($privateDir);
} catch (Throwable $e) {
    fwrite(STDERR, "Configuration error: " . $e->getMessage() . "\\n");
    exit(1);
}
$dsn=getenv('DB_DSN') ?: "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4";
$db=new PDO($dsn,$cfg['db_user'],$cfg['db_pass'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$count=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count>0) { fwrite(STDERR,"An admin/user already exists. Use the authenticated admin panel or database recovery procedure.\n"); exit(1); }
$username=$argv[1]??'admin';
if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/',$username)) { fwrite(STDERR,"Username must be 3-60 chars: A-Z a-z 0-9 _ . -\n"); exit(1); }
$password=rtrim(strtr(base64_encode(random_bytes(30)),'+/','-_'),'=');
$db->prepare("INSERT INTO users (username,password_hash,role,is_active,created_at) VALUES (?,?,'admin',1,NOW())")
   ->execute([$username,password_hash($password,PASSWORD_DEFAULT)]);
echo "Admin created successfully.\nUsername: {$username}\nTemporary password: {$password}\nSave it now; it will not be displayed again.\n";
