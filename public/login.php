<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

$err = '';
$setupRequired = false;
try { $setupRequired = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() === 0; }
catch (Throwable $e) { $err = 'اتصال به پایگاه داده برقرار نشد.'; }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$err && !$setupRequired) {
    check_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    if (strlen($username) > 60 || strlen($password) > 4096) { $err = 'نام کاربری یا رمز عبور نامعتبر است.'; }
    $usernameKey = hash('sha256', strtolower($username));
    $ipKey = hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown'));
    try {
        if ($err !== '') throw new RuntimeException('Invalid credentials input');
        $rateUser = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE username_key=? AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
        $rateUser->execute([$usernameKey]);
        $rateIp = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip_key=? AND attempted_at >= DATE_SUB(NOW(), INTERVAL 15 MINUTE)');
        $rateIp->execute([$ipKey]);
        if ((int)$rateUser->fetchColumn() >= 5 || (int)$rateIp->fetchColumn() >= 20) {
            $err = 'تلاش‌های ورود بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
        } else {
            $st = db()->prepare('SELECT id,username,password_hash,role FROM users WHERE username=? AND is_active=1 LIMIT 1');
            $st->execute([$username]); $u=$st->fetch();
            if ($u && password_verify($password,$u['password_hash'])) {
                session_regenerate_id(true);
                $_SESSION['uid']=(int)$u['id']; $_SESSION['username']=$u['username']; $_SESSION['role']=$u['role']; $_SESSION['last_activity']=time();
                db()->prepare('DELETE FROM login_attempts WHERE username_key=? OR ip_key=?')->execute([$usernameKey,$ipKey]);
                db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]);
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$u['id']]);
                header('Location: dashboard.php'); exit;
            }
            db()->prepare('INSERT INTO login_attempts (username_key,ip_key,attempted_at) VALUES (?,?,NOW())')->execute([$usernameKey,$ipKey]);
            $err='نام کاربری یا رمز عبور اشتباه است.';
            usleep(350000);
        }
        db()->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
    } catch (Throwable $e) { error_log('Invoice login error: '.$e->getMessage()); $err='خطا در ورود به سامانه.'; }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>ورود به سامانه فاکتور</title>
<style>body{font-family:Tahoma,Arial;background:#f1f5f9;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0}.box{background:#fff;padding:30px;border-radius:14px;width:min(340px,90vw);box-shadow:0 5px 25px #0f172a18}input,button{width:100%;padding:12px;margin:7px 0;box-sizing:border-box;border:1px solid #cbd5e1;border-radius:7px}button{background:#1d4ed8;color:#fff;border:0;cursor:pointer}.e{color:#b91c1c}.hint{background:#fff7ed;padding:12px;border-radius:8px;line-height:1.9}</style></head><body><div class="box"><h3>ورود به سامانه فاکتور</h3>
<?php if($setupRequired):?><div class="hint">حساب مدیر هنوز ساخته نشده است. برای ایجاد امن حساب اولیه، دستور <code>php bin/create-admin.php</code> را در محیط CLI هاست اجرا کنید.</div>
<?php else:?><?php if($err):?><p class="e"><?=h($err)?></p><?php endif?><?php if(isset($_GET['expired'])):?><p>به دلیل عدم فعالیت، نشست شما پایان یافته است.</p><?php endif?>
<form method="post" autocomplete="on"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input name="username" placeholder="نام کاربری" autocomplete="username" required autofocus><input name="password" type="password" placeholder="رمز عبور" autocomplete="current-password" required><button type="submit">ورود</button></form><?php endif?></div></body></html>
