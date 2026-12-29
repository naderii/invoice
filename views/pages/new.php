<?php
$canCust=InvoiceAccessControl::has($db,$actor,'customers.manage');
$canCat=InvoiceAccessControl::has($db,$actor,'catalog.manage');
$nfRow=function(string $k): string {
    ob_start(); ?>
<article class="nf-row">
  <input type="hidden" name="row_key[]" value="<?=h($k)?>">
  <span class="nf-idx" aria-hidden="true"></span>
  <label class="nf-f nf-desc"><span class="nf-lab">شرح کالا یا خدمت</span>
    <input name="description[]" required maxlength="500" autocomplete="off" data-catalog-search placeholder="شرح کالا یا خدمت — برای جست‌وجو در فهرست تایپ کنید">
  </label>
  <div class="nf-fields">
    <label class="nf-f nf-qty"><span class="nf-lab">تعداد</span><input name="quantity[]" value="1" required inputmode="decimal"></label>
    <label class="nf-f nf-price"><span class="nf-lab">قیمت واحد (تومان)</span><input name="unit_price[]" value="0" required inputmode="numeric"></label>
    <label class="nf-f nf-disc"><span class="nf-lab">تخفیف ردیف</span><input name="line_discount[]" value="0" inputmode="numeric"></label>
    <div class="nf-f nf-tax tax-field">
      <label class="nf-switch"><input type="checkbox" name="taxable[<?=h($k)?>]" value="1"><span>مالیات</span></label>
      <input class="nf-rate" name="tax_rate[]" value="10" inputmode="decimal" aria-label="نرخ مالیات (درصد)"><span class="nf-pct" aria-hidden="true">٪</span>
    </div>
    <div class="nf-f nf-total" data-line-total><span class="nf-lab">جمع ردیف</span><b>—</b></div>
  </div>
  <div class="nf-acts">
    <button type="button" class="nf-icon-btn" onclick="duplicateLine(this)" aria-label="کپی این ردیف" title="کپی ردیف"><?=ui_icon('copy','sm')?></button>
    <button type="button" class="nf-icon-btn nf-del" onclick="removeLine(this)" aria-label="حذف این ردیف" title="حذف ردیف"><?=ui_icon('trash','sm')?></button>
  </div>
</article>
<?php return (string)ob_get_clean();
};
?>
<form method="post" class="nf" id="invoiceForm">
  <input type="hidden" name="csrf" value="<?=h(csrf())?>">
  <input type="hidden" name="action" value="invoice_create">
  <input type="hidden" name="return" value="app.php?page=new">

  <section class="nf-card nf-top" aria-label="اطلاعات سند">
    <div class="nf-field">
      <span class="nf-label" id="custLabel">مشتری <span class="required-mark">*</span></span>
      <span class="field-with-action">
        <select name="customer_id" id="invoiceCustomer" aria-labelledby="custLabel" data-can-create="<?=$canCust?'1':'0'?>" required>
          <option value="">انتخاب مشتری</option>
          <?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=h($c['name'])?><?=!empty($c['mobile'])?' · '.h($c['mobile']):''?><?=!empty($c['national_id'])?' · '.h($c['national_id']):''?><?=!empty($c['economic_code'])?' · '.h($c['economic_code']):''?></option><?php endforeach?>
        </select>
        <?php if($canCust):?><button type="button" class="btn light sm" onclick="openQuickModal('customer')" aria-haspopup="dialog"><?=ui_icon('plus','sm')?> مشتری جدید</button><?php endif?>
      </span>
    </div>
    <div class="nf-field">
      <span class="nf-label" id="docTypeLabel">نوع سند</span>
      <input type="hidden" name="type" id="invoiceDocType" value="INV">
      <div class="nf-seg" role="radiogroup" aria-labelledby="docTypeLabel">
        <button type="button" role="radio" aria-checked="true" data-type="INV">فاکتور رسمی</button>
        <button type="button" role="radio" aria-checked="false" data-type="PRO">پیش‌فاکتور</button>
        <button type="button" role="radio" aria-checked="false" data-type="OFF">غیررسمی</button>
      </div>
      <small class="field-help" id="docTypeHelp"></small>
    </div>
  </section>

  <section class="nf-card" aria-labelledby="itemsTitle">
    <div class="nf-head">
      <div><h2 id="itemsTitle">اقلام</h2><p>کالا یا خدمت را تایپ کنید تا از فهرست پیدا شود؛ قیمت خودکار پر می‌شود.</p></div>
      <div class="nf-head-actions">
        <?php if($canCat):?><button type="button" class="btn light sm" onclick="openQuickModal('catalog')" aria-haspopup="dialog"><?=ui_icon('plus','sm')?> کالای جدید</button><?php endif?>
        <button type="button" class="btn sm" onclick="addLine()"><?=ui_icon('plus','sm')?> افزودن ردیف</button>
      </div>
    </div>
    <div class="nf-cols" aria-hidden="true">
      <span></span><span>شرح کالا / خدمت</span><span>تعداد</span><span>قیمت واحد</span><span>تخفیف</span><span class="tax-field">مالیات</span><span>جمع ردیف</span><span></span>
    </div>
    <div id="lines" class="nf-rows" data-can-create-catalog="<?=$canCat?'1':'0'?>">
