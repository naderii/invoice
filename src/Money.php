<?php
declare(strict_types=1);

namespace Invoice;

/** Exact non-negative integer arithmetic for Toman. No float operations. */
final class Money
{
    public const MAX_UNIT_PRICE = 9_000_000_000_000; // 9 trillion Toman per unit; safely above high-value server/network equipment.
    public const MAX_QUANTITY_MILLI = 999_999_999;
    public const MIN_QUANTITY_MILLI = 1;
    public const MAX_AMOUNT = 9_000_000_000_000_000;

    public static function normalizeDigits(string $value): string
    {
        return strtr($value, [
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9',
            '٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
        ]);
    }

    private static function norm(string $v): string
    {
        if (!preg_match('/^\d+$/', $v)) {
            throw new \InvalidArgumentException('Expected a non-negative integer string.');
        }
        $v = ltrim($v, '0');
        return $v === '' ? '0' : $v;
    }

    public static function bccomp(string $a, string $b): int
    {
        $a = self::norm($a); $b = self::norm($b);
        if (strlen($a) !== strlen($b)) return strlen($a) <=> strlen($b);
        return strcmp($a, $b) <=> 0;
    }

    public static function bcadd(string $a, string $b): string
    {
        $a = self::norm($a); $b = self::norm($b);
        $i = strlen($a)-1; $j = strlen($b)-1; $carry = 0; $out = '';
        while ($i >= 0 || $j >= 0 || $carry) {
            $x = $i >= 0 ? (int)$a[$i--] : 0;
            $y = $j >= 0 ? (int)$b[$j--] : 0;
            $n = $x + $y + $carry;
            $out .= (string)($n % 10); $carry = intdiv($n, 10);
        }
        return strrev($out);
    }

    public static function bcsub(string $a, string $b): string
    {
        $a = self::norm($a); $b = self::norm($b);
        if (self::bccomp($a, $b) < 0) throw new \InvalidArgumentException('Negative result is not supported.');
        $i = strlen($a)-1; $j = strlen($b)-1; $borrow = 0; $out = '';
        while ($i >= 0) {
            $x = (int)$a[$i--] - $borrow;
            $y = $j >= 0 ? (int)$b[$j--] : 0;
            $borrow = 0;
            if ($x < $y) { $x += 10; $borrow = 1; }
            $out .= (string)($x-$y);
        }
        return self::norm(strrev($out));
    }

    public static function bcmul(string $a, string $b): string
    {
        $a = self::norm($a); $b = self::norm($b);
        if ($a === '0' || $b === '0') return '0';
        $la = strlen($a); $lb = strlen($b); $res = array_fill(0, $la+$lb, 0);
        for ($i=$la-1; $i>=0; $i--) {
            for ($j=$lb-1; $j>=0; $j--) {
                $p = ((int)$a[$i]) * ((int)$b[$j]) + $res[$i+$j+1];
                $res[$i+$j+1] = $p % 10;
                $res[$i+$j] += intdiv($p, 10);
            }
        }
        return self::norm(implode('', $res));
    }

    /** @return array{0:string,1:string} quotient and remainder */
    public static function divmod(string $a, string $b): array
    {
        $a = self::norm($a); $b = self::norm($b);
        if ($b === '0') throw new \DivisionByZeroError();
        $q = ''; $r = '0';
        for ($i=0, $len=strlen($a); $i<$len; $i++) {
            $r = self::norm(($r === '0' ? '' : $r) . $a[$i]);
            $digit = 0;
            while (self::bccomp($r, $b) >= 0) { $r = self::bcsub($r, $b); $digit++; }
            $q .= (string)$digit;
        }
        return [self::norm($q), self::norm($r)];
    }

    public static function bcdiv(string $a, string $b, int $scale = 0): string
    {
        if ($scale !== 0) throw new \InvalidArgumentException('Only integer division is supported.');
        return self::divmod($a, $b)[0];
    }

    public static function bcmod(string $a, string $b): string
    {
        return self::divmod($a, $b)[1];
    }

    /** Round non-negative numerator / positive denominator to nearest integer, ties upward. */
    public static function roundDiv(string $num, string $den): string
    {
        $num = self::norm($num); $den = self::norm($den);
        if ($den === '0') throw new \InvalidArgumentException('Denominator must be positive.');
        [$q, $r] = self::divmod($num, $den);
        return self::bccomp(self::bcmul($r, '2'), $den) >= 0 ? self::bcadd($q, '1') : $q;
    }

