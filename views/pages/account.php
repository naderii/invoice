<?php
$accountName=(string)(($_SESSION['full_name']??'')?:($_SESSION['username']??''));
?>
<div class="card" style="max-width:680px">
  <div class="sectionhead"><div><h2>امنیت حساب کاربری</h2><p class="muted"><?=h($accountName)?> · تغییر رمز عبور</p></div></div>
  <p class="muted">برای تغییر رمز، ابتدا رمز فعلی را وارد کنید. پس از ذخیره، نشست‌های فعال دیگر این حساب باطل می‌شوند و نشست فعلی باقی می‌ماند.</p>
  <form method="post" action="app.php?page=account" class="formgrid" autocomplete="off">
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <input type="hidden" name="action" value="change_password">
    <input type="hidden" name="return" value="app.php?page=account">
    <label>رمز عبور فعلی<input type="password" name="current_password" autocomplete="current-password" required maxlength="4096"></label>
    <label>رمز عبور جدید<input type="password" name="new_password" autocomplete="new-password" minlength="12" required maxlength="4096"></label>
    <label>تکرار رمز عبور جدید<input type="password" name="new_password_confirm" autocomplete="new-password" minlength="12" required maxlength="4096"></label>
    <div class="actions"><button class="btn green" type="submit">ذخیره رمز جدید</button></div>
  </form>
  <p class="muted" style="margin-top:12px">رمز جدید باید حداقل ۱۲ نویسه داشته باشد و با رمز فعلی متفاوت باشد.</p>
</div>
