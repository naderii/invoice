<?php
$canInvoices=InvoiceAccessControl::has($db,$actor,'invoices.view');
$todayHome=invoice_today_fa();
$roleLabel=$isAdmin?'مدیر کل':'فضای کاری اختصاصی';
$roleHint=$isAdmin?'نمای کلی اسناد همه کاربران':'نمایش اطلاعات و فاکتورهای حساب شما';
$kpis=[
 ['مشتریان فعال',$counts['customers'],'users','customers.view' ,'app.php?page=customers','مشترک بین کاربران'],
 ['پیش‌نویس‌ها',$counts['draft'],'clock','invoices.view',$canInvoices?'app.php?page=invoices&state=draft':'','نیازمند تکمیل'],
 ['فاکتورهای صادرشده',$counts['issued'],'check','invoices.view',$canInvoices?'app.php?page=invoices&state=issued':'','اسناد نهایی'],
 ['فاکتورهای دارای مانده',$counts['unpaid'],'wallet','invoices.view',$canInvoices?'app.php?page=invoices&state=issued':'','نیازمند پیگیری'],
];
?>
<section class="home-hero" aria-label="خلاصه داشبورد">
  <div class="home-hero-copy">
    <span class="home-eyebrow"><?=ui_icon('sparkles','sm')?> فضای کاری شما</span>
    <h2>همه‌چیز برای مدیریت فروش، یک‌جا</h2>
    <p><?=h($roleHint)?>؛ مشتریان و کالاها به‌صورت مشترک در دسترس هستند.</p>
    <div class="home-hero-meta"><span class="home-role"><?=ui_icon($isAdmin?'shield':'user','sm')?><?=h($roleLabel)?></span><span><?=ui_icon('calendar','sm')?><?=h($todayHome['weekday'].' '.$todayHome['date'])?></span></div>
  </div>
  <div class="home-hero-actions no-print">
    <?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a class="btn home-primary" href="app.php?page=new"><?=ui_icon('plus')?> صدور سند جدید</a><?php endif?>
    <?php if(InvoiceAccessControl::has($db,$actor,'reports.view')):?><a class="btn home-secondary" href="app.php?page=reports"><?=ui_icon('chart')?> گزارش‌های مالی</a><?php endif?>
  </div>
  <span class="home-hero-decoration" aria-hidden="true"><?=ui_icon('calc')?></span>
</section>

<div class="home-section-title"><div><h2>نمای کلی</h2><p>خلاصه وضعیت اطلاعات و اسناد</p></div><span class="home-scope"><?=h($isAdmin?'تمام کاربران':'حساب کاربری شما')?></span></div>
<div class="grid home-kpis">
<?php foreach($kpis as [$label,$value,$icon,$permission,$href,$hint]): $visible=$permission==='' || InvoiceAccessControl::has($db,$actor,$permission); if(!$visible) continue; ?>
  <div class="card kpi home-kpi home-kpi-<?=h($icon)?>">
    <div class="home-kpi-copy"><div class="muted"><?=h($label)?></div><div class="stat"><?=number_format((int)$value)?></div><span class="home-kpi-hint"><?=h($hint)?></span></div>
    <span class="kpi-icon <?=h($icon==='check'?'ok':($icon==='clock'?'warn':($icon==='wallet'?'bad':'')))?>"><?=ui_icon($icon,'lg')?></span>
    <?php if($href!==''):?><a class="kpi-link" href="<?=h($href)?>" aria-label="مشاهده <?=h($label)?>"></a><?php endif?>
  </div>
<?php endforeach?>
</div>

<div class="home-lower-grid">
  <section class="section card home-recent">
    <div class="sectionhead home-recent-head"><div><h2>آخرین اسناد</h2><p>آخرین فاکتورها و پیش‌فاکتورهای ثبت‌شده</p></div><?php if($canInvoices):?><a class="btn light sm" href="app.php?page=invoices">مشاهده همه <?=ui_icon('arrow','sm')?></a><?php endif?></div>
    <?php if(!$recent):?><div class="empty home-empty"><?=ui_icon('file')?><b>هنوز سندی ثبت نشده است.</b><span>اولین فاکتور یا پیش‌فاکتور خود را ایجاد کنید.</span><?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a class="btn sm" href="app.php?page=new"><?=ui_icon('plus','sm')?> ایجاد اولین سند</a><?php endif?></div>
    <?php else:?><div class="tablewrap"><table class="stack"><thead><tr><th>شماره</th><th>نوع</th><th>مشتری</th><th class="amount">مبلغ کل</th><th>وضعیت</th><th></th></tr></thead><tbody>
    <?php foreach($recent as $r):?><tr data-href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><td data-label="شماره"><a class="doc-no" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><?=h($r['number']?:'پیش‌نویس #'.$r['id'])?></a></td><td data-label="نوع"><?=h(ui_doc_type_label((string)$r['doc_type']))?></td><td data-label="مشتری"><?=h($r['customer_name'])?></td><td class="amount" data-label="مبلغ کل"><?=money_fa($r['grand_total'])?> <span class="muted">تومان</span></td><td data-label="وضعیت"><?=ui_state_tag((string)$r['state'])?></td><td class="row-actions"><a class="btn light sm" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>">جزئیات</a></td></tr>
    <?php endforeach?></tbody></table></div><?php endif?>
  </section>
  <aside class="home-sidecards">
    <section class="card home-shortcuts"><div class="sectionhead"><div><h2>دسترسی سریع</h2><p>کارهای پرکاربرد</p></div><?=ui_icon('zap','lg')?></div>
      <?php if(InvoiceAccessControl::has($db,$actor,'customers.manage')):?><a class="home-shortcut" href="app.php?page=customers#customerForm"><span class="shortcut-icon blue"><?=ui_icon('user')?></span><span><b>ثبت مشتری جدید</b><small>افزودن شخص یا شرکت</small></span><?=ui_icon('arrow','sm')?></a><?php endif?>
      <?php if(InvoiceAccessControl::has($db,$actor,'catalog.manage')):?><a class="home-shortcut" href="app.php?page=catalog"><span class="shortcut-icon violet"><?=ui_icon('package')?></span><span><b>مدیریت کالا و خدمات</b><small>مشاهده فهرست مشترک</small></span><?=ui_icon('arrow','sm')?></a><?php endif?>
      <a class="home-shortcut" href="app.php?page=settings"><span class="shortcut-icon amber"><?=ui_icon('building')?></span><span><b>پروفایل فروشنده</b><small>اطلاعات و لوگوی اختصاصی</small></span><?=ui_icon('arrow','sm')?></a>
      <?php if($isAdmin):?><a class="home-shortcut" href="app.php?page=activity"><span class="shortcut-icon green"><?=ui_icon('clock')?></span><span><b>آخرین فعالیت‌ها</b><small>ورودها و رویدادهای کاربران</small></span><?=ui_icon('arrow','sm')?></a><?php endif?>
    </section>
    <section class="home-note"><span class="home-note-icon"><?=ui_icon('shield')?></span><div><b>اطلاعات با دسترسی کنترل‌شده</b><p><?=h($isAdmin?'شما نمای کلی اسناد کاربران را مشاهده می‌کنید.':'فاکتورها و گزارش‌های مالی فقط متعلق به حساب شما هستند.')?> اطلاعات مشتریان و کالاها مشترک است.</p></div></section>
  </aside>
</div>
