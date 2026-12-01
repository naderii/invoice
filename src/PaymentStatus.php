<?php
declare(strict_types=1);

namespace Invoice;

/**
 * Payment status derived from remaining balance (Doc 3 section 5).
 */
final class PaymentStatus
{
    public const UNPAID  = 'unpaid';
    public const PARTIAL = 'partial';
    public const PAID    = 'paid';

    public static function remaining(int $total, int $allocatedPayments, int $creditUsed): int
    {
        $rem = $total - $allocatedPayments - $creditUsed;
        if ($rem < 0) {
            throw new InvoiceValidationException('Invoice remaining balance cannot be negative.');
        }
        return $rem;
    }

    public static function status(int $total, int $allocatedPayments, int $creditUsed): string
    {
        $rem = self::remaining($total, $allocatedPayments, $creditUsed);
        if ($rem === 0) {
            return self::PAID; // also covers zero-total invoices
        }
        return ($allocatedPayments + $creditUsed) > 0 ? self::PARTIAL : self::UNPAID;
    }
}
