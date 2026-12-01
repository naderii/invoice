# Simple Invoice Manager – Core (PHP + MySQL)

هسته محاسباتی و تراکنشی سامانه صدور فاکتور، مطابق **سند ۳** (قوانین مالی قطعی).

## ویژگی‌های نسخه ۱

- محاسبات مالی کاملاً صحیح با BCMath (بدون float)
- توزیع تخفیف کلی با الگوریتم Largest Remainder
- محاسبه مجدد مالیات پس از تخفیف کلی
- شماره‌گذاری امن با قفل رکورد (`SELECT … FOR UPDATE`)
- مدیریت پرداخت جزئی / کامل / اضافه‌پرداخت → اعتبار مشتری
- ابطال فاکتور با تبدیل خودکار مبالغ دریافتی به اعتبار
- تاریخچه کامل اعتبار (credit ledger)
- Audit log برای تمام عملیات مالی

## ساختار پروژه

```
proj/
├── src/
│   ├── Money.php
│   ├── InvoiceCalculator.php
│   ├── InvoiceService.php
│   ├── PaymentStatus.php
│   ├── DocumentNumber.php
│   └── InvoiceValidationException.php
├── sql/
│   └── schema.sql
├── tests/
│   └── run.php
├── public/
│   └── index.php          ← API ساده JSON
└── README.md
```

## پیش‌نیازها

- PHP ≥ 8.1 با افزونه‌های `bcmath` و `pdo_mysql`
- MySQL 8 / MariaDB 10.5+

## نصب سریع

```bash
# 1. ساخت دیتابیس
mysql -u root -p < sql/schema.sql

# 2. متغیرهای محیطی
export ADMIN_TOKEN="your-strong-secret"
export DB_DSN="mysql:host=127.0.0.1;dbname=invoicing;charset=utf8mb4"
export DB_USER="invoice_user"
export DB_PASS="strong-password"

# 3. اجرای تست‌ها
php tests/run.php

# 4. سرور توسعه
php -S localhost:8000 -t public
```

## API (حداقلی)

همه درخواست‌ها نیاز به هدر دارند:
```
Authorization: Bearer <ADMIN_TOKEN>
```

| متد | مسیر | توضیح |
|-----|------|-------|
| POST | `/calculate` | محاسبه بدون ذخیره |
| POST | `/invoices` | ایجاد پیش‌نویس |
| POST | `/issue` | صدور نهایی + تخصیص شماره |
| POST | `/pay` | ثبت پرداخت |
| POST | `/apply-credit` | مصرف اعتبار مشتری |
| POST | `/cancel` | ابطال فاکتور |
| POST | `/refund` | بازپرداخت نقدی از اعتبار |
| GET  | `/status?id=` | وضعیت پرداخت فاکتور |

## قوانین مالی قطعی (یادآوری)

1. واحد ذخیره: **تومان** (عدد صحیح)
2. گرد کردن: نزدیک‌ترین تومان، نیم به بالا
3. ترتیب محاسبه:  
   ناخالص ردیف → تخفیف ردیف → توزیع تخفیف کلی → مالیات روی مبلغ نهایی ردیف → جمع + هزینه‌های جانبی
4. اضافه‌پرداخت → اعتبار مشتری
5. ابطال فاکتور دارای پرداخت → تبدیل مبالغ به اعتبار (بازپرداخت نقدی عملیات جداگانه است)
6. شماره فاکتور فقط در لحظه صدور تخصیص داده می‌شود

## محدودیت‌های نسخه ۱

- فقط نقش Admin (توکن)
- بدون رابط کاربری HTML
- بدون گزارش‌های پیشرفته
- بدون انبارداری و درگاه پرداخت

## تست

```bash
php tests/run.php
```

تمام سناریوهای اصلی سند ۳ باید پاس شوند.
