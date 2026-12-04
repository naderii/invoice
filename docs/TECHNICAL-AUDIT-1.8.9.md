# گزارش فنی نسخه 1.8.9

## شرح مشکل
در صفحه جزئیات سند، فایل `views/pages/invoice.php` کلاس `InvoiceView` را بدون Namespace فراخوانی می‌کرد. کلاس واقعی در `src/InvoiceView.php` با Namespace برابر `Invoice` تعریف شده است. Aliasهای `use` در `public/app.php` به فایل View که با `require` وارد می‌شود منتقل نمی‌شوند؛ بنابراین PHP در فضای نام سراسری به دنبال `InvoiceView` می‌گشت و خطای `Class \"InvoiceView\" not found` رخ می‌داد.

## اصلاح
- جایگزینی `InvoiceView::TEMPLATES` با `\Invoice\InvoiceView::TEMPLATES`.
- جایگزینی `InvoiceView::render(...)` با `\Invoice\InvoiceView::render(...)`.
- افزودن تست ساختاری برای اطمینان از استفاده از نام کامل کلاس و جلوگیری از بازگشت ارجاع بدون Namespace.

## دامنه اثر
- فقط نمایش صفحه جزئیات سند و رندر قالب چاپ اصلاح شده است.
- منطق ایجاد پیش‌نویس، محاسبات مالی، پرداخت‌ها و دیتابیس تغییر نکرده‌اند.
- هیچ Migration یا تغییر Schema لازم نیست.

## آزمون‌ها
- تست‌های واحد/ساختاری: 28 موفق، 0 ناموفق (`php tests/run.php`).
- بررسی نحوی فایل‌های PHP: در مرحله بسته‌بندی اجرا و نتیجه ثبت می‌شود.
- فایل‌های PHP: 47 فایل بدون خطای نحوی (`php -l`).
- فایل‌های JavaScript و Service Worker: بررسی نحوی با `node --check` موفق.
- آزمون مرورگر و دیتابیس زنده در این محیط انجام نشده است و باید در staging تأیید شود.
