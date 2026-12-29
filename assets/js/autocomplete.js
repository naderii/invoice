(function(){'use strict';
const norm=s=>String(s||'').toLocaleLowerCase('fa-IR').replace(/[يى]/g,'ی').replace(/ك/g,'ک').replace(/[\u200c\sـ\-_.،,]/g,'');
function enhance(select){if(select.dataset.autocompleteReady==='1')return;select.dataset.autocompleteReady='1';
const isCustomer=select.name==='customer_id';const canCreate=select.dataset.canCreate==='1';const wrap=document.createElement('div');wrap.className='smart-combo';
const input=document.createElement('input');input.type='search';input.autocomplete='off';input.spellcheck=false;input.placeholder=isCustomer?'نام، موبایل، کد ملی یا نام شرکت را تایپ کنید':'نام کالا، خدمت یا کد کالا را تایپ کنید';input.setAttribute('aria-label',isCustomer?'جست‌وجوی مشتری':'جست‌وجوی کالا و خدمات');input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-expanded','false');
const list=document.createElement('div');list.className='smart-combo-list';list.hidden=true;list.id='smart-list-'+Math.random().toString(36).slice(2);list.setAttribute('role','listbox');input.setAttribute('aria-controls',list.id);
select.parentNode.insertBefore(wrap,select);wrap.append(input,list);select.classList.add('smart-combo-source');let active=-1,buttons=[];
function close(){list.hidden=true;input.setAttribute('aria-expanded','false');active=-1;input.removeAttribute('aria-activedescendant');buttons.forEach(b=>b.classList.remove('active'));}
function choose(index){if(index<0||index>=buttons.length)return;buttons[index].click();}
function setActive(index){if(!buttons.length)return;active=(index+buttons.length)%buttons.length;buttons.forEach((b,i)=>{b.classList.toggle('active',i===active);b.setAttribute('aria-selected',i===active?'true':'false');});input.setAttribute('aria-activedescendant',buttons[active].id);buttons[active].scrollIntoView({block:'nearest'});}
function render(){const q=norm(input.value);const opts=[...select.options].filter(o=>o.value);const ranked=opts.map(o=>({o,t:norm(o.textContent),v:norm(o.value)})).map(x=>({...x,score:!q?1:(x.t.startsWith(q)?4:x.t.includes(q)?3:x.v.includes(q)?2:0)})).filter(x=>x.score>0).sort((a,b)=>b.score-a.score).slice(0,8);list.replaceChildren();active=-1;
if(!ranked.length){const empty=document.createElement('div');empty.className='smart-combo-empty';empty.textContent=q?'موردی با این عبارت پیدا نشد.':'موردی در فهرست وجود ندارد.';list.append(empty);if(q&&canCreate){const add=document.createElement('button');add.type='button';add.className='smart-combo-option smart-combo-add';add.id=list.id+'-add';add.setAttribute('role','option');add.setAttribute('aria-selected','false');add.textContent=isCustomer?'＋ ثبت همین نام به‌عنوان مشتری جدید':'＋ ثبت همین نام به‌عنوان کالا / خدمت جدید';add.addEventListener('mousedown',e=>e.preventDefault());add.addEventListener('click',()=>{close();document.dispatchEvent(new CustomEvent('invoice:quick-create',{detail:{kind:isCustomer?'customer':'catalog',query:input.value.trim()}}));});list.append(add);}}else ranked.forEach(({o},i)=>{const b=document.createElement('button');b.type='button';b.id=list.id+'-'+i;b.className='smart-combo-option';b.setAttribute('role','option');b.textContent=o.textContent.trim();b.addEventListener('mousedown',e=>e.preventDefault());b.addEventListener('click',()=>{select.value=o.value;input.value=o.textContent.trim();close();select.dispatchEvent(new Event('change',{bubbles:true}));input.dispatchEvent(new Event('change',{bubbles:true}));input.dispatchEvent(new CustomEvent('smart-combo-selected',{bubbles:true}));});list.append(b);});buttons=[...list.querySelectorAll('button')];list.hidden=false;input.setAttribute('aria-expanded','true');}
input.addEventListener('input',()=>{select.value='';render();});input.addEventListener('focus',()=>{if(input.value)render();});input.addEventListener('keydown',e=>{if(e.key==='ArrowDown'&&!list.hidden){e.preventDefault();setActive(active+1);}else if(e.key==='ArrowUp'&&!list.hidden){e.preventDefault();setActive(active<0?buttons.length-1:active-1);}else if(e.key==='Enter'&&!list.hidden){e.preventDefault();choose(active>=0?active:0);}else if(e.key==='Escape'&&!list.hidden){e.preventDefault();close();}});
document.addEventListener('click',e=>{if(!wrap.contains(e.target))close();});select.addEventListener('change',()=>{if(!select.value)input.value='';});
}
function scan(root){(root||document).querySelectorAll('select[name="customer_id"],select.catalog-picker').forEach(enhance);}
function start(){scan();const target=document.getElementById('lines')||document.body;new MutationObserver(()=>scan()).observe(target,{childList:true,subtree:true});}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();

/* جست‌وجوی کالا/خدمت مستقیم داخل فیلد شرح ردیف (صفحه ثبت سند جدید) */
(function(){'use strict';
const norm=s=>String(s||'').toLocaleLowerCase('fa-IR').replace(/[يى]/g,'ی').replace(/ك/g,'ک').replace(/[\u200c\sـ\-_.،,]/g,'');
const cat=()=>typeof invoiceCatalog!=='undefined'?invoiceCatalog:[];
const money=n=>Number(n).toLocaleString('fa-IR');
const fire=n=>n.dispatchEvent(new Event('input',{bubbles:true}));
window.applyCatalogItem=function(row,item){
  const d=row.querySelector('[name="description[]"]'),p=row.querySelector('[name="unit_price[]"]');
  d.value=item.name+(item.unit?' (واحد: '+item.unit+')':'');p.value=String(item.price);
  fire(d);fire(p);window.updateMoneyWords?.(p);
};
function enhance(input){
  if(input.dataset.catReady)return;input.dataset.catReady='1';
  const row=input.closest('.nf-row'),box=input.closest('#lines'),canCreate=box&&box.dataset.canCreateCatalog==='1';
  const wrap=document.createElement('div');wrap.className='smart-combo';input.parentNode.insertBefore(wrap,input);
  const list=document.createElement('div');list.className='smart-combo-list';list.hidden=true;list.id='cs-'+Math.random().toString(36).slice(2);list.setAttribute('role','listbox');
  wrap.append(input,list);
  input.setAttribute('role','combobox');input.setAttribute('aria-autocomplete','list');input.setAttribute('aria-expanded','false');input.setAttribute('aria-controls',list.id);
  let active=-1,btns=[];
  const close=()=>{list.hidden=true;input.setAttribute('aria-expanded','false');active=-1;btns.forEach(b=>b.classList.remove('active'));};
  const setActive=i=>{if(!btns.length)return;active=(i+btns.length)%btns.length;btns.forEach((b,k)=>b.classList.toggle('active',k===active));btns[active].scrollIntoView({block:'nearest'});};
  function render(){
    const q=norm(input.value);if(!q){close();return;}
    const hits=cat().map(x=>{const t=norm(x.name),k=norm(x.sku);return{x,s:t.startsWith(q)?4:t.includes(q)?3:k&&k.includes(q)?2:0};}).filter(h=>h.s>0).sort((a,b)=>b.s-a.s).slice(0,6);
    list.replaceChildren();
    hits.forEach(({x})=>{
      const b=document.createElement('button');b.type='button';b.className='smart-combo-option';b.setAttribute('role','option');
      const r=document.createElement('span');r.className='sc-row';
      const nm=document.createElement('span');nm.className='sc-name';nm.textContent=x.name;
      const meta=document.createElement('span');meta.className='sc-meta';meta.textContent=[x.type==='product'?'کالا':'خدمت',x.sku,x.price>0?money(x.price)+' تومان':'بدون قیمت'].filter(Boolean).join(' · ');
      r.append(nm,meta);b.append(r);
      b.addEventListener('mousedown',e=>e.preventDefault());
      b.addEventListener('click',()=>{window.applyCatalogItem(row,x);close();const qf=row.querySelector('[name="quantity[]"]');qf.focus();qf.select();});
      list.append(b);
    });
    if(canCreate&&!cat().some(x=>norm(x.name)===q)){
      const a=document.createElement('button');a.type='button';a.className='smart-combo-option smart-combo-add';a.textContent='＋ ثبت «'+input.value.trim()+'» به‌عنوان کالا یا خدمت جدید';
      a.addEventListener('mousedown',e=>e.preventDefault());
      a.addEventListener('click',()=>{close();document.dispatchEvent(new CustomEvent('invoice:quick-create',{detail:{kind:'catalog',query:input.value.trim()}}));});
      list.append(a);
    }
    btns=[...list.querySelectorAll('button')];
    if(!btns.length){close();return;}
    list.hidden=false;input.setAttribute('aria-expanded','true');active=-1;
  }
  input.addEventListener('input',render);
  input.addEventListener('keydown',e=>{
    const open=!list.hidden;
    if(e.key==='ArrowDown'){e.preventDefault();if(!open)render();setActive(active+1);}
    else if(e.key==='ArrowUp'&&open){e.preventDefault();setActive(active<0?btns.length-1:active-1);}
    else if(e.key==='Escape'&&open){e.preventDefault();close();}
    else if(e.key==='Enter'&&open){if(active>=0){e.preventDefault();e.stopPropagation();btns[active].click();}else close();}
  });
  wrap.addEventListener('focusout',()=>setTimeout(()=>{if(!wrap.contains(document.activeElement))close();},120));
}
function scan(){document.querySelectorAll('input[data-catalog-search]').forEach(enhance);}
function start(){scan();const t=document.getElementById('lines');if(t)new MutationObserver(scan).observe(t,{childList:true,subtree:true});}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start);else start();
})();
