/* رفتارهای عمومی رابط: تم، پیام‌ها، دکمه‌های در حال ارسال، منوی موبایل، نمایش رمز */
(function(){'use strict';
const root=document.documentElement;
const KEY='invoice-theme';
function currentTheme(){return root.getAttribute('data-theme')==='dark'?'dark':'light';}
function applyTheme(t){root.setAttribute('data-theme',t);document.querySelectorAll('meta[name="theme-color"]').forEach(m=>m.setAttribute('content',t==='dark'?'#0d111c':'#4f46e5'));}
document.addEventListener('click',function(e){
  const toggle=e.target.closest('[data-theme-toggle]');
  if(toggle){const next=currentTheme()==='dark'?'light':'dark';applyTheme(next);try{localStorage.setItem(KEY,next);}catch(_){}return;}
  const close=e.target.closest('[data-flash-close]');
  if(close){close.closest('.flash')?.remove();return;}
  const pw=e.target.closest('[data-pw-toggle]');
  if(pw){const input=pw.parentElement.querySelector('input');if(input){const show=input.type==='password';input.type=show?'text':'password';pw.setAttribute('aria-label',show?'پنهان کردن رمز':'نمایش رمز');pw.setAttribute('aria-pressed',show?'true':'false');}return;}
  // بستن منوی «بیشتر» با کلیک بیرون
  document.querySelectorAll('.mobile-nav-more[open]').forEach(d=>{if(!d.contains(e.target))d.removeAttribute('open');});
});
// ردیف‌های جدول قابل کلیک (به‌جز لینک/دکمه داخل ردیف)
document.addEventListener('click',function(e){const tr=e.target.closest('tr[data-href]');if(!tr||e.target.closest('a,button,input,select,label,summary'))return;const sel=window.getSelection&&String(window.getSelection());if(sel)return;location.href=tr.dataset.href;});
// کلید / برای رفتن به کادر جست‌وجو
document.addEventListener('keydown',function(e){if(e.key!=='/'||e.ctrlKey||e.metaKey||e.altKey)return;const t=e.target;if(t&&(/^(INPUT|TEXTAREA|SELECT)$/.test(t.tagName)||t.isContentEditable))return;const q=document.querySelector('.searchbar input,.customer-search input[name="q"]');if(q){e.preventDefault();q.focus();q.select();}});
// پیام موفقیت پس از چند ثانیه محو می‌شود؛ خطاها می‌مانند.
document.querySelectorAll('.flash:not(.err)').forEach(el=>setTimeout(()=>{el.style.transition='opacity .4s,transform .4s';el.style.opacity='0';el.style.transform='translateY(-6px)';setTimeout(()=>el.remove(),420);},6500));
// جلوگیری از ثبت دوباره (کلیک چندباره) و نمایش وضعیت در حال ارسال
document.addEventListener('submit',function(e){
  const form=e.target;if(!(form instanceof HTMLFormElement)||form.method.toLowerCase()!=='post'||e.defaultPrevented)return;
  if(form.getAttribute('method')==='dialog'||form.id==='quickCreateForm')return;
  const btn=e.submitter||form.querySelector('button:not([type]),button[type="submit"]');
  if(!btn||btn.dataset.noLoading!==undefined)return;
  setTimeout(()=>{if(e.defaultPrevented)return;btn.classList.add('is-loading');btn.setAttribute('aria-busy','true');btn.disabled=true;},0);
},true);
// بازگشت با دکمه Back مرورگر: دکمه‌ها را به حالت عادی برگردان
window.addEventListener('pageshow',e=>{if(e.persisted)document.querySelectorAll('.is-loading').forEach(b=>{b.classList.remove('is-loading');b.disabled=false;b.removeAttribute('aria-busy');});});
// کلید Esc منوی موبایل را می‌بندد
document.addEventListener('keydown',e=>{if(e.key==='Escape')document.querySelectorAll('.mobile-nav-more[open]').forEach(d=>d.removeAttribute('open'));});
})();
