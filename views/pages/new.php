<?php
?>
<div class="invoice-intro">
  <div><span class="eyebrow">مرحله ۱ از ۲</span><h2>اطلاعات سند و مشتری</h2><p>مشتری را انتخاب کن؛ اگر در فهرست نبود، همین‌جا بساز و ادامه بده.</p></div>
  <div class="invoice-intro-icon" aria-hidden="true">＋</div>
</div>
<div class="notice keyboard-hint" role="note">⌨ راهنمای صفحه‌کلید: Enter فیلد بعدی · Shift+Enter فیلد قبلی · ↑ و ↓ انتخاب نتیجه · Esc بستن فهرست · Alt+N افزودن ردیف · Ctrl+S یا Ctrl+Enter ثبت سند</div>
<form method="post" class="card invoice-create-card" id="invoiceForm">
<input type="hidden" name="csrf" value="<?=h(csrf())?>"><input type="hidden" name="action" value="invoice_create">
<div class="formgrid invoice-meta-grid">
  <label class="customer-field">مشتری <span class="required-mark">*</span>
    <span class="field-with-action"><select name="customer_id" id="invoiceCustomer" data-can-create="<?=InvoiceAccessControl::has($db,$actor,'customers.manage')?'1':'0'?>" required><option value="">انتخاب مشتری</option><?php foreach($customers as $c):?><option value="<?=$c['id']?>"><?=h($c['name'])?><?=!empty($c['mobile'])?' · '.h($c['mobile']):''?><?=!empty($c['national_id'])?' · '.h($c['national_id']):''?><?=!empty($c['economic_code'])?' · '.h($c['economic_code']):''?></option><?php endforeach?></select><?php if(InvoiceAccessControl::has($db,$actor,'customers.manage')):?><button type="button" class="btn light sm" onclick="openQuickModal('customer')" aria-haspopup="dialog">＋ مشتری جدید</button><?php endif?></span>
    <small class="field-help">با تایپ نام، موبایل یا شناسه جست‌وجو کن.</small>
  </label>
  <label>نوع سند
    <select name="type" id="invoiceDocType"><option value="INV">فاکتور رسمی</option><option value="PRO">پیش‌فاکتور</option><option value="OFF">فاکتور غیررسمی</option></select>
    <small class="field-help" id="docTypeHelp">نوع سند را متناسب با کاربرد انتخاب کن.</small>
  </label>
</div>
<div class="invoice-section-title">
  <div><span class="eyebrow">مرحله ۲ از ۲</span><h2>اقلام و مبالغ</h2><p>کالا را از فهرست انتخاب کن یا شرح و قیمت را دستی وارد کن.</p></div>
  <div class="invoice-toolbar-actions"><?php if(InvoiceAccessControl::has($db,$actor,'catalog.manage')):?><button type="button" class="btn light sm" onclick="openQuickModal('catalog')" aria-haspopup="dialog">＋ کالای جدید</button><?php endif?><button type="button" class="btn gray sm" onclick="addLine()">＋ ردیف جدید</button></div>
</div>
<div id="lines" class="invoice-lines">
<div class="line-row">
  <input type="hidden" name="row_key[]" value="0">
  <label class="wide">انتخاب از کالاها و خدمات<select class="catalog-picker" data-can-create="<?=InvoiceAccessControl::has($db,$actor,'catalog.manage')?'1':'0'?>" onchange="pickCatalogItem(this)"><option value="">انتخاب از فهرست (اختیاری)</option><?php foreach($invoiceCatalog as $ci):?><option value="<?=$ci['id']?>"><?=($ci['item_type']==='product'?'کالا':'خدمت')?> · <?=h($ci['name'])?><?= $ci['sku']?' · '.h($ci['sku']):''?> · <?=((int)$ci['sale_price']>0?money_fa((int)$ci['sale_price']).' تومان':'قیمت تعریف نشده')?> </option><?php endforeach?></select></label>
  <label class="wide">شرح کالا / خدمت<input name="description[]" required maxlength="500" placeholder="مثلاً نصب و راه‌اندازی سوئیچ"></label>
  <label>تعداد<input name="quantity[]" value="1" required inputmode="decimal"></label>
  <label>قیمت واحد (تومان)<input name="unit_price[]" value="0" required inputmode="numeric"></label>
  <label class="discount-field" hidden>تخفیف ردیف<input name="line_discount[]" value="0" inputmode="numeric"></label>
  <label class="tax-field check"><input type="checkbox" name="taxable[0]" value="1"> مشمول مالیات</label>
  <label class="tax-field">نرخ (درصد)<input name="tax_rate[]" value="10" inputmode="decimal"></label>
  <button type="button" class="btn red sm line-remove" onclick="removeLine(this)" aria-label="حذف این ردیف">حذف ردیف</button>
