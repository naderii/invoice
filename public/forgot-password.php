<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once app_private_dir().'/src/Sms/MelipayamakClient.php';
require_once app_private_dir().'/src/Sms/SmsSettings.php';
require_once app_private_dir().'/src/Ui.php';
$message=''; $error=''; $mobileForForm='';
$cfg=app_config(); $sms=new InvoiceMelipayamakClient(InvoiceSmsSettings::load(db(), (array)($cfg['sms']??[])));
$normalize=static function(string $v): string {$v=strtr($v,['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);$v=preg_replace('/[\s\-()]+/u','',$v)??'';if(str_starts_with($v,'+98'))$v='0'.substr($v,3);elseif(str_starts_with($v,'0098'))$v='0'.substr($v,4);return $v;};
$mask=static function(string $v): string {return strlen($v)>=7?substr($v,0,3).'*****'.substr($v,-3):'***';};
if($_SERVER['REQUEST_METHOD']==='POST'){
    check_csrf(); $mobile=$normalize((string)($_POST['mobile']??'')); $mobileForForm=$mobile;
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
?><!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="color-scheme" content="light dark"><meta name="theme-color" content="#312e81">
<script>try{var t=localStorage.getItem('invoice-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
<title>بازیابی رمز عبور | سامانه فاکتور</title>
<link rel="preload" href="assets/fonts/Vazirmatn-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>">
</head>
<body class="login-page recovery-page">
<aside class="login-hero recovery-hero" aria-label="راهنمای بازیابی رمز">
  <div class="brand" style="color:#fff"><span class="brand-mark"><?=ui_icon('calc','lg')?></span><span>سامانه صدور فاکتور<small style="color:#c7d2fe">مدیریت مالی و اسناد فروش</small></span></div>
  <div class="recovery-hero-content">
    <span class="recovery-hero-icon"><?=ui_icon('shield','lg')?></span>
    <h2>بازگشت امن به حساب کاربری</h2>
    <p>با شماره همراه ثبت‌شده در حساب خود، رمز عبورتان را در چند مرحله ساده بازیابی کنید.</p>
    <ul>
      <li><?=ui_icon('info')?> دریافت کد یک‌بارمصرف از طریق پیامک</li>
      <li><?=ui_icon('clock')?> اعتبار کد به مدت ۱۰ دقیقه</li>
      <li><?=ui_icon('lock')?> بدون ارسال لینک از طریق ایمیل</li>
    </ul>
  </div>
  <div class="recovery-hero-foot">نسخه <?=h(app_version())?> <span>•</span> ارتباط امن و محافظت‌شده</div>
</aside>
<main class="login-pane recovery-pane">
  <section class="login-box recovery-box" aria-labelledby="recovery-title">
    <a class="recovery-back" href="login.php"><?=ui_icon('arrow')?> بازگشت به ورود</a>
    <div class="recovery-heading">
      <span class="recovery-heading-icon"><?=ui_icon('lock','lg')?></span>
      <div><h1 id="recovery-title">بازیابی رمز عبور</h1><p class="sub">مراحل زیر را به‌ترتیب انجام دهید.</p></div>
    </div>
    <?php if($message):?><div class="recovery-alert recovery-alert-success" role="status"><?=ui_icon('check')?> <span><?=h($message)?></span></div><?php endif?>
    <?php if($error):?><div class="recovery-alert recovery-alert-error" role="alert"><?=ui_icon('alert')?> <span><?=h($error)?></span></div><?php endif?>

    <section class="recovery-step" aria-labelledby="step-one-title">
      <div class="recovery-step-head"><span class="recovery-step-number">۱</span><div><h2 id="step-one-title">دریافت کد تأیید</h2><p>شماره همراه متصل به حساب خود را وارد کنید.</p></div></div>
      <form method="post" autocomplete="on" class="recovery-form">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <label for="recovery-mobile">شماره تلفن همراه</label>
        <div class="recovery-input-wrap"><span class="recovery-input-icon"><?=ui_icon('info')?></span><input id="recovery-mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="0912 345 6789" value="<?=h($mobileForForm)?>" required></div>
        <p class="recovery-field-help">کد فقط به شماره همراه ثبت‌شده در حساب ارسال می‌شود.</p>
        <button type="submit" class="recovery-primary-btn">ارسال کد پیامکی <?=ui_icon('arrow')?></button>
      </form>
    </section>

    <div class="recovery-divider"><span>پس از دریافت پیامک</span></div>

    <section class="recovery-step recovery-step-reset" aria-labelledby="step-two-title">
      <div class="recovery-step-head"><span class="recovery-step-number">۲</span><div><h2 id="step-two-title">ثبت رمز عبور جدید</h2><p>کد شش‌رقمی پیامک‌شده را وارد کنید.</p></div></div>
      <form method="post" action="reset-password.php" autocomplete="on" class="recovery-form" id="recovery-reset-form">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <label for="reset-mobile">شماره همراه</label>
        <div class="recovery-input-wrap"><span class="recovery-input-icon"><?=ui_icon('info')?></span><input id="reset-mobile" name="mobile" type="tel" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="0912 345 6789" value="<?=h($mobileForForm)?>" required></div>
        <label for="reset-code">کد تأیید پیامک</label>
        <input id="reset-code" class="recovery-code-input" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9۰-۹٠-٩]{6}" maxlength="6" placeholder="— — — — — —" dir="ltr" required>
        <div class="recovery-password-grid">
          <div><label for="reset-password">رمز عبور جدید</label><input id="reset-password" type="password" name="password" minlength="12" maxlength="4096" autocomplete="new-password" placeholder="حداقل ۱۲ نویسه" required></div>
          <div><label for="reset-password-confirm">تکرار رمز عبور</label><input id="reset-password-confirm" type="password" name="password_confirm" minlength="12" maxlength="4096" autocomplete="new-password" placeholder="تکرار رمز جدید" required></div>
        </div>
        <p class="recovery-field-help">برای امنیت بیشتر، رمز جدید باید حداقل ۱۲ نویسه داشته باشد.</p>
        <button type="submit" class="recovery-primary-btn">تأیید کد و تغییر رمز <?=ui_icon('check')?></button>
      </form>
    </section>
    <p class="recovery-footer-note"><?=ui_icon('shield')?> کد تأیید را در اختیار دیگران قرار ندهید.</p>
  </section>
</main>
<script>
(()=>{
 const mobile=document.getElementById('recovery-mobile');
 const resetMobile=document.getElementById('reset-mobile');
 const resetForm=document.getElementById('recovery-reset-form');
 const syncMobile=()=>{if(mobile&&resetMobile)resetMobile.value=mobile.value;};
 mobile?.addEventListener('input',syncMobile);
 resetForm?.addEventListener('submit',e=>{
   const a=document.getElementById('reset-password');
   const b=document.getElementById('reset-password-confirm');
   if(a&&b&&a.value!==b.value){e.preventDefault();b.setCustomValidity('تکرار رمز عبور با رمز جدید یکسان نیست.');b.reportValidity();}
   else if(b)b.setCustomValidity('');
 });
 document.getElementById('reset-password-confirm')?.addEventListener('input',e=>e.currentTarget.setCustomValidity(''));
})();
</script>
</body></html>