    public static function parseQuantityMilli(string $qty): int
    {
        $qty = str_replace('٫', '.', trim(self::normalizeDigits($qty)));
        if (!preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $qty, $m)) {
            throw new InvoiceValidationException('تعداد باید عدد مثبت با حداکثر سه رقم اعشار باشد.');
        }
        $milli = self::norm($m[1] . str_pad($m[2] ?? '', 3, '0'));
        if ($milli === '0') throw new InvoiceValidationException('تعداد باید بیشتر از صفر باشد.');
        if (self::bccomp($milli, (string)self::MAX_QUANTITY_MILLI) > 0) {
            throw new InvoiceValidationException('تعداد از سقف مجاز بیشتر است.');
        }
        return (int)$milli;
    }

    /** Parse non-negative inventory quantities into exact thousandths for DECIMAL(14,3). */
    public static function parseStockMilli(string $value, string $label = 'موجودی'): int
    {
        $value = str_replace('٫', '.', trim(self::normalizeDigits($value)));
        if (!preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $value, $m)) {
            throw new InvoiceValidationException($label . ' باید عدد غیرمنفی با حداکثر سه رقم اعشار باشد.');
        }
        $milli = self::norm($m[1] . str_pad($m[2] ?? '', 3, '0'));
        // DECIMAL(14,3) permits at most 11 integer digits.
        if (self::bccomp($milli, '99999999999999') > 0) {
            throw new InvoiceValidationException($label . ' از محدوده مجاز بیشتر است.');
        }
        return self::toInt($milli);
    }

    public static function formatMilliDecimal(int $milli): string
    {
        if ($milli < 0) throw new \InvalidArgumentException('Negative quantity is not supported.');
        $whole = intdiv($milli, 1000);
        $fraction = $milli % 1000;
        return $fraction === 0 ? (string)$whole : $whole . '.' . rtrim(str_pad((string)$fraction, 3, '0', STR_PAD_LEFT), '0');
    }

    /** Parse a percentage such as 10, 10.5 or Persian ۱۰٫۵ into basis points. */
    public static function parseTaxRateBp(string $value): int
    {
        $value = str_replace('٫', '.', trim(self::normalizeDigits($value)));
        if (!preg_match('/^(\\d{1,3})(?:\\.(\\d{1,2}))?$/', $value, $m)) {
            throw new InvoiceValidationException('نرخ مالیات نامعتبر است.');
        }

        $whole = (int)$m[1];
        $fraction = (int)str_pad($m[2] ?? '', 2, '0');
        $basisPoints = ($whole * 100) + $fraction;

        if ($basisPoints > 10000) {
            throw new InvoiceValidationException('نرخ مالیات نمی‌تواند بیشتر از ۱۰۰ درصد باشد.');
        }

        return $basisPoints;
    }

    public static function parseAmount(mixed $value, string $label = 'مبلغ'): int
    {
        if (is_int($value)) $s = (string)$value;
        elseif (is_string($value)) {
            $s = trim(self::normalizeDigits($value));
            // Accept correctly grouped thousands separators when users paste formatted amounts.
            if (str_contains($s, ',') || str_contains($s, '٬')) {
                if (!preg_match('/^\d{1,3}(?:[,٬]\d{3})+$/u', $s)) {
                    throw new InvoiceValidationException("$label باید عدد صحیح و غیرمنفی باشد.");
                }
                $s = str_replace([',', '٬'], '', $s);
            }
        }
        else throw new InvoiceValidationException("$label نامعتبر است.");
        if (!preg_match('/^\d+$/', $s)) throw new InvoiceValidationException("$label باید عدد صحیح و غیرمنفی باشد.");
        return self::assertAmount(self::norm($s), $label);
    }

    /** Parse a per-unit price with the lower business ceiling used by catalog and invoice rows. */
    public static function parseUnitPrice(mixed $value, string $label = 'قیمت واحد'): int
    {
        $amount = self::parseAmount($value, $label);
        if ($amount > self::MAX_UNIT_PRICE) {
            throw new InvoiceValidationException("$label از سقف مجاز ۹ تریلیون تومان بیشتر است.");
        }
        return $amount;
    }

    public static function toInt(string $v): int
    {
        $v = self::norm($v);
        if (self::bccomp($v, (string)PHP_INT_MAX) > 0) throw new InvoiceValidationException('مبلغ خارج از محدوده عددی PHP است.');
        return (int)$v;
    }

    public static function assertAmount(string $v, string $what = 'مبلغ'): int
    {
        $v = self::norm($v);
        if (self::bccomp($v, (string)self::MAX_AMOUNT) > 0 || self::bccomp($v, (string)PHP_INT_MAX) > 0) {
            throw new InvoiceValidationException("$what از سقف مجاز بیشتر است.");
        }
        return (int)$v;
    }
}