</div>
</div>
<div class="invoice-options">
  <div class="invoice-option-item"><div><strong>تخفیف کلی</strong><small>در صورت نیاز، تخفیف روی کل سند اعمال کن.</small></div><label id="globalDiscountWrap">مبلغ تخفیف کلی (تومان)<input name="global_discount" value="0" inputmode="numeric"></label></div>
  <div class="invoice-option-item"><div><strong>هزینه جانبی</strong><small>مانند حمل، بسته‌بندی یا نصب خارج از ردیف‌ها.</small></div><label>هزینه جانبی (تومان)<input name="extra_cost" value="0" inputmode="numeric"></label></div>
</div>
<label class="notes-field">توضیحات (اختیاری)<textarea name="notes" rows="2" placeholder="توضیحات یا شرایطی که باید در سند درج شود..."></textarea></label>
<div class="invoice-submit-bar"><div class="muted">مبالغ را به تومان وارد کن. پیش‌نویس قبل از صدور قابل ویرایش است.</div><div class="actions"><a class="btn gray" href="app.php">انصراف</a><button class="btn green" type="submit">ذخیره پیش‌نویس و ادامه <span aria-hidden="true">←</span></button></div></div>
<div class="keyboard-hint">⌨ میانبرها: Enter رفتن به فیلد بعدی · Shift+Enter فیلد قبلی · ↑ و ↓ انتخاب پیشنهاد · Alt+N ردیف جدید · Ctrl+Enter ذخیره سند</div>
</form>

