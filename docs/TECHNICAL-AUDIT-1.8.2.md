# گزارش فنی نسخه 1.8.2

## هدف انتشار

مرحله سوم تفکیک معماری: انتقال خواندن داده از Viewها به یک Read Model مستقل، بدون تغییر قواعد مالی و بدون تغییر Schema.

## تغییرات

- کلاس `InvoicePageController` در `src/Http/PageController.php` Context درخواست GET و بازه گزارش را می‌سازد و بارگذاری داده را به Read Model می‌سپارد.
- کلاس `InvoicePageDataLoader` در `src/ReadModel/PageDataLoader.php` مسئول آماده‌سازی داده برای ۹ صفحه است.
- Queryهای داشبورد، گزارش‌ها، مشتریان، کاتالوگ، تنظیمات، ایجاد سند، ویرایش پیش‌نویس، فهرست اسناد و جزئیات سند به این کلاس منتقل شده‌اند.
- Viewها دیگر به `$db`، `$pdo` یا متدهای `query/prepare/exec` دسترسی ندارند.
- `public/app.php` اکنون GET Controller را فراخوانی و داده‌های برگشتی را به Viewها تحویل می‌دهد.
- عملیات POST همچنان در `src/Http/PostActionHandler.php` است.

## حفظ رفتار

SQLها و فیلترهای موجود به همان شروط و سقف‌های قبلی منتقل شده‌اند. تعریف فروش رسمی، محاسبه تسویه، فیلتر تاریخ، ترتیب نتایج و سقف فهرست‌ها در این نسخه عمداً تغییر نکرده‌اند.

## آزمون‌ها

- `php tests/run.php`: ۱۹ تست موفق، صفر ناموفق.
- PHP lint برای تمام فایل‌های PHP: بدون خطای نحوی.
- `node --check` برای فایل‌های JavaScript و Service Worker: بدون خطای نحوی.
- بررسی ساختاری: هیچ View مستقلاً Query دیتابیس اجرا نمی‌کند.
- تست MySQL/MariaDB، مرورگر واقعی و تست staging در این محیط اجرا نشده‌اند؛ `pdo_mysql` و درایور PDO قابل استفاده وجود ندارد.

## پایگاه داده و استقرار

- `sql/schema.sql` بدون تغییر است.
- هیچ Migration لازم نیست.
- فایل‌های اجرایی جدید: `src/Http/PageController.php` و `src/ReadModel/PageDataLoader.php`.
- هنگام ارتقا، `config/config.local.php`، لوگوهای آپلودی و سایر داده‌های محلی حفظ شوند.

## موارد باقی‌مانده

- `public/app.php` هنوز نقش Front Controller، ساخت Service، انتخاب مسیر، اعتبارسنجی بازه گزارش و پوسته HTML را با هم دارد.
- Read Model فعلاً یک کلاس متمرکز است؛ در گام بعد بهتر است به Query Objectهای کوچک‌تر مانند `DashboardQueries`, `ReportQueries`, `CustomerQueries` و `InvoiceQueries` تفکیک شود.
- helperهای سراسری و قرارداد Response/Request هنوز مستقل نشده‌اند.
- Pagination سمت سرور، تست هم‌زمانی InnoDB، تست مرورگر و تست staging همچنان نیازمند کار هستند.
