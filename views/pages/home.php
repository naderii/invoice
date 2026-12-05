<?php
$canInvoices=InvoiceAccessControl::has($db,$actor,'invoices.view');
$kpis=[
 ['مشتریان فعال',$counts['customers'],'users','',InvoiceAccessControl::has($db,$actor,'customers.view')?'app.php?page=customers':''],
 ['پیش‌نویس‌ها',$counts['draft'],'clock','warn',$canInvoices?'app.php?page=invoices&state=draft':''],
 ['فاکتورهای صادرشده',$counts['issued'],'check','ok',$canInvoices?'app.php?page=invoices&state=issued':''],
 ['فاکتورهای دارای مانده',$counts['unpaid'],'wallet','bad',$canInvoices?'app.php?page=invoices&state=issued':''],
];
?>
<div class="grid">
<?php foreach($kpis as [$label,$value,$icon,$tone,$href]):?>
  <div class="card kpi"><div><div class="muted"><?=h($label)?></div><div class="stat"><?=number_format((int)$value)?></div></div><span class="kpi-icon <?=h($tone)?>"><?=ui_icon($icon,'lg')?></span><?php if($href!==''):?><a class="kpi-link" href="<?=h($href)?>" aria-label="<?=h($label)?>"></a><?php endif?></div>
<?php endforeach?>
</div>
<div class="quick-actions no-print">
<?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a href="app.php?page=new"><span class="qa-icon"><?=ui_icon('plus')?></span><span>سند جدید<small>فاکتور یا پیش‌فاکتور</small></span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'customers.manage')):?><a href="app.php?page=customers#customerForm"><span class="qa-icon"><?=ui_icon('user')?></span><span>مشتری جدید<small>ثبت شخص حقیقی/حقوقی</small></span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'reports.view')):?><a href="app.php?page=reports"><span class="qa-icon"><?=ui_icon('chart')?></span><span>گزارش ماه جاری<small>فروش، تسویه و مانده</small></span></a><?php endif?>
</div>
<div class="section card"><div class="sectionhead"><h2>آخرین اسناد</h2><?php if($canInvoices):?><a class="btn light sm" href="app.php?page=invoices">مشاهده همه</a><?php endif?></div>
<?php if(!$recent):?><div class="empty"><?=ui_icon('file')?><b>هنوز سندی ثبت نشده است.</b><span>با «سند جدید» اولین فاکتور را بسازید.</span></div>
<?php else:?><div class="tablewrap"><table class="stack"><thead><tr><th>شماره</th><th>نوع</th><th>مشتری</th><th class="amount">مبلغ کل</th><th>وضعیت</th><th></th></tr></thead><tbody>
<?php foreach($recent as $r):?><tr data-href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><td data-label="شماره"><a class="doc-no" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><?=h($r['number']?:'پیش‌نویس #'.$r['id'])?></a></td><td data-label="نوع"><?=h(ui_doc_type_label((string)$r['doc_type']))?></td><td data-label="مشتری"><?=h($r['customer_name'])?></td><td class="amount" data-label="مبلغ کل"><?=money_fa($r['grand_total'])?> <span class="muted">تومان</span></td><td data-label="وضعیت"><?=ui_state_tag((string)$r['state'])?></td><td class="row-actions"><a class="btn light sm" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>">مشاهده</a></td></tr>
<?php endforeach?></tbody></table></div><?php endif?></div>