<dialog class="quick-dialog" id="quickCreateDialog" aria-labelledby="quickDialogTitle">
  <form id="quickCreateForm" method="dialog" novalidate>
    <div class="quick-dialog-head"><div><span class="eyebrow" id="quickDialogEyebrow">ثبت سریع</span><h2 id="quickDialogTitle">افزودن مورد جدید</h2><p id="quickDialogDescription">اطلاعات را وارد کن؛ بعد از ثبت، به همین فاکتور برمی‌گردی.</p></div><button type="button" class="quick-dialog-close" onclick="closeQuickModal()" aria-label="بستن">×</button></div>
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
let lineNo=1, activeInvoiceRow=document.querySelector('#lines .line-row');
const quickDialog=document.getElementById('quickCreateDialog'),quickForm=document.getElementById('quickCreateForm');
let quickDialogReturnFocus=null;
function toast(message){const el=document.getElementById('invoiceToast');el.textContent=message;el.hidden=false;clearTimeout(window.invoiceToastTimer);window.invoiceToastTimer=setTimeout(()=>el.hidden=true,3200);}
function openQuickModal(kind,query=''){quickDialogReturnFocus=document.activeElement instanceof HTMLElement?document.activeElement:null;quickForm.dataset.kind=kind;document.getElementById('quickDialogError').hidden=true;document.getElementById('quickCustomerFields').hidden=kind!=='customer';document.getElementById('quickCatalogFields').hidden=kind!=='catalog';document.getElementById('quickDialogEyebrow').textContent=kind==='customer'?'مشتری جدید':'کالای جدید';document.getElementById('quickDialogTitle').textContent=kind==='customer'?'ثبت مشتری جدید':'ثبت کالا یا خدمت';document.getElementById('quickDialogDescription').textContent=kind==='customer'?'پس از ثبت، مشتری خودکار برای این فاکتور انتخاب می‌شود.':'پس از ثبت، قلم به ردیف فعال فاکتور اضافه می‌شود.';document.getElementById('quickDialogSubmit').textContent=kind==='customer'?'ثبت و انتخاب مشتری':'ثبت و افزودن به ردیف';quickForm.reset();document.getElementById('quickItemPrice').value='0';quickDialog.showModal();const target=kind==='customer'?document.getElementById('quickCustomerName'):document.getElementById('quickItemName');target.value=query||'';setTimeout(()=>target.focus(),30);}
function closeQuickModal(){if(quickDialog.open)quickDialog.close();const target=quickDialogReturnFocus;quickDialogReturnFocus=null;if(target?.isConnected)setTimeout(()=>target.focus(),0);}
quickDialog.addEventListener('click',e=>{if(e.target===quickDialog)closeQuickModal();});
document.addEventListener('invoice:quick-create',e=>openQuickModal(e.detail.kind,e.detail.query||''));
document.getElementById('quickCustomerType').addEventListener('change',e=>{document.getElementById('quickCustomerNameLabel').firstChild.textContent=e.target.value==='company'?'نام شرکت ':'نام و نام خانوادگی ';document.getElementById('quickCustomerName').placeholder=e.target.value==='company'?'نام شرکت':'نام مشتری';});
document.getElementById('quickCreateForm').addEventListener('submit',async e=>{e.preventDefault();const kind=quickForm.dataset.kind,error=document.getElementById('quickDialogError'),submit=document.getElementById('quickDialogSubmit');error.hidden=true;const name=kind==='customer'?document.getElementById('quickCustomerName').value.trim():document.getElementById('quickItemName').value.trim();if(!name){error.textContent='وارد کردن نام الزامی است.';error.hidden=false;return;}submit.disabled=true;submit.textContent='در حال ثبت...';try{const data=kind==='customer'?{name,mobile:document.getElementById('quickCustomerMobile').value.trim(),customer_type:document.getElementById('quickCustomerType').value}:{name,item_type:document.getElementById('quickItemType').value,sale_price:document.getElementById('quickItemPrice').value,unit:document.getElementById('quickItemUnit').value};const x=await quickPost(kind==='customer'?'invoice_ajax_customer':'invoice_ajax_catalog',data);if(kind==='customer'){const sel=document.getElementById('invoiceCustomer');sel.add(new Option(x.name+(x.mobile?' · '+x.mobile:''),x.id,true,true));sel.value=String(x.id);const customerSearch=sel.parentElement.querySelector('.smart-combo input');if(customerSearch)customerSearch.value=x.name+(x.mobile?' · '+x.mobile:'');sel.dispatchEvent(new Event('change',{bubbles:true}));}else{invoiceCatalog.push(x);document.querySelectorAll('.catalog-picker').forEach(sel=>sel.add(new Option((x.type==='product'?'کالا':'خدمت')+' · '+x.name+' · '+Number(x.price).toLocaleString('fa-IR')+' تومان',x.id)));const row=activeInvoiceRow?.isConnected?activeInvoiceRow:document.querySelector('#lines .line-row:last-child');const picker=row?.querySelector('.catalog-picker');if(picker){picker.value=String(x.id);const catalogSearch=picker.parentElement.querySelector('.smart-combo input');if(catalogSearch)catalogSearch.value=(x.type==='product'?'کالا':'خدمت')+' · '+x.name;pickCatalogItem(picker);row.querySelector('[name="quantity[]"]').focus();}}closeQuickModal();toast(kind==='customer'?'مشتری ثبت و برای فاکتور انتخاب شد.':'کالا/خدمت ثبت و به ردیف فعال اضافه شد.');}catch(err){error.textContent=err.message||'ثبت انجام نشد. دوباره تلاش کن.';error.hidden=false;}finally{submit.disabled=false;submit.textContent=kind==='customer'?'ثبت و انتخاب مشتری':'ثبت و افزودن به ردیف';}});
async function quickPost(action,data){const fd=new FormData();fd.append('csrf',<?=json_encode(csrf())?>);fd.append('action',action);Object.entries(data).forEach(([k,v])=>fd.append(k,v));const r=await fetch('app.php?page=new',{method:'POST',body:fd,headers:{'X-Requested-With':'XMLHttpRequest'}});let j;try{j=await r.json();}catch(_){throw new Error('پاسخ سرور قابل خواندن نیست؛ وضعیت ورود و اتصال را بررسی کن.');}if(!r.ok||!j.ok)throw new Error(j.error||'ثبت ناموفق بود');return j;}
function pickCatalogItem(select){const item=invoiceCatalog.find(x=>String(x.id)===select.value);if(!item)return;const row=select.closest('.line-row');row.querySelector('[name="description[]"]').value=item.name+(item.unit?' (واحد: '+item.unit+')':'');const priceInput=row.querySelector('[name="unit_price[]"]');priceInput.value=String(item.price);window.updateMoneyWords?.(priceInput);}
const canCreateCatalog=<?=InvoiceAccessControl::has($db,$actor,'catalog.manage')?'true':'false'?>;
function addLine(){const n=lineNo++,d=document.createElement('div');d.className='line-row';d.innerHTML=`<input type="hidden" name="row_key[]" value="${n}"><label class="wide">انتخاب از کالاها و خدمات<select class="catalog-picker" data-can-create="${canCreateCatalog?'1':'0'}" onchange="pickCatalogItem(this)"><option value="">انتخاب از فهرست (اختیاری)</option>${invoiceCatalog.map(x=>`<option value="${x.id}">${x.type==='product'?'کالا':'خدمت'} · ${escapeHtml(x.name)} · ${Number(x.price)>0?Number(x.price).toLocaleString('fa-IR')+' تومان':'قیمت تعریف نشده'}</option>`).join('')}</select></label><label class="wide">شرح کالا / خدمت<input name="description[]" required maxlength="500" placeholder="شرح کالا یا خدمت"></label><label>تعداد<input name="quantity[]" value="1" required inputmode="decimal"></label><label>قیمت واحد (تومان)<input name="unit_price[]" value="0" required inputmode="numeric"></label><label class="discount-field" hidden>تخفیف ردیف<input name="line_discount[]" value="0" inputmode="numeric"></label><label class="tax-field check"><input type="checkbox" name="taxable[${n}]" value="1"> مشمول مالیات</label><label class="tax-field">نرخ (درصد)<input name="tax_rate[]" value="10" inputmode="decimal"></label><button type="button" class="btn red sm line-remove" onclick="removeLine(this)">حذف ردیف</button>`;document.getElementById('lines').appendChild(d);if(document.getElementById('invoiceDocType').value==='OFF')d.querySelectorAll('.tax-field').forEach(el=>el.hidden=true);activeInvoiceRow=d;d.scrollIntoView({behavior:'smooth',block:'nearest'});setTimeout(()=>{const search=d.querySelector('.smart-combo input');(search||d.querySelector('.catalog-picker'))?.focus();},30);}
function removeLine(button){const rows=document.querySelectorAll('#lines .line-row');if(rows.length<=1){toast('حداقل یک ردیف باید در فاکتور باقی بماند.');return;}const row=button.closest('.line-row');const next=row.nextElementSibling||row.previousElementSibling;row.remove();activeInvoiceRow=next;}
document.getElementById('lines').addEventListener('focusin',e=>{activeInvoiceRow=e.target.closest('.line-row')||activeInvoiceRow;});
function escapeHtml(v){return String(v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
function syncInvoiceType(){const off=document.getElementById('invoiceDocType').value==='OFF';document.querySelectorAll('.tax-field').forEach(el=>{el.hidden=off;if(off){const c=el.querySelector('input[type="checkbox"]');if(c)c.checked=false;}});document.getElementById('docTypeHelp').textContent=off?'فاکتور غیررسمی است؛ مالیات و عوارض برای آن محاسبه نمی‌شود.':'مالیات فقط در صورت انتخاب مشمولیت برای ردیف اعمال می‌شود.';}
document.getElementById('invoiceDocType').addEventListener('change',syncInvoiceType);syncInvoiceType();

document.getElementById('invoiceForm').addEventListener('keydown',e=>{if(e.key==='Escape'&&quickDialog.open)closeQuickModal();});
</script>
