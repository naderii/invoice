# گزارش فنی نسخه 1.11.7

- بازطراحی کامل `views/pages/new.php` و کارت‌های ردیف اقلام.
- بازطراحی `assets/app.css` با breakpointهای موبایل، تبلت و دسکتاپ.
- اصلاح `public/app.php`: حذف منطق قدیمی مخفی‌سازی فیلدهای تخفیف و درج دکمه هم‌ردیف در Grid.
- حفظ شناسه‌های DOM موردنیاز `assets/js/invoice-form.js` برای محاسبه زنده: `tCount`, `tSumNet`, `tDiscountRow`, `tDiscount`, `tTaxRow`, `tTax`, `tExtraRow`, `tExtra`, `tGrand`, `tWords`, `tError`.
- حفظ نام فیلدهای POST و endpointهای ثبت سریع.
- بدون تغییر سرویس مالی، محاسبه‌گر سرور، کنترل دسترسی یا Schema دیتابیس.
- تست واحد: 50/50 موفق؛ PHP lint صفحات تغییرکرده موفق.
- بررسی تعاملی با داده واقعی و مرورگر موبایل روی cPanel هنوز نیازمند تأیید پس از استقرار است.
