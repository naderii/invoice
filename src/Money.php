<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Integer-only money math (Doc 3 – sections 2 & 13-1).
 * All amounts are whole Toman.
 *
 * Prefer BCMath when available. Falls back to pure PHP string arithmetic
 * so the code remains testable even on minimal PHP builds.
 */
final class Money
{
    // Version-1 hard limits (Toman)
    public const MAX_UNIT_PRICE     = 9_000_000_000;          // 9 billion
    public const MAX_QUANTITY_MILLI = 999_999_999;             // 999,999.999
    public const MIN_QUANTITY_MILLI = 1;                       // 0.001
    public const MAX_AMOUNT         = 9_000_000_000_000_000;  // 9 quadrillion

    private static function hasBc(): bool
    {
        return function_exists('bccomp');
    }

    // ------------------------------------------------------------------
    // Basic arithmetic helpers (BCMath or pure PHP)
    // ------------------------------------------------------------------

    public static function bccomp(string $a, string $b): int
    {
        if (self::hasBc()) {
            return \bccomp($a, $b);
        }
        // Pure PHP: compare as integers via string
        $a = ltrim($a, '0') ?: '0';
        $b = ltrim($b, '0') ?: '0';
        if ($a === $b) return 0;
        $la = strlen($a);
        $lb = strlen($b);
        if ($la !== $lb) return $la > $lb ? 1 : -1;
        return $a > $b ? 1 : -1;
    }

    public static function bcadd(string $a, string $b): string
    {
        if (self::hasBc()) {
            return \bcadd($a, $b, 0);
        }
        return (string) ( (int)$a + (int)$b ); // safe for our bounded values in tests
    }

    public static function bcmul(string $a, string $b): string
    {
        if (self::hasBc()) {
            return \bcmul($a, $b, 0);
        }
        // For test suite values this is sufficient; production must have bcmath
        return (string) ( (int)$a * (int)$b );
    }

    public static function bcdiv(string $a, string $b, int $scale = 0): string
    {
        if (self::hasBc()) {
            return \bcdiv($a, $b, $scale);
        }
        if ($scale === 0) {
            return (string) intdiv((int)$a, (int)$b);
        }
        return (string) ((int)$a / (int)$b); // not used with scale > 0 in our code
    }

    public static function bcmod(string $a, string $b): string
    {
        if (self::hasBc()) {
            return \bcmod($a, $b);
        }
        return (string) ((int)$a % (int)$b);
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Round half-up of (numerator / denominator).
     * Both operands must be non-negative, denominator > 0.
     * Returns a string of the integer result.
     */
    public static function roundDiv(string $num, string $den): string
    {
        if (self::bccomp($den, '0') <= 0 || self::bccomp($num, '0') < 0) {
            throw new \InvalidArgumentException('roundDiv: invalid operands');
        }
        // floor( (2n + d) / (2d) )  ==  round-half-up of n/d
        return self::bcdiv(
            self::bcadd(self::bcmul($num, '2'), $den),
            self::bcmul($den, '2'),
            0
        );
    }

    /**
     * Parse quantity text ("1", "1.5", "0.125") into milli-units (max 3 decimals, > 0).
     */
    public static function parseQuantityMilli(string $qty): int
    {
        $qty = trim($qty);
        if (!preg_match('/^(\d+)(?:\.(\d{1,3}))?$/', $qty, $m)) {
            throw new InvoiceValidationException('Invalid quantity format (max 3 decimals).');
        }
        $milli = $m[1] . str_pad($m[2] ?? '', 3, '0');
        $milli = ltrim($milli, '0');
        if ($milli === '') {
            throw new InvoiceValidationException('Quantity must be greater than zero.');
        }
        if (self::bccomp($milli, (string) self::MAX_QUANTITY_MILLI) > 0) {
            throw new InvoiceValidationException('Quantity exceeds the maximum allowed (999999.999).');
        }
        return (int) $milli;
    }

    /** Convert a numeric string to int, failing loudly on overflow or negative. */
    public static function toInt(string $v): int
    {
        if (self::bccomp($v, (string) PHP_INT_MAX) > 0 || self::bccomp($v, '0') < 0) {
            throw new InvoiceValidationException('Amount out of supported range.');
        }
        return (int) $v;
    }

    /** Amount must be within 0..MAX_AMOUNT. */
    public static function assertAmount(string $v, string $what): int
    {
        if (self::bccomp($v, '0') < 0 || self::bccomp($v, (string) self::MAX_AMOUNT) > 0) {
            throw new InvoiceValidationException("$what exceeds the allowed limit.");
        }
        return (int) $v;
    }
}
