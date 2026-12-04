<?php
declare(strict_types=1);

namespace Invoice;

/** Deterministic invoice calculation engine. All money values are whole Toman. */
final class InvoiceCalculator
{
    private static function textLength(string $value): int
    {
        if (function_exists('mb_strlen')) return mb_strlen($value, 'UTF-8');
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? strlen($value) : $count;
    }

    /** Apply document-level invariants before calculation or persistence. */
    public function normalizeLinesForDocumentType(array $lines, string $documentType): array
    {
        if (!in_array($documentType, ['INV', 'PRO', 'OFF'], true)) {
            throw new InvoiceValidationException('نوع سند نامعتبر است.');
        }
        if ($documentType === 'OFF') {
            foreach ($lines as &$line) {
                if (is_array($line)) {
                    $line['taxable'] = false;
                    $line['tax_rate_bp'] = 0;
                }
            }
            unset($line);
        }
        return $lines;
    }

    public function calculate(array $lines, int $globalDiscount = 0, int $extraCost = 0): array
    {
        if ($lines === []) throw new InvoiceValidationException('فاکتور باید حداقل یک ردیف داشته باشد.');
        if (count($lines) > 150) throw new InvoiceValidationException('تعداد ردیف‌های فاکتور نمی‌تواند بیشتر از ۱۵۰ باشد.');
        $globalDiscount = Money::parseAmount($globalDiscount, 'تخفیف کلی');
        $extraCost = Money::parseAmount($extraCost, 'هزینه جانبی');
        $rows = []; $sumNet = '0';

        foreach (array_values($lines) as $i => $line) {
            if (!is_array($line) || !array_key_exists('quantity', $line) || !array_key_exists('unit_price', $line)) {
                throw new InvoiceValidationException('اطلاعات ردیف ' . ($i+1) . ' ناقص است.');
            }
            if (!is_string($line['quantity']) && !is_int($line['quantity'])) throw new InvoiceValidationException('تعداد باید به‌صورت رشته یا عدد صحیح ارسال شود.');
            $qtyMilli = Money::parseQuantityMilli((string)$line['quantity']);
            $price = Money::parseUnitPrice($line['unit_price'], 'قیمت واحد');
            $discount = Money::parseAmount($line['line_discount'] ?? 0, 'تخفیف ردیف');

            $gross = Money::assertAmount(Money::roundDiv(Money::bcmul((string)$qtyMilli, (string)$price), '1000'), 'مبلغ ناخالص ردیف');
            if ($discount > $gross) throw new InvoiceValidationException('تخفیف ردیف نمی‌تواند بیشتر از مبلغ ناخالص باشد.');
            $net = $gross - $discount;
            $description = trim((string)($line['description'] ?? ''));
            if ($description === '') throw new InvoiceValidationException('شرح ردیف ' . ($i+1) . ' الزامی است.');
            if (self::textLength($description) > 500) throw new InvoiceValidationException('عنوان ردیف از ۵۰۰ نویسه بیشتر است.');
            $sumNet = Money::bcadd($sumNet, (string)$net);
            Money::assertAmount($sumNet, 'جمع مبالغ خالص');

            $taxable = filter_var($line['taxable'] ?? false, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($taxable === null) throw new InvoiceValidationException('وضعیت مشمول یا معاف بودن ردیف نامعتبر است.');
            $rate = $taxable ? Money::parseAmount($line['tax_rate_bp'] ?? 0, 'نرخ مالیات') : 0;
            if ($rate > 10000) throw new InvoiceValidationException('نرخ مالیات باید بین صفر تا ۱۰۰ درصد باشد.');

            $rows[] = [
                'description' => $description,
                'quantity_milli' => $qtyMilli,
                'unit_price' => $price,
                'gross' => $gross,
                'line_discount' => $discount,
                'net' => $net,
                'taxable' => $taxable,
                'tax_rate_bp' => $rate,
                'global_discount_share' => 0,
                'final' => 0,
                'tax' => 0,
                'total' => 0,
            ];
        }

        $shares = $this->distributeDiscount(array_column($rows, 'net'), $globalDiscount);
        $sumFinal = '0'; $sumTax = '0';
        foreach ($rows as $i => &$row) {
            $row['global_discount_share'] = $shares[$i];
            $row['final'] = $row['net'] - $shares[$i];
            $row['tax'] = ($row['taxable'] && $row['tax_rate_bp'] > 0)
                ? Money::toInt(Money::roundDiv(Money::bcmul((string)$row['final'], (string)$row['tax_rate_bp']), '10000'))
                : 0;
            $row['total'] = Money::assertAmount(Money::bcadd((string)$row['final'], (string)$row['tax']), 'مبلغ نهایی ردیف');
            $sumFinal = Money::bcadd($sumFinal, (string)$row['final']);
            $sumTax = Money::bcadd($sumTax, (string)$row['tax']);
        }
        unset($row);

        $grand = Money::bcadd(Money::bcadd($sumFinal, $sumTax), (string)$extraCost);
        return [
            'lines' => $rows,
            'totals' => [
                'sum_net' => Money::toInt($sumNet),
                'global_discount' => $globalDiscount,
                'sum_after_discount' => Money::toInt($sumFinal),
                'sum_tax' => Money::toInt($sumTax),
                'extra_cost' => $extraCost,
                'grand_total' => Money::assertAmount($grand, 'مبلغ نهایی فاکتور'),
            ],
        ];
    }

    /** Largest Remainder allocation; ties go to earlier displayed line. */
    public function distributeDiscount(array $nets, int $discount): array
    {
        if ($discount < 0) throw new InvoiceValidationException('تخفیف کلی نمی‌تواند منفی باشد.');
        $sum = '0';
        foreach ($nets as $n) {
            if (!is_int($n) || $n < 0) throw new InvoiceValidationException('مبلغ ردیف نامعتبر است.');
            $sum = Money::bcadd($sum, (string)$n);
        }
        if (Money::bccomp((string)$discount, $sum) > 0) throw new InvoiceValidationException('تخفیف کلی از جمع مبالغ ردیف‌ها بیشتر است.');
        if ($discount === 0) return array_fill(0, count($nets), 0);
        if ($sum === '0') throw new InvoiceValidationException('برای مبلغ صفر نمی‌توان تخفیف کلی اعمال کرد.');

        $alloc = []; $remainders = []; $allocated = '0';
        foreach (array_values($nets) as $i => $net) {
            $product = Money::bcmul((string)$net, (string)$discount);
            [$q, $r] = Money::divmod($product, $sum);
            $alloc[$i] = Money::toInt($q);
            $remainders[$i] = $r;
            $allocated = Money::bcadd($allocated, $q);
        }
        $left = Money::toInt(Money::bcsub((string)$discount, $allocated));
        $order = array_keys($nets);
        usort($order, static function (int $a, int $b) use ($remainders): int {
            $cmp = Money::bccomp($remainders[$b], $remainders[$a]);
            return $cmp !== 0 ? $cmp : ($a <=> $b);
        });
        // Largest-remainder theorem guarantees left < number of positive-weight rows.
        for ($i = 0; $i < $left; $i++) $alloc[$order[$i]]++;
        ksort($alloc);
        return array_values($alloc);
    }
}
