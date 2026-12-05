<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once app_private_dir().'/src/Sms/MelipayamakClient.php';
require_once app_private_dir().'/src/Sms/SmsSettings.php';
$message=''; $error='';
$cfg=app_config(); $sms=new InvoiceMelipayamakClient(InvoiceSmsSettings::load(db(), (array)($cfg['sms']??[])));
$normalize=static function(string $v): string {$v=strtr($v,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);$v=preg_replace('/[\s\-()]+/u','',$v)??'';if(str_starts_with($v,'+98'))$v='0'.substr($v,3);elseif(str_starts_with($v,'0098'))$v='0'.substr($v,4);return $v;};
$mask=static function(string $v): string {return strlen($v)>=7?substr($v,0,3).'*****'.substr($v,-3):'***';};
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $mobile=$normalize((string)($_POST['mobile']??''));
    $ipHash=hash('sha256',(string)($_SERVER['REMOTE_ADDR']??'unknown'));
    try{
        if(!preg_match('/\A09\d{9}\z/',$mobile)) throw new RuntimeException('Invalid mobile');
        $rate=db()->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_key=? AND username_key=? AND attempted_at>=DATE_SUB(NOW(),INTERVAL 15 MINUTE)");
        $rate->execute([$ipHash,hash('sha256','password-reset')]);
        if((int)$rate->fetchColumn()>=5) throw new RuntimeException('Rate limit');
        db()->prepare('INSERT INTO login_attempts(username_key,ip_key,attempted_at) VALUES(?,?,NOW())')->execute([hash('sha256','password-reset'),$ipHash]);
        $q=db()->prepare('SELECT id,mobile FROM users WHERE mobile=? AND is_active=1 LIMIT 1');$q->execute([$mobile]);$user=$q->fetch(PDO::FETCH_ASSOC);
        if($user && $sms->configuredForOtp()){
            $recent=db()->prepare('SELECT COUNT(*) FROM password_reset_tokens WHERE user_id=? AND created_at>=DATE_SUB(NOW(),INTERVAL 10 MINUTE)');$recent->execute([(int)$user['id']]);
            if((int)$recent->fetchColumn()<3){
                $code=random_int(100000,999999);
                db()->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE user_id=? AND used_at IS NULL')->execute([(int)$user['id']]);
                $ins=db()->prepare('INSERT INTO password_reset_tokens(user_id,mobile,code_hash,expires_at,attempts,requested_ip_hash,created_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 10 MINUTE),0,?,NOW())');
                $ins->execute([(int)$user['id'],$mobile,password_hash((string)$code,PASSWORD_DEFAULT),$ipHash]);$tokenId=(int)db()->lastInsertId();
                try{
                    $providerId=$sms->sendOtp($mobile,$code);
                    db()->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,provider_message_id,status,created_at) VALUES(NULL,'password_reset',?,?,'sent',NOW())")->execute([$mask($mobile),$providerId]);
                }catch(Throwable $sendError){db()->prepare('UPDATE password_reset_tokens SET used_at=NOW() WHERE id=?')->execute([$tokenId]);$providerCode=preg_match('/code ([0-9-]+)/',(string)$sendError->getMessage(),$m)?$m[1]:'provider_error';
                    db()->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,status,error_code,created_at) VALUES(NULL,'password_reset',?,'failed',?,NOW())")->execute([$mask($mobile),$providerCode]);error_log('Invoice SMS OTP failed: '.$sendError->getMessage());}
            }
        }
        // Same response for existing and unknown numbers; do not reveal account existence.
        $message='اگر شماره همراه به یک حساب فعال متصل باشد و سرویس پیامک آماده باشد، کد بازیابی ارسال می‌شود. کد ۱۰ دقیقه اعتبار دارد.';
    }catch(Throwable $e){$error='درخواست در حال حاضر قابل انجام نیست. کمی بعد دوباره تلاش کنید.';}
}
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="color-scheme" content="light dark"><script>try{var t=localStorage.getItem('invoice-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script><title>فراموشی رمز عبور</title><link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>"></head><body class="login-page"><div class="login-box"><h1>فراموشی رمز عبور</h1><p class="sub">شماره همراه ثبت‌شده در حساب کاربری را وارد کنید.</p><?php if($message):?><p class="hint"><?=h($message)?></p><?php endif?><?php if($error):?><p class="e"><?=h($error)?></p><?php endif?><form method="post"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input name="mobile" inputmode="tel" autocomplete="tel" maxlength="20" placeholder="09xxxxxxxxx" required><button type="submit">ارسال کد بازیابی</button></form><p style="margin-top:14px"><a href="login.php">بازگشت به ورود</a></p><hr><h2 style="font-size:16px">تعیین رمز جدید</h2><form method="post" action="reset-password.php"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input name="mobile" inputmode="tel" placeholder="شماره همراه" required><input name="code" inputmode="numeric" pattern="[0-9۰-۹٠-٩]{6}" maxlength="6" placeholder="کد ۶ رقمی" required><input type="password" name="password" minlength="12" autocomplete="new-password" placeholder="رمز جدید (حداقل ۱۲ نویسه)" required><input type="password" name="password_confirm" minlength="12" autocomplete="new-password" placeholder="تکرار رمز جدید" required><button type="submit">ثبت رمز جدید</button></form></div></body></html>
