# Changelog

## 1.5.0 – بازطراحی ظاهر چاپی و رابط واکنش‌گرا

- قالب جدید چاپ A4: سربرگ با لوگو و عنوان سند، کادر مشخصات فروشنده و خریدار، جدول اقلام با تکرار سرستون در صفحه‌های بعد، مبلغ نهایی به حروف، جمع‌بندی مالی، اطلاعات واریز و کادر مهر و امضا.
- شماره‌گذاری صفحه («صفحه X از Y») در چاپ، جلوگیری از شکستن ردیف‌ها و بخش‌های مهم بین دو صفحه، و واترمارک «پیش‌نویس» / «باطل شده» روی همه صفحه‌ها.
- برچسب وضعیت روی سند: تسویه‌شده، پیش‌نویس، باطل‌شده. ارقام فارسی و جداکننده هزارگان فارسی در سند چاپی.
- سه قالب بازطراحی‌شده (کلاسیک، مدرن، ساده)؛ قالب «ساده» برای چاپ‌گر سیاه‌وسفید و کم‌مصرف.
- نمایش واکنش‌گرای سند در موبایل: اقلام به کارت تبدیل می‌شوند و هیچ اسکرول افقی ایجاد نمی‌شود.
- فهرست‌ها (داشبورد، مشتریان، اسناد، پرداخت‌ها) در موبایل به کارت تبدیل می‌شوند؛ فرم ردیف‌ها برای لمس بهینه شد.
- رفع پهن‌شدن صفحه در موبایل (اسکرول افقی ناشی از نوار منو)؛ بررسی‌شده در عرض ۳۲۰ تا ۷۶۸ پیکسل.
- فونت وزیرمتن (Vazirmatn، مجوز OFL) داخل پروژه قرار گرفت؛ بدون وابستگی به CDN یا اینترنت.
- CSS از فایل فشرده داخل `app.php` به `assets/app.css` و `assets/doc.css` منتقل شد. صفحه ورود نیز هماهنگ شد.
- کلاس‌های جدید `src/PersianText.php` (ارقام و مبلغ به حروف) و `src/InvoiceView.php` (قالب سند). هسته مالی، دیتابیس و API بدون تغییر هستند.

## نصب cPanel بدون Terminal

- افزودن نصب‌کننده مرورگری یک‌بارمصرف `install.php` با کنترل HTTPS، CSRF و کلید تصادفی نصب.
- ایجاد خودکار جداول MySQL 8 از `sql/schema.sql` فقط در دیتابیس خالی و بدون حذف جدول یا داده.
- ایجاد مدیر اولیه در همان فرایند نصب و ذخیره امن رمز با `password_hash()`.
- ساخت خودکار `config/config.local.php` با مجوز محدود و غیرفعال بودن API به‌صورت پیش‌فرض.
- قفل‌کردن نصب‌کننده پس از موفقیت و حذف کلید نصب؛ افزودن مسیر نصب به راهنمای cPanel.
- هماهنگ‌سازی `.gitignore` و `package.ps1` برای حذف کلید نصب، تنظیمات محلی و فایل‌های موقت از Git و ZIP استقرار.

## نسخه بازبینی‌شده پس از invoice-core-v2

- جایگزینی عملیات عددی ناامن با محاسبات رشته‌ای دقیق؛ اجرای آزمون بدون BCMath.
- اصلاح توزیع تخفیف Largest Remainder برای اعداد بزرگ.
- تفکیک مبلغ دریافتی از مبلغ تخصیص‌یافته به فاکتور با جدول `payment_allocations`.
- افزودن دفتر اعتبار منبع‌دار و تخصیص‌های اعتباری قابل برگشت.
- افزودن ابطال با ترکیب بازپرداخت و اعتبار برای هر پرداخت.
- افزودن برگشت پرداخت با کنترل اعتبار مصرف‌شده.
- افزودن عملیات جایگزینی اعتبار مصرف‌شده با پرداخت جدید.
- افزودن تبدیل پیش‌فاکتور صادرشده به پیش‌نویس فاکتور جدید.
- افزودن کلید یکتای درخواست برای عملیات مالی حساس.
- حذف رمز پیش‌فرض ثابت مدیر و افزودن ابزار CLI ساخت مدیر.
- افزودن محدودیت تلاش ورود، CSRF، سخت‌سازی نشست و مسدودسازی مسیرهای خصوصی.
- افزودن API برای مشتری، فاکتور، وضعیت و گردش مالی.
- افزودن تست اعداد بزرگ، ارقام فارسی و سناریوهای محاسباتی.

## محدودیت باقی‌مانده

این بسته هنوز رابط کامل مدیریت فاکتور، PDF فارسی، مدیریت کالا/خدمت، گزارش‌ها و آزمون یکپارچه واقعی MySQL را شامل نمی‌شود.