<?=$nfRow('0')?>
    </div>
    <button type="button" class="nf-add" onclick="addLine()"><?=ui_icon('plus')?> افزودن ردیف دیگر</button>
  </section>

  <div class="nf-bottom">
    <section class="nf-card" aria-labelledby="adjTitle">
      <div class="nf-head"><div><h2 id="adjTitle">تخفیف، هزینه و توضیحات</h2><p>همه اختیاری هستند.</p></div></div>
      <div class="nf-adj">
        <label>تخفیف کلی (تومان)<input name="global_discount" value="0" inputmode="numeric"><small class="field-help">بین ردیف‌ها تقسیم می‌شود.</small></label>
        <label>هزینه جانبی (تومان)<input name="extra_cost" value="0" inputmode="numeric"><small class="field-help">مثل حمل یا بسته‌بندی.</small></label>
      </div>
      <label class="nf-notes">توضیحات سند<textarea name="notes" rows="3" placeholder="شرایط پرداخت، مهلت اعتبار یا هر نکته‌ای که باید روی سند چاپ شود"></textarea></label>
    </section>

    <section class="nf-sum" id="totalsCard" aria-label="خلاصه مبالغ">
      <div class="nf-sum-head"><h2>خلاصه مبلغ</h2><span><b id="tCount">۰</b> قلم معتبر</span></div>
      <div class="nf-sum-rows">
        <div class="totals-row"><span>جمع ردیف‌ها (پس از تخفیف ردیفی)</span><b id="tSumNet">۰</b></div>
        <div class="totals-row minus" id="tDiscountRow" hidden><span>تخفیف کلی</span><b>− <span id="tDiscount">۰</span></b></div>
        <div class="totals-row" id="tTaxRow"><span>مالیات و عوارض</span><b id="tTax">۰</b></div>
        <div class="totals-row" id="tExtraRow" hidden><span>هزینه جانبی</span><b id="tExtra">۰</b></div>
      </div>
      <div class="nf-grand"><span>مبلغ قابل پرداخت</span><strong><span id="tGrand">۰</span> <small>تومان</small></strong></div>
      <div class="totals-words" id="tWords" aria-live="polite"></div>
      <div class="totals-error" id="tError" role="status" hidden></div>
      <p class="nf-sum-note">این مبلغ پیش‌نمایش است؛ محاسبه نهایی هنگام ذخیره در سرور انجام می‌شود.</p>
    </section>
  </div>

  <div class="nf-bar">
    <div class="nf-bar-sum"><small><span id="tCount2">۰</span> قلم · مبلغ نهایی</small><b><span id="tGrand2">۰</span> <i>تومان</i></b></div>
    <div class="nf-bar-actions"><a class="btn gray nf-cancel" href="app.php">انصراف</a><button class="btn green" type="submit">ذخیره پیش‌نویس <?=ui_icon('arrow','sm')?></button></div>
  </div>
  <p class="keyboard-hint nf-kbd"><b>راهنمای صفحه‌کلید:</b> <span class="kbd">Enter</span> فیلد بعدی · <span class="kbd">Alt</span>+<span class="kbd">N</span> ردیف جدید · <span class="kbd">Ctrl</span>+<span class="kbd">S</span> ذخیره</p>
  <template id="nfRowTpl"><?=$nfRow('__K__')?></template>
