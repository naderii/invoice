# بازطراحی صفحه ثبت سند جدید — نسخه 1.11.8

## فایل‌های تغییر‌یافته
`views/pages/new.php`، `assets/app.css` (بخش انتهایی 1.11.8)، `assets/js/autocomplete.js`، `assets/js/invoice-form.js`، `assets/js/keyboard.js`، `src/Ui.php` (آیکن copy)، `config/version.php`، `tests/run.php`.

## استقرار در cPanel
1. از فایل‌ها و دیتابیس پشتیبان بگیرید.
2. فایل‌های بالا را جایگزین کنید و `config/config.local.php` و `uploads/` را دست نزنید.
3. SQL لازم نیست.
4. صفحه را یک بار با Ctrl+F5 باز کنید (شمارهٔ نسخه برای ابطال کش و Service Worker بالا رفته است).

## سازگاری
- نام فیلدهای POST: `customer_id, type, row_key[], description[], quantity[], unit_price[], line_discount[], taxable[k], tax_rate[], global_discount, extra_cost, notes` (بدون تغییر).
- `type` اکنون یک فیلد پنهان است که با کنترل سه‌گزینه‌ای مقدار می‌گیرد.
- صفحهٔ ویرایش (`edit.php`) از قالب قدیمی استفاده می‌کند و تغییری نکرده است.
