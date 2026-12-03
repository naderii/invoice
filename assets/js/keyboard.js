(function(){'use strict';
const editable='input:not([type="hidden"]):not([type="button"]):not([type="submit"]):not([type="reset"]):not([type="checkbox"]):not([type="radio"]):not([type="file"]):not([disabled]),select:not([disabled]),textarea:not([disabled])';
function visible(el){return !!(el.offsetWidth||el.offsetHeight||el.getClientRects().length)&&!el.closest('[hidden],[aria-hidden="true"]');}
function fields(form){return [...form.querySelectorAll(editable)].filter(el=>visible(el)&&!el.readOnly&&!el.classList.contains('smart-combo-source'));}
function focusAt(list,index){if(!list.length)return;const el=list[Math.max(0,Math.min(index,list.length-1))];el.focus();if(el.select && el.matches('input:not([type="date"]):not([type="email"]):not([type="search"])'))el.select();}
document.addEventListener('keydown',function(e){const target=e.target;if(!(target instanceof HTMLElement))return;
if(e.altKey&&!e.ctrlKey&&!e.metaKey&&e.key.toLowerCase()==='n'){const form=target.closest('form');if(form&&form.id==='invoiceForm'&&typeof window.addLine==='function'){e.preventDefault();window.addLine();setTimeout(()=>{const rows=form.querySelectorAll('.line-row');const last=rows[rows.length-1];const next=last&&last.querySelector('.smart-combo input,select.catalog-picker');if(next)next.focus();},40);return;}}
// Global shortcuts are deliberately limited to non-editing contexts.
if((e.ctrlKey||e.metaKey)&&e.key.toLowerCase()==='s'){const form=target.closest('form');if(form&&form.id==='invoiceForm'){e.preventDefault();const submit=form.querySelector('button[type="submit"],button:not([type])');if(submit)submit.focus();return;}}
if(e.key!=='Enter'||e.isComposing||e.altKey||e.ctrlKey||e.metaKey)return;
if(target.tagName==='TEXTAREA'){if(e.shiftKey)return;return;}
if(target.matches('button,a,[type="submit"],[type="button"],[type="checkbox"],[type="radio"]'))return;
const form=target.closest('form');if(!form)return;
if(target.tagName==='SELECT'){if(e.shiftKey){e.preventDefault();const selects=fields(form);focusAt(selects,selects.indexOf(target)-1);return;}setTimeout(()=>{const selects=fields(form);const i=selects.indexOf(target);if(i>=0&&document.activeElement===target)focusAt(selects,i+1);},0);return;}
const list=fields(form);const index=list.indexOf(target);if(index<0)return;
// Search/filter forms submit naturally with Enter.
if(form.method==='get'&&!form.id?.includes('invoice'))return;
// Autocomplete owns Enter while its result list is open.
if(target.closest('.smart-combo')&&target.getAttribute('aria-expanded')==='true')return;
e.preventDefault();if(e.shiftKey){focusAt(list,index-1);return;}
if(index<list.length-1){focusAt(list,index+1);return;}
const submit=form.querySelector('button[type="submit"],button:not([type])');if(submit)submit.focus();
});
// Ctrl+Enter explicitly submits the active form after native validation.
document.addEventListener('keydown',function(e){if(e.key!=='Enter'||!(e.ctrlKey||e.metaKey)||e.isComposing)return;const form=e.target instanceof HTMLElement?e.target.closest('form'):null;if(!form||!form.id?.includes('invoice'))return;e.preventDefault();if(form.reportValidity())form.requestSubmit();});
// Keep keyboard focus visible, including dynamically added invoice rows.
document.addEventListener('focusin',e=>{if(e.target instanceof HTMLElement)e.target.classList.add('keyboard-focused');});
document.addEventListener('focusout',e=>{if(e.target instanceof HTMLElement)e.target.classList.remove('keyboard-focused');});
})();
