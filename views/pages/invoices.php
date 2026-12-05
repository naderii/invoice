<?php
$tabs=[''=>'همه','draft'=>'پیش‌نویس','issued'=>'صادرشده','cancelled'=>'باطل‌شده'];
$tabUrl=static fn(string $s)=>'app.php?page=invoices'.($s!==''?'&state='.$s:'').((string)$q!==''?'&q='.rawurlencode((string)$q):'');
?>
<div class="card">
<div class="toolbar">
  <div class="seg" role="tablist" aria-label="فیلتر وضعیت"><?php foreach($tabs as $k=>$label):?><a class="<?=$state===$k?'on':''?>" href="<?=h($tabUrl($k))?>"<?=$state===$k?' aria-current="page"':''?>><?=h($label)?></a><?php endforeach?></div>
  <?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a class="btn sm" href="app.php?page=new"><?=ui_icon('plus','sm')?> سند جدید</a><?php endif?>
</div>
<form method="get" class="searchbar" role="search" style="margin-bottom:16px"><input type="hidden" name="page" value="invoices"><input type="hidden" name="state" value="<?=h($state)?>"><?=ui_icon('search')?><input type="search" name="q" value="<?=h($q)?>" placeholder="جست‌وجوی شماره سند، مشتری یا شناسه" aria-label="جست‌وجو"><button class="btn light">جست‌وجو</button></form>
<?php if(!$rows):?><div class="empty"><?=ui_icon('file')?><b>سندی برای نمایش وجود ندارد.</b><?php if($q!==''||$state!==''):?><a href="app.php?page=invoices">پاک کردن فیلترها</a><?php endif?></div>
<?php else:?><div class="tablewrap"><table class="stack"><thead><tr><th>شماره / شناسه</th><th>نوع</th><th>مشتری</th><th class="amount">مبلغ</th><th>وضعیت</th><th>تاریخ ثبت</th><th></th></tr></thead><tbody>
<?php foreach($rows as $r):?><tr data-href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><td data-label="شماره / شناسه"><a class="doc-no" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>"><?=h($r['number']?:'پیش‌نویس #'.$r['id'])?></a></td><td data-label="نوع"><?=h(ui_doc_type_label((string)$r['doc_type']))?></td><td data-label="مشتری"><?=h($r['customer_name'])?></td><td class="amount" data-label="مبلغ"><?=money_fa($r['grand_total'])?> <span class="muted">تومان</span></td><td data-label="وضعیت"><?=ui_state_tag((string)$r['state'])?></td><td data-label="تاریخ ثبت"><span class="num"><?=h($r['created_at'])?></span></td><td class="row-actions"><a class="btn light sm" href="app.php?page=invoice&amp;id=<?=(int)$r['id']?>">جزئیات</a></td></tr>
<?php endforeach?></tbody></table></div><?php endif?>
</div>
<?php require __DIR__ . '/_pagination.php'; ?>
