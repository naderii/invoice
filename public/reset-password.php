<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$err='';
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: forgot-password.php');exit;}
check_csrf();
$mobile=strtr((string)($_POST['mobile']??''),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);$mobile=preg_replace('/[\s\-()]+/u','',$mobile)??'';
if(str_starts_with($mobile,'+98'))$mobile='0'.substr($mobile,3);elseif(str_starts_with($mobile,'0098'))$mobile='0'.substr($mobile,4);
$code=strtr((string)($_POST['code']??''),['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);$password=(string)($_POST['password']??'');$confirm=(string)($_POST['password_confirm']??'');
try{
    $passwordLength=preg_match_all('/[\s\S]/u',$password,$passwordChars);
    if(!preg_match('/\A09\d{9}\z/',$mobile)||!preg_match('/\A\d{6}\z/',$code)||$passwordLength===false||$passwordLength<12||strlen($password)>4096||!hash_equals($password,$confirm))throw new RuntimeException('Invalid reset input');
    $db=db();
    $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    $rate=$db->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_key=? AND username_key=? AND attempted_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");$rate->execute([$ipHash,hash('sha256','password-reset-verify')]);
    if((int)$rate->fetchColumn()>=20)throw new RuntimeException('Reset verification rate limit');
    $db->prepare('INSERT INTO login_attempts(username_key,ip_key,attempted_at) VALUES(?,?,NOW())')->execute([hash('sha256','password-reset-verify'),$ipHash]);
    $db->beginTransaction();
    $q=$db->prepare('SELECT t.id,t.user_id,t.code_hash,t.attempts,u.is_active FROM password_reset_tokens t INNER JOIN users u ON u.id=t.user_id WHERE t.mobile=? AND t.used_at IS NULL AND t.expires_at>NOW() AND t.attempts<5 ORDER BY t.id DESC LIMIT 1 FOR UPDATE');
    $q->execute([$mobile]);$row=$q->fetch(PDO::FETCH_ASSOC);
    if(!$row || (int)$row['is_active']!==1 || !password_verify($code,(string)$row['code_hash'])){
        if($row)$db->prepare('UPDATE password_reset_tokens SET attempts=attempts+1 WHERE id=?')->execute([(int)$row['id']]);
        $db->commit();throw new RuntimeException('Invalid OTP');
    }
    $db->prepare('UPDATE users SET password_hash=?,session_version=session_version+1 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),(int)$row['user_id']]);
    $db->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([(int)$row['user_id']]);
    $db->prepare("INSERT INTO audit_logs(actor_user_id,action,entity,entity_id,detail,created_at) VALUES(?, 'password_reset', 'user', ?, '{}', NOW())")->execute([(int)$row['user_id'],(int)$row['user_id']]);
    $db->commit();header('Location: login.php?reset=1');exit;
}catch(Throwable $e){if(isset($db)&&$db instanceof PDO&&$db->inTransaction())$db->rollBack();error_log('Invoice password reset failed: '.$e->getMessage());$err='کد بازیابی نامعتبر یا منقضی شده است، یا رمزهای واردشده با هم مطابقت ندارند.';}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="color-scheme" content="light dark"><script>try{var t=localStorage.getItem('invoice-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script><title>خطا در بازیابی رمز</title><link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>"></head><body class="login-page"><div class="login-box"><p class="e"><?=h($err)?></p><a href="forgot-password.php">بازگشت و تلاش دوباره</a></div></body></html>
