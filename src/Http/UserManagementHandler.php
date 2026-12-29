<?php
declare(strict_types=1);

final class InvoiceUserManagementHandler
{
    public static function handle(PDO $db, int $actor, string $action): void
    {
        if ($action==='user_save') {
            $id=(int)($_POST['id']??0); $username=trim((string)($_POST['username']??''));
            $fullName=trim((string)($_POST['full_name']??'')); $mobile=self::normalizeMobile((string)($_POST['mobile']??''));
            $role=trim((string)($_POST['role']??'')); $password=(string)($_POST['password']??'');
            if(!preg_match('/\A[A-Za-z0-9_.-]{3,60}\z/',$username)) throw new \Invoice\InvoiceValidationException('نام کاربری باید ۳ تا ۶۰ نویسه و شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.');
            if($fullName==='' || invoice_text_length($fullName)>120) throw new \Invoice\InvoiceValidationException('نام و نام خانوادگی معتبر نیست.');
            if($mobile==='' || !preg_match('/\A09\d{9}\z/',$mobile)) throw new \Invoice\InvoiceValidationException('شماره همراه باید به شکل 09xxxxxxxxx وارد شود.');
            $r=$db->prepare('SELECT id,slug FROM roles WHERE slug=? LIMIT 1'); $r->execute([$role]); $targetRole=$r->fetch(PDO::FETCH_ASSOC); if(!$targetRole) throw new \Invoice\InvoiceValidationException('نقش انتخاب‌شده معتبر نیست.');
            $canManageRoles=InvoiceAccessControl::has($db,$actor,'roles.manage');
            if(!$canManageRoles){
                if($role==='admin') throw new \Invoice\InvoiceValidationException('تخصیص نقش مدیر کل فقط توسط مدیر دارای مجوز مدیریت نقش مجاز است.');
                $priv=$db->prepare("SELECT COUNT(*) FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code IN ('users.manage','roles.manage','sms.manage','settings.manage')");$priv->execute([(int)$targetRole['id']]);
                if((int)$priv->fetchColumn()>0) throw new \Invoice\InvoiceValidationException('تخصیص نقش دارای دسترسی مدیریتی مجاز نیست.');
            }
            if($id<1 && strlen($password)<12) throw new \Invoice\InvoiceValidationException('رمز اولیه باید حداقل ۱۲ نویسه باشد.');
            if($password!=='' && (strlen($password)<12 || strlen($password)>4096)) throw new \Invoice\InvoiceValidationException('رمز عبور باید حداقل ۱۲ نویسه باشد.');
            $check=$db->prepare('SELECT id FROM users WHERE (username=? OR (mobile IS NOT NULL AND mobile=?)) AND id<>? LIMIT 1'); $check->execute([$username,$mobile?:null,$id]);
            if($check->fetch()) throw new \Invoice\InvoiceValidationException('نام کاربری یا شماره همراه قبلاً برای کاربر دیگری ثبت شده است.');
            $db->beginTransaction();
            try {
                if($id>0){
                    $current=$db->prepare('SELECT id,role,is_active FROM users WHERE id=? FOR UPDATE'); $current->execute([$id]); $old=$current->fetch(); if(!$old) throw new \Invoice\InvoiceValidationException('کاربر پیدا نشد.');
                    if((string)$old['role']==='admin' && !$canManageRoles) throw new \Invoice\InvoiceValidationException('ویرایش حساب مدیر کل فقط با مجوز مدیریت نقش امکان‌پذیر است.');
                    if($id===$actor && (string)$old['role']!==$role) throw new \Invoice\InvoiceValidationException('تغییر نقش حسابی که با آن وارد شده‌اید مجاز نیست.');
                    if((string)$old['role']==='admin' && $role!=='admin' && (int)$old['is_active']===1){
                        $db->query("SELECT id FROM roles WHERE slug='admin' FOR UPDATE");
                        $admins=$db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
                        if(count($admins)<=1) throw new \Invoice\InvoiceValidationException('تغییر نقش آخرین مدیر کل مجاز نیست.');
                    }
                    $sql='UPDATE users SET username=?,full_name=?,mobile=?,role=? WHERE id=?'; $db->prepare($sql)->execute([$username,$fullName,$mobile?:null,$role,$id]);
                    if($password!=='') $db->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$id]);
                    $entityId=$id; $audit='update_user';
                } else {
                    $db->query('SELECT id FROM users ORDER BY id FOR UPDATE');
                    $userCount=(int)$db->query('SELECT COUNT(*) FROM users')->fetchColumn();
                    if($userCount>=5) throw new \Invoice\InvoiceValidationException('ظرفیت سامانه حداکثر ۵ حساب است؛ حساب‌های غیرفعال نیز در این تعداد محاسبه می‌شوند.');
                    $db->prepare('INSERT INTO users(username,full_name,mobile,password_hash,role,is_active,session_version,created_at) VALUES(?,?,?,?,?,1,1,NOW())')->execute([$username,$fullName,$mobile?:null,password_hash($password,PASSWORD_DEFAULT),$role]);
                    $entityId=(int)$db->lastInsertId();
                    // Every new account starts with its own empty seller profile.
                    // Shared defaults from config must never leak into another user's profile.
                    $db->prepare("INSERT INTO user_profiles(user_id,company_name,updated_at) VALUES(?,'',NOW())")->execute([$entityId]);
                    $audit='create_user';
                }
                $db->prepare('INSERT INTO audit_logs(actor_user_id,action,entity,entity_id,detail,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$actor,$audit,'user',$entityId,json_encode(['role'=>$role],JSON_UNESCAPED_UNICODE)]);
                $db->commit();
            } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
            flash_set($id>0?'اطلاعات کاربر به‌روزرسانی شد.':'کاربر جدید ایجاد شد.'); go('app.php?page=users');
        }
        if ($action==='user_toggle') {
            $id=(int)($_POST['id']??0); if($id<1 || $id===$actor) throw new \Invoice\InvoiceValidationException('غیرفعال‌سازی حساب جاری مجاز نیست.');
            $db->beginTransaction();
            try {
                $q=$db->prepare('SELECT u.role,u.is_active,r.id AS role_id FROM users u LEFT JOIN roles r ON r.slug=u.role WHERE u.id=? FOR UPDATE'); $q->execute([$id]); $u=$q->fetch(); if(!$u) throw new \Invoice\InvoiceValidationException('کاربر پیدا نشد.');
                $canManageRoles=InvoiceAccessControl::has($db,$actor,'roles.manage');
                if(!$canManageRoles){$priv=$db->prepare("SELECT COUNT(*) FROM role_permissions rp INNER JOIN permissions p ON p.id=rp.permission_id WHERE rp.role_id=? AND p.code IN ('users.manage','roles.manage','sms.manage','settings.manage')");$priv->execute([(int)($u['role_id']??0)]);if((string)$u['role']==='admin'||(int)$priv->fetchColumn()>0)throw new \Invoice\InvoiceValidationException('تغییر وضعیت حساب دارای دسترسی مدیریتی فقط با مجوز مدیریت نقش امکان‌پذیر است.');}
                $new=(int)$u['is_active']===1?0:1;
                if((string)$u['role']==='admin' && $new===0){$db->query("SELECT id FROM roles WHERE slug='admin' FOR UPDATE");$admins=$db->query("SELECT id FROM users WHERE role='admin' AND is_active=1 FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);if(count($admins)<=1) throw new \Invoice\InvoiceValidationException('غیرفعال‌سازی آخرین مدیر کل مجاز نیست.');}
                $db->prepare('UPDATE users SET is_active=?,session_version=session_version+1 WHERE id=?')->execute([$new,$id]);
                $db->prepare('INSERT INTO audit_logs(actor_user_id,action,entity,entity_id,detail,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$actor,'toggle_user','user',$id,json_encode(['is_active'=>$new])]);
                $db->commit();
            } catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
            flash_set('وضعیت کاربر تغییر کرد.'); go('app.php?page=users');
        }
        if ($action==='role_save') {
            $slug=strtolower(trim((string)($_POST['slug']??''))); $title=trim((string)($_POST['title']??''));
            $id=(int)($_POST['id']??0); $codes=$_POST['permissions']??[];
            if($slug==='admin') $codes=$db->query('SELECT code FROM permissions')->fetchAll(PDO::FETCH_COLUMN);
            if(!preg_match('/\A[a-z][a-z0-9_-]{2,59}\z/',$slug) || $title==='' || invoice_text_length($title)>100 || !is_array($codes)) throw new \Invoice\InvoiceValidationException('اطلاعات نقش معتبر نیست.');
            $db->beginTransaction();
            try {
                if($id>0){$q=$db->prepare('SELECT slug,is_system FROM roles WHERE id=? FOR UPDATE');$q->execute([$id]);$old=$q->fetch();if(!$old)throw new \Invoice\InvoiceValidationException('نقش پیدا نشد.');if((int)$old['is_system']===1 && (string)$old['slug']!==$slug)throw new \Invoice\InvoiceValidationException('شناسه نقش‌های پیش‌فرض قابل تغییر نیست.');if((string)$old['slug']!==$slug)$db->prepare('UPDATE users SET role=? WHERE role=?')->execute([$slug,(string)$old['slug']]);$db->prepare('UPDATE roles SET slug=?,title=? WHERE id=?')->execute([$slug,$title,$id]);$roleId=$id;}
                else{$db->prepare('INSERT INTO roles(slug,title,is_system,created_at) VALUES(?,?,0,NOW())')->execute([$slug,$title]);$roleId=(int)$db->lastInsertId();}
                $db->prepare('DELETE FROM role_permissions WHERE role_id=?')->execute([$roleId]);
                $get=$db->prepare('SELECT id FROM permissions WHERE code=?');$grant=$db->prepare('INSERT IGNORE INTO role_permissions(role_id,permission_id) VALUES(?,?)');
                foreach(array_unique(array_map('strval',$codes)) as $code){$get->execute([$code]);$pid=(int)$get->fetchColumn();if($pid>0)$grant->execute([$roleId,$pid]);}
                $db->prepare('INSERT INTO audit_logs(actor_user_id,action,entity,entity_id,detail,created_at) VALUES(?,?,?,?,?,NOW())')->execute([$actor,'save_role','role',$roleId,json_encode(['slug'=>$slug],JSON_UNESCAPED_UNICODE)]);
                $db->commit();
            }catch(Throwable $e){if($db->inTransaction())$db->rollBack();throw $e;}
            InvoiceAccessControl::clearCache(); flash_set('نقش و مجوزهای آن ذخیره شد.'); go('app.php?page=users');
        }
    }

    public static function normalizeMobile(string $value): string
    {
        $value=strtr($value,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $value=preg_replace('/[\s\-()]+/u','',$value)??'';
        if(str_starts_with($value,'+98'))$value='0'.substr($value,3);
        elseif(str_starts_with($value,'0098'))$value='0'.substr($value,4);
        return $value;
    }
}