</form>

<dialog class="quick-dialog" id="quickCreateDialog" aria-labelledby="quickDialogTitle">
  <form id="quickCreateForm" method="dialog" novalidate>
    <div class="quick-dialog-head"><div><span class="eyebrow" id="quickDialogEyebrow">ثبت سریع</span><h2 id="quickDialogTitle">افزودن مورد جدید</h2><p id="quickDialogDescription">اطلاعات را وارد کنید؛ پس از ثبت به همین فاکتور برمی‌گردید.</p></div><button type="button" class="quick-dialog-close" onclick="closeQuickModal()" aria-label="بستن">×</button></div>
    <div id="quickCustomerFields" hidden>
      <label>نوع مشتری<select name="quick_customer_type" id="quickCustomerType"><option value="individual">شخص حقیقی</option><option value="company">شخص حقوقی / شرکت</option></select></label>
      <label id="quickCustomerNameLabel">نام و نام خانوادگی <span class="required-mark">*</span><input name="quick_customer_name" id="quickCustomerName" maxlength="190" autocomplete="name" required placeholder="نام مشتری"></label>
      <label>شماره همراه (اختیاری)<input name="quick_customer_mobile" id="quickCustomerMobile" maxlength="30" inputmode="tel" autocomplete="tel" placeholder="09..."></label>
    </div>
    <div id="quickCatalogFields" hidden>
      <label>نوع قلم<select name="quick_item_type" id="quickItemType"><option value="product">کالا</option><option value="service">خدمت</option></select></label>
      <label>نام کالا یا خدمت <span class="required-mark">*</span><input name="quick_item_name" id="quickItemName" maxlength="190" required placeholder="نامی که در فاکتور نمایش داده می‌شود"></label>
      <div class="formgrid"><label>قیمت فروش (تومان)<input name="quick_item_price" id="quickItemPrice" type="number" min="0" step="1" value="0" inputmode="numeric"></label><label>واحد<select name="quick_item_unit" id="quickItemUnit"><option value="عدد">عدد</option><option value="دستگاه">دستگاه</option><option value="ساعت">ساعت</option><option value="روز">روز</option><option value="ماه">ماه</option><option value="متر">متر</option><option value="خدمت">خدمت</option></select></label></div>
    </div>
    <div class="quick-dialog-error" id="quickDialogError" role="alert" hidden></div>
    <div class="quick-dialog-actions"><button type="button" class="btn gray" onclick="closeQuickModal()">انصراف</button><button type="submit" class="btn green" id="quickDialogSubmit">ثبت و افزودن به فاکتور</button></div>
  </form>
