<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Printable invoice document (A4 sheet on screen, same markup for print).
 * Display only. All amounts come from stored invoice rows; nothing is recalculated here.
 */
final class InvoiceView
{
    public const TEMPLATES = ['classic' => 'کلاسیک', 'modern' => 'مدرن', 'minimal' => 'ساده'];

    private static function e(mixed $v): string
    {
        return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function fa(mixed $v): string
    {
        return PersianText::digits((string)$v);
    }

    private static function money(int|string $n): string
    {
        return PersianText::digits(str_replace(',', '٬', number_format((int)$n, 0, '.', ',')));
    }

    private static function qty(int $milli): string
    {
        $whole = intdiv($milli, 1000);
        $frac = $milli % 1000;
        $s = $frac === 0 ? (string)$whole : $whole . '.' . rtrim(str_pad((string)$frac, 3, '0', STR_PAD_LEFT), '0');
        return PersianText::digits(str_replace('.', '٫', $s));
    }

    /** One label/value row; empty values are skipped so the sheet never shows blank fields. */
    private static function row(string $label, ?string $valueHtml): string
    {
        if ($valueHtml === null || trim(strip_tags($valueHtml)) === '') return '';
        return '<div class="doc-field"><dt>' . self::e($label) . '</dt><dd>' . $valueHtml . '</dd></div>';
    }

    private static function num(mixed $v): ?string
    {
        $v = trim((string)$v);
        return $v === '' ? null : '<bdi dir="ltr">' . self::e(self::fa($v)) . '</bdi>';
    }

    private static function text(mixed $v): ?string
    {
        $v = trim((string)$v);
        return $v === '' ? null : self::e($v);
    }

    /**
     * @param array<string,mixed> $inv invoice row (+ customer_name)
     * @param list<array<string,mixed>> $items
     * @param array<string,mixed> $seller seller snapshot
     * @param array<string,mixed> $buyer customer snapshot
     * @param array<string,mixed> $status payment status (paid, credit_used, remaining, status)
     * @param callable(?string):string $dateFmt Jalali date formatter
     */
    public static function render(array $inv, array $items, array $seller, array $buyer, array $status, string $template, string $docLabel, callable $dateFmt): string
    {
        if (!isset(self::TEMPLATES[$template])) $template = 'classic';
        $type = (string)$inv['doc_type'];
        $state = (string)$inv['state'];
        $number = $inv['number'] ?: 'پیش‌نویس #' . $inv['id'];
        $isPaid = $type === 'INV' && $state === 'issued' && ($status['status'] ?? '') === 'paid';

        $stamp = '';
        if ($state === 'draft') $stamp = ['پیش‌نویس', 'draft'];
        elseif ($state === 'cancelled') $stamp = ['باطل شده', 'cancelled'];
        elseif ($isPaid) $stamp = ['تسویه‌شده', 'paid'];

        $title = $type === 'PRO' ? 'پیش‌فاکتور فروش' : ($type === 'OFF' ? 'فاکتور فروش (غیررسمی)' : 'فاکتور رسمی فروش');
        $grand = (int)$inv['grand_total'];
        $afterDiscount = (int)$inv['sum_net'] - (int)$inv['global_discount'];
        // Invoice snapshots may predate current upload validation. Only render
        // application-managed raster logos; never trust an arbitrary stored URL/path.
        $logoPath = (string)($seller['logo_path'] ?? '');
        $sellerLogo = preg_match('~\Auploads/company/[a-f0-9]{40}\.(?:png|jpg|webp)\z~i', $logoPath)
            ? $logoPath
            : '';

        ob_start();
        ?>
<article class="doc tpl-<?= self::e($template) ?>" data-state="<?= self::e($state) ?>" data-type="<?= self::e($type) ?>" id="printArea" aria-label="<?= self::e($docLabel) ?>">
<?php if ($state === 'draft' || $state === 'cancelled'): ?>
  <div class="doc-watermark" aria-hidden="true"><?= self::e($stamp[0]) ?></div>
<?php endif ?>

  <header class="doc-head">
    <div class="doc-brand">
<?php if ($sellerLogo !== ''): ?>
      <div class="doc-logo"><img src="<?= self::e($sellerLogo) ?>" alt="لوگوی فروشنده"></div>
<?php endif ?>
      <div class="doc-brand-text">
        <div class="doc-seller-name"><?= self::e($seller['company_name'] ?? $seller['name'] ?? '') ?></div>
<?php if (!empty($seller['brand_name'])): ?>
        <div class="doc-seller-brand"><?= self::e($seller['brand_name']) ?></div>
<?php endif ?>
      </div>
    </div>
    <div class="doc-title-block">
      <h1 class="doc-title"><?= self::e($title) ?></h1>
<?php if ($stamp !== ''): ?>
      <span class="doc-badge doc-badge-<?= self::e($stamp[1]) ?>"><?= self::e($stamp[0]) ?></span>
<?php endif ?>
      <dl class="doc-meta">
        <div><dt>شماره</dt><dd><?php if ($inv['number']): ?><bdi dir="ltr"><?= self::e(self::fa($number)) ?></bdi><?php else: ?><?= self::e(self::fa($number)) ?><?php endif ?></dd></div>
        <div><dt>تاریخ صدور</dt><dd><bdi dir="ltr"><?= self::e(self::fa($inv['issued_at'] !== null ? $dateFmt((string)$inv['issued_at']) : '—')) ?></bdi></dd></div>
        <div><dt>تاریخ ثبت</dt><dd><bdi dir="ltr"><?= self::e(self::fa($dateFmt((string)$inv['created_at']))) ?></bdi></dd></div>
      </dl>
    </div>
  </header>

<?php if ($type === 'OFF'): ?>
  <div class="doc-note-unofficial">فاکتور غیررسمی — صرفاً جهت اطلاع و توافق طرفین؛ فاقد عنوان فاکتور رسمی مالیاتی</div>
<?php endif ?>

  <section class="doc-parties">
    <div class="doc-party">
      <h2>مشخصات فروشنده</h2>
      <dl>
        <?= self::row('نام', self::text($seller['company_name'] ?? $seller['name'] ?? '')) ?>
        <?= self::row('شناسه ملی', self::num($seller['national_id'] ?? '')) ?>
        <?= self::row('کد اقتصادی', self::num($seller['economic_code'] ?? '')) ?>
        <?= self::row('شماره ثبت', self::num($seller['registration_number'] ?? '')) ?>
        <?= self::row('شناسه مالیاتی', self::num($seller['tax_id'] ?? '')) ?>
        <?= self::row('تلفن', self::num($seller['phone'] ?? '')) ?>
        <?= self::row('همراه', self::num($seller['mobile'] ?? '')) ?>
        <?= self::row('نشانی', !empty($seller['address']) ? nl2br(self::e($seller['address'])) : null) ?>
        <?= self::row('کد پستی', self::num($seller['postal_code'] ?? '')) ?>
      </dl>
    </div>
    <div class="doc-party">
      <h2>مشخصات خریدار</h2>
      <dl>
        <?= self::row('نام', self::text($buyer['name'] ?? $inv['customer_name'] ?? '')) ?>
        <?= self::row('کد ملی / شناسه', self::num($buyer['national_id'] ?? '')) ?>
        <?= self::row('تلفن', self::num($buyer['mobile'] ?? $inv['customer_mobile'] ?? '')) ?>
        <?= self::row('ایمیل', !empty($buyer['email']) ? '<bdi dir="ltr">' . self::e($buyer['email']) . '</bdi>' : null) ?>
        <?= self::row('نشانی', !empty($buyer['address']) ? nl2br(self::e($buyer['address'])) : null) ?>
        <?= self::row('کد پستی', self::num($buyer['postal_code'] ?? '')) ?>
      </dl>
    </div>
  </section>

  <table class="doc-items">
    <colgroup>
      <col class="c-row"><col class="c-desc"><col class="c-qty"><col class="c-money"><col class="c-money"><col class="c-money"><?php if ($type !== "OFF"): ?><col class="c-money"><?php endif ?>
    </colgroup>
    <thead>
      <tr>
        <th>ردیف</th><th>شرح کالا / خدمت</th><th>تعداد</th><th>قیمت واحد</th><th>تخفیف</th><?php if ($type !== "OFF"): ?><th>مالیات</th><?php endif ?><th>مبلغ نهایی</th>
      </tr>
    </thead>
    <tbody>
<?php foreach ($items as $n => $r): ?>
      <tr>
        <td class="t-row" data-label="ردیف"><?= self::fa($n + 1) ?></td>
        <td class="t-desc" data-label="شرح"><?= self::e($r['description']) ?></td>
        <td class="t-qty" data-label="تعداد"><?= self::qty((int)$r['quantity_milli']) ?></td>
        <td class="t-money" data-label="قیمت واحد"><?= self::money($r['unit_price']) ?></td>
        <td class="t-money" data-label="تخفیف"><?= self::money((int)$r['line_discount'] + (int)$r['global_discount_share']) ?></td>
        <?php if ($type !== "OFF"): ?><td class="t-money" data-label="مالیات"><?= self::money($r['tax']) ?></td><?php endif ?>
        <td class="t-money t-total" data-label="مبلغ نهایی"><?= self::money($r['total']) ?></td>
      </tr>
<?php endforeach ?>
    </tbody>
  </table>

  <section class="doc-summary">
    <div class="doc-words">
      <div class="doc-words-label">مبلغ نهایی به حروف</div>
      <div class="doc-words-text"><?= self::e(PersianText::words($grand)) ?> تومان</div>
<?php if (!empty($inv['notes'])): ?>
      <div class="doc-notes"><div class="doc-words-label">توضیحات</div><p><?= nl2br(self::e($inv['notes'])) ?></p></div>
<?php endif ?>
    </div>
    <table class="doc-totals">
      <tr><th>جمع خالص ردیف‌ها</th><td><?= self::money($inv['sum_net']) ?></td></tr>
<?php if ((int)$inv['global_discount'] > 0): ?>
      <tr><th>تخفیف کلی</th><td><?= self::money($inv['global_discount']) ?></td></tr>
      <tr><th>جمع پس از تخفیف</th><td><?= self::money($afterDiscount) ?></td></tr>
<?php endif ?>
      <?php if ($type !== "OFF"): ?><tr><th>مالیات</th><td><?= self::money($inv['sum_tax']) ?></td></tr><?php endif ?>
<?php if ((int)$inv['extra_cost'] > 0): ?>
      <tr><th>هزینه جانبی</th><td><?= self::money($inv['extra_cost']) ?></td></tr>
<?php endif ?>
      <tr class="grand"><th>مبلغ قابل پرداخت</th><td><?= self::money($grand) ?> <small>تومان</small></td></tr>
    </table>
  </section>

<?php if ($type === 'INV' && $state === 'issued'): ?>
  <section class="doc-payment">
    <div><span>پرداخت ثبت‌شده</span><b><?= self::money($status['paid'] ?? 0) ?></b></div>
    <div><span>اعتبار مصرف‌شده</span><b><?= self::money($status['credit_used'] ?? 0) ?></b></div>
    <div class="<?= ((int)($status['remaining'] ?? 0)) > 0 ? 'due' : 'ok' ?>"><span>مانده قابل پرداخت</span><b><?= self::money($status['remaining'] ?? 0) ?></b></div>
  </section>
<?php endif ?>

<?php if (!empty($seller['bank_name']) || !empty($seller['iban']) || !empty($seller['account_number'])): ?>
  <section class="doc-bank">
    <h2>اطلاعات واریز</h2>
    <dl>
      <?= self::row('بانک', self::text($seller['bank_name'] ?? '')) ?>
      <?= self::row('شماره شبا', !empty($seller['iban']) ? '<bdi dir="ltr" class="latin">' . self::e($seller['iban']) . '</bdi>' : null) ?>
      <?= self::row('شماره حساب', self::num($seller['account_number'] ?? '')) ?>
    </dl>
  </section>
<?php endif ?>

<?php if (!empty($seller['footer_message'])): ?>
  <div class="doc-footer-message"><?= nl2br(self::e($seller['footer_message'])) ?></div>
<?php endif ?>

  <section class="doc-signatures">
    <div><span>مهر و امضای فروشنده</span></div>
    <div><span>مهر و امضای خریدار</span></div>
  </section>

</article>
<?php
        return (string)ob_get_clean();
    }
}
