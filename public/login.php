<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once app_private_dir() . '/src/Ui.php';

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
            invoice_log_access_event(db(), null, $username, 'login_blocked');
            $err = 'تلاش‌های ورود بیش از حد مجاز است. ۱۵ دقیقه دیگر دوباره تلاش کنید.';
        } else {
            $st = db()->prepare('SELECT id,username,full_name,password_hash,role,session_version FROM users WHERE username=? AND is_active=1 LIMIT 1');
            $st->execute([$username]); $u=$st->fetch();
            if ($u && password_verify($password,$u['password_hash'])) {
                session_regenerate_id(true);
                unset($_SESSION['csrf']);
                $_SESSION['csrf'] = bin2hex(random_bytes(32));
                $_SESSION['uid']=(int)$u['id']; $_SESSION['username']=$u['username']; $_SESSION['full_name']=(string)($u['full_name']??''); $_SESSION['role']=$u['role']; $_SESSION['session_version']=(int)$u['session_version']; $_SESSION['last_activity']=time();
                db()->prepare('DELETE FROM login_attempts WHERE username_key=? OR ip_key=?')->execute([$usernameKey,$ipKey]);
                db()->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([$u['id']]);
                invoice_log_access_event(db(), (int)$u['id'], (string)$u['username'], 'login_success');
                if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) db()->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$u['id']]);
                require_once app_private_dir() . '/src/Security/AccessControl.php';
                $destinations=[
                    ['dashboard.view','app.php'], ['invoices.view','app.php?page=invoices'],
                    ['customers.view','app.php?page=customers'], ['catalog.view','app.php?page=catalog'],
                    ['invoices.create','app.php?page=new'], ['users.manage','app.php?page=users'],
                    ['roles.manage','app.php?page=users'], ['settings.manage','app.php?page=settings'],
                    ['reports.view','app.php?page=reports'],
                ];
                $destination=null;
                foreach($destinations as [$permission,$url]) if(InvoiceAccessControl::has(db(),(int)$u['id'],$permission)){$destination=$url;break;}
                if($destination===null){$_SESSION=[];session_regenerate_id(true);$_SESSION['csrf']=bin2hex(random_bytes(32));$err='برای این حساب هیچ دسترسی فعالی تعریف نشده است. با مدیر سامانه تماس بگیرید.';}
                else {header('Location: '.$destination);exit;}
            } else {
                invoice_log_access_event(db(), $u ? (int)$u['id'] : null, $username, 'login_failed');
                db()->prepare('INSERT INTO login_attempts (username_key,ip_key,attempted_at) VALUES (?,?,NOW())')->execute([$usernameKey,$ipKey]);
                $err='نام کاربری یا رمز عبور اشتباه است.';
                usleep(350000);
            }
        }
        db()->exec('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 2 DAY)');
    } catch (Throwable $e) { error_log('Invoice login error: '.$e->getMessage()); $err='خطا در ورود به سامانه.'; }
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title>ورود به سامانه فاکتور</title>
<script>try{var t=localStorage.getItem('invoice-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
<meta name="theme-color" content="#4f46e5"><meta name="color-scheme" content="light dark">
<link rel="preload" href="assets/fonts/Vazirmatn-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>"></head><body class="login-page">
<section class="login-hero" aria-hidden="true"><div class="brand" style="color:#fff"><span class="brand-mark"><?=ui_icon('calc','lg')?></span><span>سامانه صدور فاکتور<small style="color:#c7d2fe">مدیریت مالی و اسناد فروش</small></span></div>
<div><h2>صدور فاکتور، سریع و دقیق</h2><p>پیش‌فاکتور، فاکتور رسمی، پرداخت‌ها و اعتبار مشتریان را در یک‌جا مدیریت کنید.</p>
<ul><li><?=ui_icon('zap')?> ثبت سریع اقلام با جمع مبالغ زنده</li><li><?=ui_icon('printer')?> چاپ حرفه‌ای در قالب‌های مختلف</li><li><?=ui_icon('lock')?> دسترسی مبتنی بر نقش و لینک اشتراک امن</li></ul></div>
<div style="color:#a5b4fc;font-size:12px">نسخه <?=h(app_version())?></div></section>
<main class="login-pane"><div class="login-box"><h1>ورود به سامانه</h1><p class="sub">برای ادامه وارد حساب خود شوید.</p>
<?php if($setupRequired):?><div class="hint">حساب مدیر هنوز ساخته نشده است. برای ایجاد امن حساب اولیه، دستور <code>php bin/create-admin.php</code> را در محیط CLI هاست اجرا کنید.</div>
<?php else:?><?php if($err):?><p class="e" role="alert"><?=h($err)?></p><?php endif?><?php if(isset($_GET['expired'])):?><p>به دلیل عدم فعالیت، نشست شما پایان یافته است.</p><?php elseif(isset($_GET['disabled'])):?><p>این حساب غیرفعال شده است؛ برای دسترسی با مدیر سامانه تماس بگیرید.</p><?php elseif(isset($_GET['revoked'])):?><p>نشست شما به دلیل تغییر رمز یا اطلاعات امنیتی باطل شده است. دوباره وارد شوید.</p><?php elseif(isset($_GET['reset'])):?><p>رمز عبور با موفقیت تغییر کرد. اکنون وارد شوید.</p><?php endif?>
<form method="post" autocomplete="on"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><label>نام کاربری<input name="username" placeholder="نام کاربری" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus></label><label>رمز عبور<span class="pw-wrap"><input name="password" type="password" placeholder="رمز عبور" autocomplete="current-password" required><button type="button" class="pw-toggle" data-pw-toggle aria-label="نمایش رمز" aria-pressed="false"><?=ui_icon('eye')?></button></span></label><button type="submit">ورود</button></form><?php endif?><div style="margin-top:16px;text-align:center"><a href="forgot-password.php">فراموشی رمز عبور</a></div></div></main>
<script src="assets/js/ui.js?v=<?=rawurlencode(app_version())?>" defer></script></body></html>
