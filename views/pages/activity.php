<?php
$eventLabels = [
 'login_success'=>'ورود موفق','login_failed'=>'ورود ناموفق','login_blocked'=>'ورود مسدودشده','logout'=>'خروج',
 'create_draft'=>'ایجاد پیش‌نویس','update_draft'=>'ویرایش پیش‌نویس','delete_draft'=>'حذف پیش‌نویس','issue'=>'صدور فاکتور','pay'=>'ثبت پرداخت','cancel'=>'ابطال فاکتور','refund'=>'ثبت بازپرداخت','reverse_payment'=>'برگشت پرداخت','apply_credit'=>'اعمال اعتبار','convert_proforma'=>'تبدیل پیش‌فاکتور',
 'create'=>'ایجاد','update'=>'ویرایش','toggle_active'=>'تغییر وضعیت','quick_create'=>'ثبت سریع','create_user'=>'ایجاد کاربر','update_user'=>'ویرایش کاربر','toggle_user'=>'تغییر وضعیت کاربر','save_role'=>'ذخیره نقش','password_change'=>'تغییر رمز عبور','password_reset'=>'بازیابی رمز عبور',
];
$eventLabel = static fn(string $action):string => $eventLabels[$action] ?? $action;
$filterFrom=(string)($_GET['from']??''); $filterTo=(string)($_GET['to']??'');
?>
<div class="sectionhead"><div><h2>آخرین فعالیت‌ها</h2><p class="muted">ورودها، خروج‌ها و عملیات ثبت‌شده در سامانه؛ فقط قابل مشاهده برای مدیر کل.</p></div><span class="tag"><?=number_format(count($activityRows))?> رویداد</span></div>
<div class="card">
 <form method="get" class="formgrid" style="align-items:end">
  <input type="hidden" name="page" value="activity">
  <label>کاربر<select name="user_id"><option value="0">همه کاربران</option><?php foreach($activityUsers as $au):?><option value="<?=(int)$au['id']?>" <?=$activityFilterUser===(int)$au['id']?'selected':''?>><?=h(($au['full_name']?:$au['username']).' ('.$au['username'].')')?></option><?php endforeach?></select></label>
  <label>از تاریخ<input type="date" name="from" value="<?=h($filterFrom)?>"></label>
  <label>تا تاریخ<input type="date" name="to" value="<?=h($filterTo)?>"></label>
  <div class="actions"><button class="btn">اعمال فیلتر</button><a class="btn gray" href="app.php?page=activity">پاک‌کردن</a></div>
 </form>
</div>
<div class="card">
 <?php if(!$activityRows):?><div class="empty">فعالیتی برای فیلتر انتخاب‌شده پیدا نشد.</div><?php else:?>
 <div class="tablewrap"><table class="stack"><thead><tr><th>زمان</th><th>کاربر</th><th>فعالیت</th><th>موضوع</th><th>IP</th><th>دستگاه / مرورگر</th></tr></thead><tbody>
 <?php foreach($activityRows as $row): $isAuth=($row['entity']==='auth'); $detailText=''; if(!empty($row['details'])){$decoded=json_decode((string)$row['details'],true); if(is_array($decoded)) $detailText=implode(' · ',array_map(static fn($k,$v)=>$k.': '.(is_scalar($v)?(string)$v:'…'),array_keys($decoded),array_values($decoded)));} ?>
 <tr><td data-label="زمان"><strong><?=h((string)$row['created_at'])?></strong></td><td data-label="کاربر"><strong><?=h((string)$row['user_label'])?></strong><small style="display:block"><?=h((string)($row['username']??''))?></small></td><td data-label="فعالیت"><span class="tag <?=$row['action']==='login_failed'||$row['action']==='login_blocked'?'red':''?>"><?=h($eventLabel((string)$row['action']))?></span><?php if($detailText!==''):?><small style="display:block;margin-top:4px"><?=h($detailText)?></small><?php endif?></td><td data-label="موضوع"><?=h((string)$row['entity'])?><?=((int)$row['entity_id']>0 && !$isAuth)?' #'.(int)$row['entity_id']:''?></td><td data-label="IP"><code><?=h((string)($row['ip_address']?:'—'))?></code></td><td data-label="دستگاه / مرورگر"><small><?=h((string)($row['user_agent']?:'—'))?></small></td></tr>
 <?php endforeach?>
 </tbody></table></div><p class="muted" style="margin-top:12px">حداکثر ۳۰۰ رویداد اخیر نمایش داده می‌شود. رویدادهای ورود شامل IP و مشخصات مرورگر هستند؛ رویدادهای عملیاتی از سابقه ثبت‌شده سیستم خوانده می‌شوند.</p>
 <?php endif?>
</div>
