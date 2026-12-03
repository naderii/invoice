<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Display helpers for Persian output (digits and amount in words).
 * Display only: no financial calculation lives here.
 */
final class PersianText
{
    private const DIGITS = ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹'];

    public static function digits(string|int|float|null $value): string
    {
        return strtr((string)$value, self::DIGITS);
    }

    /** Integer amount to Persian words, e.g. 1250 -> «هزار و دویست و پنجاه». Supports up to 9e15. */
    public static function words(int|string $amount): string
    {
        $s = ltrim(preg_replace('/\D/', '', (string)$amount) ?? '', '0');
        if ($s === '') return 'صفر';
        if (strlen($s) > 18) return '';

        $ones = ['', 'یک', 'دو', 'سه', 'چهار', 'پنج', 'شش', 'هفت', 'هشت', 'نه', 'ده', 'یازده', 'دوازده', 'سیزده', 'چهارده', 'پانزده', 'شانزده', 'هفده', 'هجده', 'نوزده'];
        $tens = ['', '', 'بیست', 'سی', 'چهل', 'پنجاه', 'شصت', 'هفتاد', 'هشتاد', 'نود'];
        $hund = ['', 'صد', 'دویست', 'سیصد', 'چهارصد', 'پانصد', 'ششصد', 'هفتصد', 'هشتصد', 'نهصد'];
        $scale = ['', 'هزار', 'میلیون', 'میلیارد', 'هزار میلیارد', 'میلیون میلیارد'];

        $three = static function (int $n) use ($ones, $tens, $hund): string {
            $parts = [];
            if ($n >= 100) { $parts[] = $hund[intdiv($n, 100)]; $n %= 100; }
            if ($n >= 20) {
                $parts[] = $tens[intdiv($n, 10)];
                if ($n % 10) $parts[] = $ones[$n % 10];
            } elseif ($n > 0) {
                $parts[] = $ones[$n];
            }
            return implode(' و ', $parts);
        };

        $groups = [];
        for ($i = strlen($s); $i > 0; $i -= 3) {
            $groups[] = (int)substr($s, max(0, $i - 3), min(3, $i));
        }
        $out = [];
        foreach ($groups as $idx => $g) {
            if ($g === 0) continue;
            $text = $three($g);
            if ($idx === 1 && $g === 1) $text = ''; // «هزار» rather than «یک هزار»
            $label = $scale[$idx] ?? '';
            $out[] = trim($text . ($label !== '' ? ' ' . $label : ''));
        }
        return implode(' و ', array_reverse($out));
    }
}
