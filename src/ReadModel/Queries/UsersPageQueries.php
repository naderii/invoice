<?php
declare(strict_types=1);

/** Read-only user/role administration queries. */
final class InvoiceUsersPageQueries
{
    public function __construct(private PDO $db) {}

    public function load(): array
    {
        $users=$this->db->query('SELECT u.id,u.username,u.full_name,u.mobile,u.role,u.is_active,u.last_login_at,u.created_at,r.title AS role_title FROM users u LEFT JOIN roles r ON r.slug=u.role ORDER BY u.id DESC')->fetchAll();
        $roles=$this->db->query('SELECT id,slug,title,is_system FROM roles ORDER BY is_system DESC,title')->fetchAll();
        $permissions=$this->db->query('SELECT id,code,title,group_name FROM permissions ORDER BY group_name,title')->fetchAll();
        $rolePermissions=[];
        $rows=$this->db->query('SELECT rp.role_id,p.code FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id')->fetchAll();
        foreach($rows as $row)$rolePermissions[(int)$row['role_id']][]=(string)$row['code'];
        return compact('users','roles','permissions','rolePermissions');
    }
}
