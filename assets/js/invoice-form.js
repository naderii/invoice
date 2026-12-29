/* پیش‌نمایش زندهٔ مبالغ فاکتور + بازیابی داده‌ها پس از خطای سرور.
   محاسبه با BigInt و دقیقاً مطابق InvoiceCalculator انجام می‌شود (رند نیم‌به‌بالا، توزیع تخفیف کلی با
   روش بیشترین باقیمانده). مرجع نهایی همیشه سرور است و این فقط پیش‌نمایش است. */
(function(){'use strict';
const form=document.getElementById('invoiceForm');
if(!form)return;
const linesBox=document.getElementById('lines');
const ROWS='.line-row,.nf-row';
const fmt=n=>n.toString().replace(/\B(?=(\d{3})+(?!\d))/g,',');
const digitMap={'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'};
const norm=s=>String(s??'').trim().replace(/[۰-۹٠-٩]/g,c=>digitMap[c]).replace(/٫/g,'.');
const MAX_AMOUNT=9000000000000000n;
function parseAmount(v){const s=norm(v);if(s==='')return 0n;if(/[,٬]/.test(s)){if(!/^\d{1,3}([,٬]\d{3})+$/.test(s))return null;return BigInt(s.replace(/[,٬]/g,''));}return /^\d+$/.test(s)?BigInt(s):null;}
function parseQtyMilli(v){const m=/^(\d+)(?:\.(\d{1,3}))?$/.exec(norm(v));if(!m)return null;const x=BigInt(m[1]+(m[2]||'').padEnd(3,'0'));return x>0n?x:null;}
function parseRateBp(v){const m=/^(\d{1,3})(?:\.(\d{1,2}))?$/.exec(norm(v)===''?'0':norm(v));if(!m)return null;const bp=BigInt(m[1])*100n+BigInt((m[2]||'').padEnd(2,'0')||'0');return bp>10000n?null:bp;}
const roundDiv=(n,d)=>{const q=n/d,r=n%d;return r*2n>=d?q+1n:q;};
function docType(){const sel=document.getElementById('invoiceDocType');return sel?sel.value:(form.dataset.docType||'INV');}

function calculate(){
  const rows=[...linesBox.querySelectorAll(ROWS)];
  const items=[];let incomplete=0;const notes=[];
  rows.forEach((row,idx)=>{
    const q=row.querySelector('[name="quantity[]"]'),p=row.querySelector('[name="unit_price[]"]'),d=row.querySelector('[name="line_discount[]"]'),
          desc=row.querySelector('[name="description[]"]'),chk=row.querySelector('input[type="checkbox"][name^="taxable"]'),rate=row.querySelector('[name="tax_rate[]"]');
    const price=parseAmount(p?.value),qty=parseQtyMilli(q?.value),disc=d?parseAmount(d.value):0n;
    const skipped=(!desc||desc.value.trim()==='')&&(p?.value.trim()===''||price===0n);
    const out={row,ok:false,gross:0n,net:0n,taxable:false,bp:0n};
    if(skipped||price===null||qty===null||disc===null){if(!skipped)incomplete++;items.push(out);return;}
    const gross=roundDiv(qty*price,1000n);
    if(disc>gross){notes.push(`تخفیف ردیف ${idx+1} از مبلغ ناخالص بیشتر است.`);items.push(out);return;}
    const taxable=docType()!=='OFF'&&!!chk?.checked;
    const bp=taxable?parseRateBp(rate?.value):0n;
    if(bp===null){notes.push(`نرخ مالیات ردیف ${idx+1} نامعتبر است.`);items.push(out);return;}
    Object.assign(out,{ok:true,gross,net:gross-disc,taxable,bp});items.push(out);
  });
  const valid=items.filter(i=>i.ok);
  const sumNet=valid.reduce((a,i)=>a+i.net,0n);
  let gd=parseAmount(form.querySelector('[name="global_discount"]')?.value),extra=parseAmount(form.querySelector('[name="extra_cost"]')?.value);
  if(gd===null||extra===null){notes.push('مبلغ تخفیف کلی یا هزینه جانبی نامعتبر است.');gd=gd??0n;extra=extra??0n;}
  if(gd>sumNet){notes.push('تخفیف کلی از جمع ردیف‌ها بیشتر است.');gd=0n;}
  // توزیع تخفیف کلی: بیشترین باقیمانده، تساوی به ردیف بالاتر
  const alloc=valid.map(()=>0n);
  if(gd>0n&&sumNet>0n){const rem=[];let used=0n;valid.forEach((it,i)=>{const prod=it.net*gd;alloc[i]=prod/sumNet;rem[i]=prod%sumNet;used+=alloc[i];});
    let left=Number(gd-used);const order=valid.map((_,i)=>i).sort((a,b)=>rem[b]>rem[a]?1:rem[b]<rem[a]?-1:a-b);for(let k=0;k<left;k++)alloc[order[k]]++;}
  let sumFinal=0n,sumTax=0n;
  valid.forEach((it,i)=>{it.final=it.net-alloc[i];it.tax=it.taxable&&it.bp>0n?roundDiv(it.final*it.bp,10000n):0n;it.total=it.final+it.tax;sumFinal+=it.final;sumTax+=it.tax;});
  const grand=sumFinal+sumTax+extra;
  if(grand>MAX_AMOUNT)notes.push('جمع کل از سقف مجاز بیشتر است.');
  return {items,sumNet,gd,sumFinal,sumTax,extra,grand,incomplete,notes,count:valid.length};
}

const el=id=>document.getElementById(id);
function render(){
  const r=calculate();
  const set=(id,v)=>{const n=el(id);if(n)n.textContent=v;};
  set('tSumNet',fmt(r.sumNet));set('tDiscount',fmt(r.gd));set('tTax',fmt(r.sumTax));set('tExtra',fmt(r.extra));set('tGrand',fmt(r.grand));set('tGrand2',fmt(r.grand));set('tCount2',r.count.toLocaleString('fa-IR'));
  set('tCount',r.count.toLocaleString('fa-IR'));
  el('tDiscountRow')?.toggleAttribute('hidden',r.gd===0n);el('tExtraRow')?.toggleAttribute('hidden',r.extra===0n);
  el('tTaxRow')?.toggleAttribute('hidden',r.sumTax===0n&&docType()==='OFF');
  const words=el('tWords');if(words)words.textContent=r.grand>0n&&window.moneyToWords?window.moneyToWords(r.grand.toString())+' تومان':'';
  const err=el('tError');if(err){const msgs=[...r.notes];if(r.incomplete>0)msgs.push(`${r.incomplete.toLocaleString('fa-IR')} ردیف ناقص یا نامعتبر در جمع محاسبه نشد.`);err.hidden=msgs.length===0;err.textContent=msgs.join(' ');}
  r.items.forEach(it=>{const nt=it.row.querySelector('[data-line-total] b');if(nt){nt.textContent=it.ok?fmt(it.total):'—';if(it.ok)nt.dataset.ok='1';else delete nt.dataset.ok;return;}let chip=it.row.querySelector(':scope>.line-total');if(!chip){chip=document.createElement('div');chip.className='line-total';chip.innerHTML='<span>جمع ردیف</span><b>—</b>';const rm=it.row.querySelector(':scope>.line-remove');rm?it.row.insertBefore(chip,rm):it.row.appendChild(chip);}
    chip.querySelector('b').textContent=it.ok?fmt(it.total)+' تومان':'—';});
}
let raf=0;const schedule=()=>{cancelAnimationFrame(raf);raf=requestAnimationFrame(render);};
form.addEventListener('input',schedule);form.addEventListener('change',schedule);
new MutationObserver(schedule).observe(linesBox,{childList:true,subtree:true});
document.addEventListener('invoice:recalc',schedule);
schedule();

/* ---------- بازیابی پس از خطای سرور ---------- */
const DRAFT_KEY='invoice-form-draft:'+(form.querySelector('[name="action"]')?.value||'')+':'+(form.querySelector('[name="id"]')?.value||'new');
function snapshot(){
  const rows=[...linesBox.querySelectorAll(ROWS)].map(row=>({
    desc:row.querySelector('[name="description[]"]')?.value||'',qty:row.querySelector('[name="quantity[]"]')?.value||'',price:row.querySelector('[name="unit_price[]"]')?.value||'',
    disc:row.querySelector('[name="line_discount[]"]')?.value||'0',taxable:!!row.querySelector('input[type="checkbox"][name^="taxable"]')?.checked,rate:row.querySelector('[name="tax_rate[]"]')?.value||'',
    catalog:row.querySelector('select.catalog-picker')?.value||''}));
  return {t:Date.now(),rows,gd:form.querySelector('[name="global_discount"]')?.value||'0',extra:form.querySelector('[name="extra_cost"]')?.value||'0',notes:form.querySelector('[name="notes"]')?.value||'',
    customer:form.querySelector('[name="customer_id"]')?.value||'',type:document.getElementById('invoiceDocType')?.value||''};
}
form.addEventListener('submit',()=>{try{sessionStorage.setItem(DRAFT_KEY,JSON.stringify(snapshot()));}catch(_){}});
function restore(d){
  const need=d.rows.length;let guard=0;
  while(linesBox.querySelectorAll(ROWS).length<need&&guard++<200&&typeof window.addLine==='function')window.addLine();
  const rows=[...linesBox.querySelectorAll(ROWS)];
  const fire=n=>{n.dispatchEvent(new Event('input',{bubbles:true}));n.dispatchEvent(new Event('change',{bubbles:true}));};
  d.rows.forEach((v,i)=>{const row=rows[i];if(!row)return;
    const put=(sel,val)=>{const n=row.querySelector(sel);if(n){n.value=val;fire(n);}};
    put('[name="description[]"]',v.desc);put('[name="quantity[]"]',v.qty);put('[name="unit_price[]"]',v.price);put('[name="line_discount[]"]',v.disc);put('[name="tax_rate[]"]',v.rate);
    const c=row.querySelector('input[type="checkbox"][name^="taxable"]');if(c){c.checked=v.taxable;fire(c);}});
  const put=(sel,val)=>{const n=form.querySelector(sel);if(n){n.value=val;fire(n);}};
  put('[name="global_discount"]',d.gd);put('[name="extra_cost"]',d.extra);put('[name="notes"]',d.notes);
  const type=document.getElementById('invoiceDocType');if(type&&d.type){type.value=d.type;fire(type);}
  const cust=form.querySelector('select[name="customer_id"]');
  if(cust&&d.customer){cust.value=d.customer;const opt=cust.options[cust.selectedIndex];const box=cust.parentElement.querySelector('.smart-combo input');if(box&&opt)box.value=opt.textContent;fire(cust);}
  schedule();
}
let saved=null;try{saved=JSON.parse(sessionStorage.getItem(DRAFT_KEY)||'null');}catch(_){}
const hasError=!!document.querySelector('.flash.err');
if(saved&&hasError&&Date.now()-saved.t<15*60*1000){
  const bar=document.createElement('div');bar.className='restore-banner no-print';bar.setAttribute('role','status');
  bar.innerHTML='<span>اطلاعاتی که وارد کرده بودید ذخیره شده است. بعد از رفع خطا می‌توانید آن را برگردانید.</span><span class="actions" style="margin:0"><button type="button" class="btn sm" data-restore>بازگرداندن اطلاعات فرم</button><button type="button" class="btn gray sm" data-dismiss>رد کردن</button></span>';
  form.parentNode.insertBefore(bar,form);
  bar.addEventListener('click',e=>{if(e.target.closest('[data-restore]')){restore(saved);bar.remove();try{sessionStorage.removeItem(DRAFT_KEY);}catch(_){}}else if(e.target.closest('[data-dismiss]')){bar.remove();try{sessionStorage.removeItem(DRAFT_KEY);}catch(_){}}});
}else if(!hasError){try{sessionStorage.removeItem(DRAFT_KEY);}catch(_){}}
})();
