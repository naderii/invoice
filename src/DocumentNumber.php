<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Document numbering: INV-1405-000001 / PRO-1405-000001 / OFF-1405-000001
 * Jalali year is calculated in Asia/Tehran timezone.
 */
final class DocumentNumber
{
    public static function format(string $type, int $jalaliYear, int $sequence): string
    {
        if (!in_array($type, ['INV', 'PRO', 'OFF'], true)) {
            throw new \InvalidArgumentException('Unknown document type.');
        }
        if ($jalaliYear < 1300 || $jalaliYear > 1999 || $sequence < 1 || $sequence > 999999) {
            throw new \InvalidArgumentException('Year or sequence out of range.');
        }
        return sprintf('%s-%04d-%06d', $type, $jalaliYear, $sequence);
    }

    /**
     * Jalali year of a given date (Asia/Tehran).
     * Uses a well-tested arithmetic conversion (no external library).
     */
    public static function jalaliYear(?\DateTimeInterface $d = null): int
    {
        $d = $d
            ? \DateTimeImmutable::createFromInterface($d)
            : new \DateTimeImmutable('now');
        $d = $d->setTimezone(new \DateTimeZone('Asia/Tehran'));

        $gy = (int) $d->format('Y');
        $gm = (int) $d->format('n');
        $gd = (int) $d->format('j');

        $gdm = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];
        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4)
              - intdiv($gy2 + 99, 100) + intdiv($gy2 + 399, 400)
              + $gd + $gdm[$gm - 1];

        $jy = -1595 + 33 * intdiv($days, 12053);
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;
        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
        }
        return $jy;
    }
}