## 1.1.0 – رابط کاربری اولیه فارسی
- اضافه شدن داشبورد عملیاتی، فهرست مشتریان، فرم ثبت مشتری و ایجاد پیش‌نویس فاکتور/پیش‌فاکتور.
- اضافه شدن فهرست اسناد، صفحه جزئیات، صدور سند، تبدیل پیش‌فاکتور صادرشده به پیش‌نویس فاکتور و ثبت پرداخت.
- اضافه شدن قالب چاپ واکنش‌گرا و قابلیت ذخیره PDF از طریق چاپگر مرورگر.
- حفظ هسته مالی و استفاده مستقیم از `InvoiceService`؛ عملیات مالی از محاسبات مستقل رابط کاربری عبور نمی‌کنند.
- مسیر اصلی `/invoice/` به رابط کاربری هدایت می‌شود؛ API همچنان از `/invoice/index.php?r=...` قابل دسترسی است.

## بازبینی فنی و اصلاحات تکمیلی

- یکپارچه‌سازی بارگذاری تنظیمات؛ پشتیبانی از `config.local.php` مطابق راهنمای نصب و حفظ سازگاری با `config.php` قدیمی.
- افزودن اعتبارسنجی تنظیمات و امکان تعیین مسیر با `INVOICE_APP_CONFIG`.
- اصلاح دریافت نرخ مالیات با پشتیبانی از ارقام فارسی و عربی و جداکننده اعشاری فارسی.
- محدود کردن endpointهای تغییردهنده API به متد `POST`.
- حذف انتساب اشتباه عملیات API به اولین مدیر دیتابیس؛ رخدادهای API بدون شناسه کاربر جعلی ثبت می‌شوند.
- محدودسازی مسیر بازگشت رابط کاربری به مسیرهای داخلی.
- نمایش مشخصات مشتری از Snapshot ذخیره‌شده در زمان ایجاد سند؛ تغییر بعدی اطلاعات مشتری نباید اسناد قبلی را تغییر دهد.
- اعتبارسنجی طول شرح ابطال، بازپرداخت و برگشت پرداخت.
- افزایش تست‌های محاسباتی از ۶۱ به ۶۶ مورد.


## 1.2.0 - قالب حرفه‌ای فاکتور و پروفایل فروشنده

- افزودن جدول `company_profile` برای نگهداری اطلاعات رسمی فروشنده.
- افزودن صفحه تنظیمات فروشنده با مشخصات ثبتی، تماس، نشانی، اطلاعات بانکی و پیام پایانی.
- افزودن بارگذاری امن لوگو با محدودیت نوع، حجم و ابعاد تصویر.
- افزودن سربرگ چاپی شامل لوگو و اطلاعات فروشنده، بخش خریدار و مشخصات سند، پاصفحه، اطلاعات واریز و محل امضا.
- ذخیره Snapshot اطلاعات فروشنده در زمان ایجاد پیش‌نویس برای حفظ سوابق اسناد.
- جلوگیری از قرارگیری فایل‌های لوگوی runtime در Git و بسته استقرار.

## [1.3.0] - 2026-12-02

### Added
- Draft editing screen with editable invoice/proforma line items, quantities, unit prices, line discounts, tax flags/rates, global discount, extra cost and notes.
- Draft deletion from the document detail page, with explicit browser confirmation.
- Edit and delete operations are restricted by the service layer to documents whose state is `draft`.
- Improved A4 print stylesheet for browser printing and Save as PDF, including print-safe table sizing, borders, spacing and background handling.

### Safety
- Issued and cancelled documents are not editable or deletable from the UI; issued documents must use the cancellation workflow instead of destructive deletion.
- Customer and document type are intentionally fixed during draft editing to avoid accidental reassignment of an existing document.

### Validation
- PHP syntax check passed for `public/app.php` and `src/InvoiceService.php`.
- Existing calculation/core test suite: 66 passed, 0 failed.
- Database integration tests against the live cPanel database have not been run.

## [1.4.0] - 2026-12-03

### Added
- Added `OFF` as a separate unofficial invoice type with its own `OFF-YYYY-XXXXXX` numbering sequence.
- Added three selectable print layouts: classic, modern, and minimal.
- Added a clear unofficial-document notice on print/PDF output.
- Added a unified cPanel deployment guide and a one-time SQL migration from 1.3.0.

### Mobile
- Improved touch targets, line-item entry layout, and invoice detail layout on narrow screens.
- Kept the application browser-based and responsive; no external CDN or native app dependency was added.

### Financial safeguards
- Unofficial invoices cannot use the existing payment workflow. Existing official invoice and proforma behavior remains unchanged.
- Existing invoice rows and sequence counters are preserved by the migration.
