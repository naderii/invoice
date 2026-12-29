<?php
declare(strict_types=1);

final class InvoiceAccessControl
{
    /** @var array<int, array{admin:bool, permissions:array<string,bool>}> */
    private static array $cache = [];

    public static function has(PDO $db, int $userId, string $permission): bool
    {
        if ($userId < 1 || $permission === '') return false;
        if (!isset(self::$cache[$userId])) {
            $st=$db->prepare('SELECT u.role,u.is_active,r.id AS role_id FROM users u LEFT JOIN roles r ON r.slug=u.role WHERE u.id=? LIMIT 1');
            $st->execute([$userId]);$user=$st->fetch(PDO::FETCH_ASSOC);
            if(!$user || (int)$user['is_active']!==1) return false;
            $isAdmin=(string)$user['role']==='admin';$permissions=[];
            if(!$isAdmin && !empty($user['role_id'])){
                $q=$db->prepare('SELECT p.code FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=?');
                $q->execute([(int)$user['role_id']]);foreach($q->fetchAll(PDO::FETCH_COLUMN) as $code)$permissions[(string)$code]=true;
                $implied=[
                    'customers.manage'=>['customers.view'],
                    'catalog.manage'=>['catalog.view'],
                    'invoices.create'=>['invoices.view','customers.view','catalog.view'],
                    'invoices.edit'=>['invoices.view','customers.view','catalog.view'],
                    'invoices.delete'=>['invoices.view'], 'invoices.issue'=>['invoices.view'],
                    'invoices.pay'=>['invoices.view'], 'invoices.cancel'=>['invoices.view'],
                    'invoices.share'=>['invoices.view'],
                ];
                foreach($implied as $source=>$targets) if(isset($permissions[$source])) foreach($targets as $target)$permissions[$target]=true;
            }
            self::$cache[$userId]=['admin'=>$isAdmin,'permissions'=>$permissions];
        }
        return self::$cache[$userId]['admin'] || isset(self::$cache[$userId]['permissions'][$permission]);
    }

    public static function isAdmin(PDO $db, int $userId): bool
    {
        if ($userId < 1) return false;
        $st = $db->prepare("SELECT role,is_active FROM users WHERE id=? LIMIT 1");
        $st->execute([$userId]);
        $user = $st->fetch(PDO::FETCH_ASSOC);
        return $user && (int)$user['is_active'] === 1 && (string)$user['role'] === 'admin';
    }

    public static function require(PDO $db, string $permission): void
    {
        if (!self::has($db, (int)($_SESSION['uid'] ?? 0), $permission)) {
            http_response_code(403);
            exit('برای انجام این عملیات مجوز کافی ندارید.');
        }
    }

    public static function clearCache(): void { self::$cache = []; }

    public static function pagePermission(string $page): ?string
    {
        return [
            'home'=>'dashboard.view', 'reports'=>'reports.view', 'customers'=>'customers.view',
            'catalog'=>'catalog.view', 'new'=>'invoices.create', 'edit'=>'invoices.edit',
            'invoices'=>'invoices.view', 'invoice'=>'invoices.view', 'settings'=>null,
            'users'=>'users.manage', 'system'=>'sms.manage', 'account'=>'account.view',
        ][$page] ?? null;
    }

    public static function actionPermission(string $action): ?string
    {
        $map = [
            'company_save'=>null,
            'sms_settings_save'=>'sms.manage',
            'sms_test_send'=>'sms.manage',
            'customer_create'=>'customers.manage','customer_toggle'=>'customers.manage','invoice_ajax_customer'=>'customers.manage',
            'catalog_save'=>'catalog.manage','catalog_toggle'=>'catalog.manage',
            'invoice_create'=>'invoices.create','invoice_update'=>'invoices.edit','invoice_delete'=>'invoices.delete',
            'issue'=>'invoices.issue','pay'=>'invoices.pay','apply_credit'=>'invoices.pay','cancel'=>'invoices.cancel','convert'=>'invoices.create',
            'user_save'=>'users.manage','user_toggle'=>'users.manage',
            'role_save'=>'roles.manage',
            'invoice_ajax_catalog'=>'catalog.manage',
            'invoice_share_create'=>'invoices.share','invoice_share_revoke'=>'invoices.share','invoice_share_send'=>'invoices.share',
        ];
        return $map[$action] ?? null;
    }
}
