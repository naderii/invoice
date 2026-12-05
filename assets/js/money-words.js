'use strict';
(() => {
  const selectors = [
    '[name="unit_price[]"]', '[name="line_discount[]"]', '[name="global_discount"]',
    '[name="extra_cost"]', '[name="quick_item_price"]', '[name="purchase_price"]',
    '[name="sale_price"]', '[name="amount"]', '[name^="settlement_refund["]',
    '[name^="settlement_credit["]', '[data-money-words]'
  ].join(',');
  const digits = {'۰':'0','۱':'1','۲':'2','۳':'3','۴':'4','۵':'5','۶':'6','۷':'7','۸':'8','۹':'9','٠':'0','١':'1','٢':'2','٣':'3','٤':'4','٥':'5','٦':'6','٧':'7','٨':'8','٩':'9'};
  const ones = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
  const tens = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
  const hundreds = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
  const scales = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد', 'میلیون میلیارد'];
  const three = n => {
    const parts = [];
    if (n >= 100) { parts.push(hundreds[Math.floor(n / 100)]); n %= 100; }
    if (n >= 20) { parts.push(tens[Math.floor(n / 10)]); if (n % 10) parts.push(ones[n % 10]); }
    else if (n > 0) parts.push(ones[n]);
    return parts.join(' و ');
  };
  const words = raw => {
    let value = String(raw ?? '').replace(/[۰-۹٠-٩]/g, c => digits[c]).replace(/[٬,\s]/g, '').replace(/[^0-9]/g, '');
    value = value.replace(/^0+/, '');
    if (!value) return 'صفر';
    if (value.length > 16) return 'مبلغ خارج از محدوده نمایش';
    const groups = [];
    while (value.length) { groups.push(Number(value.slice(-3))); value = value.slice(0, -3); }
    const parts = [];
    groups.forEach((group, index) => {
      if (!group) return;
      let text = three(group);
      if (index === 1 && group === 1) text = '';
      const scale = scales[index] || '';
      parts.push((text + (scale ? ' ' + scale : '')).trim());
    });
    return parts.reverse().join(' و ');
  };
  const update = input => {
    if (!input || !input.matches(selectors)) return;
    let hint = input.parentElement?.querySelector(':scope > .money-words');
    if (!hint) {
      hint = document.createElement('small');
      hint.className = 'money-words';
      hint.setAttribute('aria-live', 'polite');
      input.insertAdjacentElement('afterend', hint);
    }
    const raw = String(input.value ?? '').trim();
    hint.textContent = raw === '' ? '' : `به حروف: ${words(raw)} تومان`;
    hint.hidden = raw === '';
  };
  const scan = root => {
    if (root?.matches?.(selectors)) update(root);
    root?.querySelectorAll?.(selectors).forEach(update);
  };
  document.addEventListener('input', event => update(event.target));
  document.addEventListener('change', event => update(event.target));
  document.addEventListener('DOMContentLoaded', () => scan(document));
  scan(document);
  const observer = new MutationObserver(records => records.forEach(record => record.addedNodes.forEach(node => {
    if (node.nodeType === 1) scan(node);
  })));
  observer.observe(document.documentElement, {childList: true, subtree: true});
  window.updateMoneyWords = update;
  window.moneyToWords = words;
})();
