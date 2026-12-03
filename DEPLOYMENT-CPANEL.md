# cPanel deployment — Invoice 1.7.3

This release adds an optional starter catalog SQL seed only. No application files, schema, or migration are changed. Back up the database, then import `sql/seeds/iran_it_catalog_seed.sql` using phpMyAdmin. Do not import `sql/schema.sql` on an existing installation. The seed uses `INSERT IGNORE` and unique SKU values to avoid duplicates on repeated imports. Preserve all existing configuration and uploads. See `docs/CPANEL-DEPLOYMENT.md` and `docs/IRAN-CATALOG-SOURCES.md`.


## ارتقا به 1.7.3

از نسخه 1.7.1 بکاپ فایل‌ها و دیتابیس تهیه کنید، سپس فایل‌های بسته 1.7.2 را جایگزین کنید. پوشه config و uploads و فایل تنظیمات خصوصی را بازنویسی نکنید. این نسخه هیچ Migration یا SQL ندارد. پس از جایگزینی، صفحه ثبت سند را با بارگذاری مجدد کامل باز کنید تا فایل‌های CSS و JavaScript نسخه جدید دریافت شوند.


## مدیریت شماره نسخه در انتشارهای بعدی

شماره نسخه فقط در `config/version.php` تعریف شده است. برای انتشار بعدی، مقدار `version` را در همین فایل تغییر دهید؛ نسخه نمایش‌داده‌شده در پنل، Cache Busting فایل‌های CSS/JavaScript و نام Cache سرویس‌ورکر به‌صورت خودکار از آن استفاده می‌کنند. از جست‌وجو و جایگزینی شماره نسخه در فایل‌های متعدد خودداری کنید. پس از تغییر نسخه، `CHANGELOG.md` و README را نیز با شرح تغییرات انتشار به‌روزرسانی کنید.


## ارتقا به نسخه 1.7.4

1. از فایل‌ها بکاپ بگیرید.
2. فایل‌های بسته جدید را جایگزین کنید و تنظیمات خصوصی و `uploads` را حفظ کنید.
3. نسخه مرکزی در `config/version.php` برابر `1.7.4` است؛ این فایل را با نسخه قدیمی بازنویسی نکنید.
4. دیتابیس تغییر نمی‌کند و اجرای SQL لازم نیست.
5. پس از ارتقا یک بار صفحه را با بارگذاری اجباری تازه کنید تا فایل‌های JavaScript نسخه جدید دریافت شوند.

میانبرهای صفحه‌کلید در README و راهنمای داخل فرم سند فهرست شده‌اند.
