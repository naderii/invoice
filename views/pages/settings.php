<?php
// Resolve the seller logo from the persisted company profile. Restrict the
// path to the application-managed upload directory before rendering it.
$logoPath = (string)($sp['logo_path'] ?? '');
$logo = preg_match('~\Auploads/company/[a-f0-9]{40}\.(?:png|jpg|webp)\z~i', $logoPath)
    ? $logoPath
    : '';
?><div class="notice">این پروفایل فقط متعلق به حساب کاربری شماست و در سربرگ و پاصفحه فاکتورهای جدید درج می‌شود. مشتریان، کالاها و فاکتورها بین کاربران مشترک‌اند. اطلاعات هر فاکتور هنگام ایجاد ذخیره می‌شود تا اسناد قدیمی با تغییر مشخصات شما عوض نشوند.</div><div class="card"><div class="sectionhead"><h2>مشخصات رسمی فروشنده</h2></div><form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="company_save"><div class="formgrid">
<label>نام رسمی شرکت / فروشنده *<input name="company_name" required maxlength="190" value="<?=h((string)($sp['company_name']??$cfg['seller']['name']??''))?>"></label>
<label>نام تجاری (اختیاری)<input name="brand_name" maxlength="190" value="<?=h((string)($sp['brand_name']??''))?>"></label>
<label>شناسه ملی / کد ملی<input name="national_id" maxlength="20" value="<?=h((string)($sp['national_id']??''))?>"></label>
<label>کد اقتصادی<input name="economic_code" maxlength="30" value="<?=h((string)($sp['economic_code']??''))?>"></label>
<label>شماره ثبت<input name="registration_number" maxlength="40" value="<?=h((string)($sp['registration_number']??''))?>"></label>
<label>شناسه مالیاتی<input name="tax_id" maxlength="40" value="<?=h((string)($sp['tax_id']??''))?>"></label>
<label>تلفن ثابت<input name="phone" maxlength="30" value="<?=h((string)($sp['phone']??''))?>"></label>
<label>شماره همراه<input name="mobile" maxlength="30" value="<?=h((string)($sp['mobile']??''))?>"></label>
<label>ایمیل<input type="email" name="email" maxlength="190" value="<?=h((string)($sp['email']??''))?>"></label>
<label>وب‌سایت<input name="website" type="url" placeholder="https://example.com" maxlength="190" value="<?=h((string)($sp['website']??''))?>"></label>
<label>کد پستی<input name="postal_code" maxlength="20" value="<?=h((string)($sp['postal_code']??''))?>"></label>
<label style="grid-column:1/-1">نشانی کامل فروشنده<textarea name="address" maxlength="2000"><?=h((string)($sp['address']??''))?></textarea></label>
</div><div class="section"><h3>اطلاعات پرداخت</h3><div class="formgrid"><label>نام بانک<input name="bank_name" maxlength="100" value="<?=h((string)($sp['bank_name']??''))?>"></label><label>شماره شبا<input name="iban" maxlength="34" placeholder="IR..." value="<?=h((string)($sp['iban']??''))?>"></label><label>شماره حساب<input name="account_number" maxlength="40" value="<?=h((string)($sp['account_number']??''))?>"></label></div></div><div class="section"><h3>لوگو و متن پایانی فاکتور</h3><div class="formgrid"><label style="grid-column:1/-1">لوگوی شرکت (PNG / JPG / WEBP، حداکثر ۲ مگابایت)<input type="file" name="company_logo" accept="image/png,image/jpeg,image/webp"></label><?php if($logo!==''):?><div class="kv" style="grid-column:1/-1"><small>لوگوی فعلی</small><img src="<?=h($logo)?>" alt="لوگوی فروشنده" style="max-width:180px;max-height:100px;object-fit:contain;background:#fff;padding:8px;border:1px solid #e5eaf1;border-radius:8px"><label class="check"><input type="checkbox" name="remove_logo" value="1"> حذف لوگوی فعلی</label></div><?php endif?><label style="grid-column:1/-1">پیام پایانی / شرایط فروش<textarea name="footer_message" maxlength="1000" placeholder="از خرید شما سپاسگزاریم. لطفاً هنگام واریز، شماره فاکتور را در توضیحات درج کنید."><?=h((string)($sp['footer_message']??''))?></textarea></label></div></div><div class="actions"><button class="btn green">ذخیره اطلاعات فروشنده</button></div></form></div>
