<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $logoutUserId = (int)($_SESSION['uid'] ?? 0);
    if ($logoutUserId > 0) invoice_log_access_event(db(), $logoutUserId, (string)($_SESSION['username'] ?? ''), 'logout');
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p=session_get_cookie_params();
        setcookie(session_name(),'',time()-42000,$p['path'],$p['domain']??'',(bool)$p['secure'],(bool)$p['httponly']);
    }
    session_destroy();
    header('Location: login.php'); exit;
}
?><!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><title>خروج</title><body style="font-family:tahoma"><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>">آیا از خروج مطمئن هستید؟ <button>خروج</button> <a href="dashboard.php">بازگشت</a></form></body></html>
