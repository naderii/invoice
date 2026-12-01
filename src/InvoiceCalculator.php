<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Invoice calculation engine – strictly follows Doc 3 (v1.0) sections 3 & 4.
 *
 * Input line example:
 * [
 *   'quantity'      => '2',
 *   'unit_price'    => 5000000,
 *   'line_discount' => 0,
 *   'taxable'       => true,
 *   'tax_rate_bp'   => 1000,          // 10.00 %  (basis points)
 *   'description'   => 'Service'
 * ]
 *
 * Rows keep their original order (used for Largest-Remainder tie-breaking).
 */
final class InvoiceCalculator
{
    /**
     * @param array<int, array<string, mixed>> $lines
     * @return array{lines: array<int, array<string, int|bool>>, totals: array<string, int>}
     */
    public function calculate(array $lines, int $globalDiscount = 0, int $extraCost = 0): array
    {
        if ($lines === []) {
            throw new InvoiceValidationException('Invoice needs at least one line.');
        }
        if ($globalDiscount < 0) {
            throw new InvoiceValidationException('Global discount cannot be negative.');
        }
        if ($extraCost < 0) {
            throw new InvoiceValidationException('Extra cost cannot be negative.');
        }

        $rows   = [];
        $sumNet = '0';

        // ------------------------------------------------------------------
        // Steps 1-3: gross, line discount, net
        // ------------------------------------------------------------------
        foreach (array_values($lines) as $i => $l) {
            $qtyMilli     = Money::parseQuantityMilli((string) $l['quantity']);
            $price        = (int) $l['unit_price'];
            $lineDiscount = (int) ($l['line_discount'] ?? 0);

            if ($price > Money::MAX_UNIT_PRICE) {
                throw new InvoiceValidationException("Line " . ($i + 1) . ": unit price exceeds the allowed limit.");
            }
            if ($price < 0) {
                throw new InvoiceValidationException("Line " . ($i + 1) . ": negative unit price.");
            }
            if ($lineDiscount < 0) {
                throw new InvoiceValidationException("Line " . ($i + 1) . ": negative line discount.");
            }

            $gross = Money::assertAmount(
                Money::roundDiv(Money::bcmul((string) $qtyMilli, (string) $price), '1000'),
                "Line " . ($i + 1) . " amount"
            );

            if ($lineDiscount > $gross) {
                throw new InvoiceValidationException("Line " . ($i + 1) . ": discount exceeds gross amount.");
            }

            $taxable = (bool) ($l['taxable'] ?? false);
            $rate    = $taxable ? (int) ($l['tax_rate_bp'] ?? 0) : 0;
            if ($rate < 0 || $rate > 10000) { // 0% … 100%
                throw new InvoiceValidationException("Line " . ($i + 1) . ": invalid tax rate.");
            }

            $net = $gross - $lineDiscount;
            $sumNet = Money::bcadd($sumNet, (string) $net);
            Money::assertAmount($sumNet, 'Invoice total');

            $rows[] = [
                'quantity_milli'       => $qtyMilli,
                'unit_price'           => $price,
                'gross'                => $gross,
                'line_discount'        => $lineDiscount,
                'net'                  => $net,
                'taxable'              => $taxable,
                'tax_rate_bp'          => $rate,
                'global_discount_share'=> 0, // filled later
                'final'                => 0,
                'tax'                  => 0,
                'total'                => 0,
            ];
        }

        // ------------------------------------------------------------------
        // Step 4: distribute global discount (Largest Remainder)
        // ------------------------------------------------------------------
        $nets = array_column($rows, 'net');
        $shares = $this->distributeDiscount($nets, $globalDiscount);

        foreach ($rows as $i => &$r) {
            $r['global_discount_share'] = $shares[$i];
            $r['final'] = $r['net'] - $r['global_discount_share'];
        }
        unset($r);

        // ------------------------------------------------------------------
        // Steps 5-7: tax on final amount of each line + totals
        // ------------------------------------------------------------------
        $sumFinal = 0;
        $sumTax   = 0;

        foreach ($rows as &$r) {
            $r['tax'] = ($r['taxable'] && $r['tax_rate_bp'] > 0)
                ? Money::toInt(Money::roundDiv(
                    Money::bcmul((string) $r['final'], (string) $r['tax_rate_bp']),
                    '10000'
                  ))
                : 0;

            $r['total'] = $r['final'] + $r['tax'];
            if ($r['total'] > Money::MAX_AMOUNT) {
                throw new InvoiceValidationException('Line total exceeds the allowed limit.');
            }
            $sumFinal += $r['final'];
            $sumTax   += $r['tax'];
        }
        unset($r);

        $grandTotal = $sumFinal + $sumTax + $extraCost;
        Money::assertAmount((string) $grandTotal, 'Invoice total');

        return [
            'lines'  => $rows,
            'totals' => [
                'sum_net'            => Money::toInt($sumNet),
                'global_discount'    => $globalDiscount,
                'sum_after_discount' => $sumFinal,
                'sum_tax'            => $sumTax,
                'extra_cost'         => $extraCost,
                'grand_total'        => $grandTotal,
            ],
        ];
    }

    /**
     * Largest Remainder distribution (Doc 3 section 4).
     * Guarantees that the sum of allocated shares equals the requested discount exactly.
     *
     * @param int[] $nets
     * @return int[]
     */
    public function distributeDiscount(array $nets, int $discount): array
    {
        $nets = array_values($nets);
        $sum  = '0';
        foreach ($nets as $n) {
            $sum = Money::bcadd($sum, (string) $n);
        }

        if ($discount < 0) {
            throw new InvoiceValidationException('Global discount cannot be negative.');
        }
        if (Money::bccomp((string) $discount, $sum) > 0) {
            throw new InvoiceValidationException('Global discount exceeds sum of line net amounts.');
        }
        if ($discount === 0) {
            return array_fill(0, count($nets), 0);
        }

        $alloc     = [];
        $rem       = [];
        $allocated = 0;

        foreach ($nets as $i => $n) {
            $prod       = Money::bcmul((string) $n, (string) $discount);
            $q          = Money::bcdiv($prod, $sum, 0);
            $alloc[$i]  = (int) $q;
            $rem[$i]    = Money::bcmod($prod, $sum);
            $allocated += $alloc[$i];
        }

        $left  = $discount - $allocated;
        $order = array_keys($nets);

        // Larger remainder first; tie → earlier display order
        usort($order, static function (int $a, int $b) use ($rem): int {
            $c = Money::bccomp($rem[$b], $rem[$a]);
            return $c !== 0 ? $c : ($a <=> $b);
        });

        for ($k = 0; $k < $left; $k++) {
            $alloc[$order[$k]]++;
        }

        return $alloc;
    }
}