</dialog>
<div class="ui-toast" id="invoiceToast" role="status" aria-live="polite" hidden></div>
<script>
const invoiceCatalog=<?=json_encode(array_map(static fn($x)=>['id'=>(int)$x['id'],'type'=>$x['item_type'],'name'=>$x['name'],'unit'=>$x['unit'],'price'=>(int)$x['sale_price'],'sku'=>$x['sku']],$invoiceCatalog),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT)?>;
let lineNo=1, activeInvoiceRow=document.querySelector('#lines .nf-row');
const quickDialog=document.getElementById('quickCreateDialog'),quickForm=document.getElementById('quickCreateForm');
let quickDialogReturnFocus=null;
function toast(message){const el=document.getElementById('invoiceToast');el.textContent=message;el.hidden=false;clearTimeout(window.invoiceToastTimer);window.invoiceToastTimer=setTimeout(()=>el.hidden=true,3200);}
function openQuickModal(kind,query=''){quickDialogReturnFocus=document.activeElement instanceof HTMLElement?document.activeElement:null;quickForm.dataset.kind=kind;document.getElementById('quickDialogError').hidden=true;document.getElementById('quickCustomerFields').hidden=kind!=='customer';document.getElementById('quickCatalogFields').hidden=kind!=='catalog';document.getElementById('quickDialogEyebrow').textContent=kind==='customer'?'مشتری جدید':'کالای جدید';document.getElementById('quickDialogTitle').textContent=kind==='customer'?'ثبت مشتری جدید':'ثبت کالا یا خدمت';document.getElementById('quickDialogDescription').textContent=kind==='customer'?'پس از ثبت، مشتری خودکار برای این فاکتور انتخاب می‌شود.':'پس از ثبت، قلم به ردیف فعال فاکتور اضافه می‌شود.';document.getElementById('quickDialogSubmit').textContent=kind==='customer'?'ثبت و انتخاب مشتری':'ثبت و افزودن به ردیف';quickForm.reset();document.getElementById('quickItemPrice').value='0';quickDialog.showModal();const target=kind==='customer'?document.getElementById('quickCustomerName'):document.getElementById('quickItemName');target.value=query||'';setTimeout(()=>target.focus(),30);}
function closeQuickModal(){if(quickDialog.open)quickDialog.close();const target=quickDialogReturnFocus;quickDialogReturnFocus=null;if(target?.isConnected)setTimeout(()=>target.focus(),0);}
quickDialog.addEventListener('click',e=>{if(e.target===quickDialog)closeQuickModal();});
document.addEventListener('invoice:quick-create',e=>openQuickModal(e.detail.kind,e.detail.query||''));
document.getElementById('quickCustomerType').addEventListener('change',e=>{document.getElementById('quickCustomerNameLabel').firstChild.textContent=e.target.value==='company'?'نام شرکت ':'نام و نام خانوادگی ';document.getElementById('quickCustomerName').placeholder=e.target.value==='company'?'نام شرکت':'نام مشتری';});
async function quickPost(action,data){const fd=new FormData();fd.append('csrf',<?=json_encode(csrf())?>);fd.append('action',action);Object.entries(data).forEach(([k,v])=>fd.append(k,v));const r=await fetch('app.php?page=new',{method:'POST',body:fd,headers:{'X-Requested-With':'XMLHttpRequest'}});let j;try{j=await r.json();}catch(_){throw new Error('پاسخ سرور قابل خواندن نیست؛ وضعیت ورود و اتصال را بررسی کنید.');}if(!r.ok||!j.ok)throw new Error(j.error||'ثبت ناموفق بود');return j;}
function escapeHtml(v){return String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
document.getElementById('quickCreateForm').addEventListener('submit',async e=>{
  e.preventDefault();
  const kind=quickForm.dataset.kind,error=document.getElementById('quickDialogError'),submit=document.getElementById('quickDialogSubmit');
  error.hidden=true;
  const name=(kind==='customer'?document.getElementById('quickCustomerName'):document.getElementById('quickItemName')).value.trim();
  if(!name){error.textContent='وارد کردن نام الزامی است.';error.hidden=false;return;}
  submit.disabled=true;submit.textContent='در حال ثبت...';
  try{
    const data=kind==='customer'
      ?{name,mobile:document.getElementById('quickCustomerMobile').value.trim(),customer_type:document.getElementById('quickCustomerType').value}
      :{name,item_type:document.getElementById('quickItemType').value,sale_price:document.getElementById('quickItemPrice').value,unit:document.getElementById('quickItemUnit').value};
    const x=await quickPost(kind==='customer'?'invoice_ajax_customer':'invoice_ajax_catalog',data);
    if(kind==='customer'){
      const sel=document.getElementById('invoiceCustomer'),label=x.name+(x.mobile?' · '+x.mobile:'');
      sel.add(new Option(label,x.id,true,true));sel.value=String(x.id);
      const box=sel.parentElement.querySelector('.smart-combo input');if(box)box.value=label;
      sel.dispatchEvent(new Event('change',{bubbles:true}));
    }else{
      invoiceCatalog.push(x);
      const row=activeInvoiceRow?.isConnected?activeInvoiceRow:document.querySelector('#lines .nf-row:last-child');
      if(row){window.applyCatalogItem(row,x);row.querySelector('[name="quantity[]"]').focus();}
    }
    closeQuickModal();
    toast(kind==='customer'?'مشتری ثبت و برای فاکتور انتخاب شد.':'کالا یا خدمت ثبت و در ردیف فعال قرار گرفت.');
  }catch(err){error.textContent=err.message||'ثبت انجام نشد. دوباره تلاش کنید.';error.hidden=false;}
  finally{submit.disabled=false;submit.textContent=kind==='customer'?'ثبت و انتخاب مشتری':'ثبت و افزودن به ردیف';}
});

/* ---- ردیف‌ها ---- */
const linesBox=document.getElementById('lines');
function isOff(){return document.getElementById('invoiceDocType').value==='OFF';}
function addLine(opts){
  const n=lineNo++,holder=document.createElement('div');
  holder.innerHTML=document.getElementById('nfRowTpl').innerHTML.split('__K__').join(String(n)).trim();
  const row=holder.firstElementChild;
  linesBox.appendChild(row);
  if(isOff())row.querySelectorAll('.tax-field').forEach(el=>el.hidden=true);
  activeInvoiceRow=row;
  if(!(opts&&opts.silent)){row.scrollIntoView({behavior:'smooth',block:'nearest'});setTimeout(()=>row.querySelector('[name="description[]"]').focus({preventScroll:true}),30);}
  return row;
}
function duplicateLine(btn){
  const src=btn.closest('.nf-row'),row=addLine({silent:true});
  ['description[]','quantity[]','unit_price[]','line_discount[]','tax_rate[]'].forEach(nm=>{row.querySelector('[name="'+nm+'"]').value=src.querySelector('[name="'+nm+'"]').value;});
  const a=src.querySelector('input[type="checkbox"]'),b=row.querySelector('input[type="checkbox"]');if(a&&b)b.checked=a.checked;
  row.querySelector('input').dispatchEvent(new Event('input',{bubbles:true}));
  row.scrollIntoView({behavior:'smooth',block:'nearest'});
  setTimeout(()=>{const q=row.querySelector('[name="quantity[]"]');q.focus({preventScroll:true});q.select();},30);
}
function removeLine(btn){
  const rows=linesBox.querySelectorAll('.nf-row');
  if(rows.length<=1){toast('حداقل یک ردیف باید در فاکتور باقی بماند.');return;}
  const row=btn.closest('.nf-row'),next=row.nextElementSibling||row.previousElementSibling;
  row.remove();activeInvoiceRow=next;
  document.dispatchEvent(new Event('invoice:recalc'));
}
linesBox.addEventListener('focusin',e=>{activeInvoiceRow=e.target.closest('.nf-row')||activeInvoiceRow;});

/* ---- نوع سند ---- */
const typeInput=document.getElementById('invoiceDocType'),typeBtns=[...document.querySelectorAll('.nf-seg [data-type]')];
const typeHelp={INV:'مالیات فقط برای ردیف‌هایی که «مالیات» آن‌ها تیک خورده اعمال می‌شود.',PRO:'پیش‌فاکتور تعهد پرداخت نیست و بعداً می‌تواند به فاکتور تبدیل شود.',OFF:'فاکتور غیررسمی است؛ مالیات برای آن محاسبه نمی‌شود.'};
function syncInvoiceType(){
  const v=typeInput.value,off=v==='OFF';
  typeBtns.forEach(b=>b.setAttribute('aria-checked',b.dataset.type===v?'true':'false'));
  document.getElementById('invoiceForm').classList.toggle('is-off',off);
  document.querySelectorAll('.tax-field').forEach(el=>{el.hidden=off;if(off){const c=el.querySelector('input[type="checkbox"]');if(c)c.checked=false;}});
  document.getElementById('docTypeHelp').textContent=typeHelp[v]||'';
}
typeBtns.forEach(b=>b.addEventListener('click',()=>{typeInput.value=b.dataset.type;typeInput.dispatchEvent(new Event('change',{bubbles:true}));}));
typeInput.addEventListener('change',syncInvoiceType);syncInvoiceType();
document.getElementById('invoiceForm').addEventListener('keydown',e=>{if(e.key==='Escape'&&quickDialog.open)closeQuickModal();});
</script>
