<?php
declare(strict_types=1);

namespace Invoice;

use PDO;

/**
 * Transactional business flows (Doc 3 + locked decisions).
 * All money-moving operations run inside a single database transaction.
 */
final class InvoiceService
{
    public function __construct(private PDO $db) {}

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function tx(callable $fn): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $fn();
            $this->db->commit();
            return $result;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    private function now(): string
    {
        return (new \DateTimeImmutable('now', new \DateTimeZone('Asia/Tehran')))
            ->format('Y-m-d H:i:s');
    }

    private function audit(string $action, string $entity, int $entityId, array $detail = []): void
    {
        $this->db->prepare(
            'INSERT INTO audit_logs (action, entity, entity_id, detail, created_at)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$action, $entity, $entityId, json_encode($detail, JSON_UNESCAPED_UNICODE), $this->now()]);
    }

    private function lockInvoice(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM invoices WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvoiceValidationException('Invoice not found.');
        }
        return $row;
    }

    private function sum(string $sql, array $params): int
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** Net payments allocated to this invoice (payments − refunds). */
    private function paidOnInvoice(int $invoiceId): int
    {
        return $this->sum(
            "SELECT COALESCE(SUM(CASE WHEN kind = 'payment' THEN amount ELSE -amount END), 0)
             FROM payments WHERE invoice_id = ?",
            [$invoiceId]
        );
    }

    /** Credit already applied to this invoice. */
    private function creditUsedOnInvoice(int $invoiceId): int
    {
        return -$this->sum(
            "SELECT COALESCE(SUM(amount), 0)
             FROM credit_ledger
             WHERE invoice_id = ? AND reason = 'apply_to_invoice'",
            [$invoiceId]
        );
    }

    public function creditBalance(int $customerId): int
    {
        return $this->sum(
            'SELECT COALESCE(SUM(amount), 0) FROM credit_ledger WHERE customer_id = ?',
            [$customerId]
        );
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Create a draft invoice. No number is assigned yet.
     */
    public function createDraft(
        int $customerId,
        array $lines,
        int $globalDiscount = 0,
        int $extraCost = 0,
        string $type = 'INV',
        ?string $notes = null
    ): int {
        $calc = (new InvoiceCalculator())->calculate($lines, $globalDiscount, $extraCost);

        return $this->tx(function () use ($customerId, $lines, $calc, $type, $notes) {
            $t = $calc['totals'];

            $this->db->prepare(
                'INSERT INTO invoices
                 (doc_type, customer_id, global_discount, extra_cost,
                  sum_net, sum_after_discount, sum_tax, grand_total,
                  notes, created_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $type,
                $customerId,
                $t['global_discount'],
                $t['extra_cost'],
                $t['sum_net'],
                $t['sum_after_discount'],
                $t['sum_tax'],
                $t['grand_total'],
                $notes,
                $this->now(),
            ]);

            $id = (int) $this->db->lastInsertId();

            $ins = $this->db->prepare(
                'INSERT INTO invoice_items
                 (invoice_id, sort_order, description, quantity_milli, unit_price,
                  gross, line_discount, net, global_discount_share,
                  final, taxable, tax_rate_bp, tax, total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($calc['lines'] as $i => $r) {
                $ins->execute([
                    $id,
                    $i,
                    (string) ($lines[$i]['description'] ?? ''),
                    $r['quantity_milli'],
                    $r['unit_price'],
                    $r['gross'],
                    $r['line_discount'],
                    $r['net'],
                    $r['global_discount_share'],
                    $r['final'],
                    $r['taxable'] ? 1 : 0,
                    $r['tax_rate_bp'],
                    $r['tax'],
                    $r['total'],
                ]);
            }

            $this->audit('create_draft', 'invoice', $id);
            return $id;
        });
    }

    /**
     * Issue a draft → allocates a permanent number under row lock.
     */
    public function issue(int $id): string
    {
        return $this->tx(function () use ($id) {
            $inv = $this->lockInvoice($id);

            if ($inv['state'] !== 'draft') {
                throw new InvoiceValidationException('Only drafts can be issued.');
            }

            $year = DocumentNumber::jalaliYear();

            // Ensure sequence row exists
            $this->db->prepare(
                'INSERT IGNORE INTO invoice_sequences (doc_type, jalali_year, last_seq)
                 VALUES (?, ?, 0)'
            )->execute([$inv['doc_type'], $year]);

            // Lock and increment
            $stmt = $this->db->prepare(
                'SELECT last_seq FROM invoice_sequences
                 WHERE doc_type = ? AND jalali_year = ? FOR UPDATE'
            );
            $stmt->execute([$inv['doc_type'], $year]);
            $seq = (int) $stmt->fetchColumn() + 1;

            $this->db->prepare(
                'UPDATE invoice_sequences SET last_seq = ?
                 WHERE doc_type = ? AND jalali_year = ?'
            )->execute([$seq, $inv['doc_type'], $year]);

            $number = DocumentNumber::format($inv['doc_type'], $year, $seq);

            $this->db->prepare(
                "UPDATE invoices
                 SET state = 'issued', number = ?, issued_at = ?
                 WHERE id = ?"
            )->execute([$number, $this->now(), $id]);

            $this->audit('issue', 'invoice', $id, ['number' => $number]);
            return $number;
        });
    }

    /**
     * Record a payment against an issued invoice.
     * Any excess automatically becomes customer credit.
     *
     * @return array{allocated: int, credit_added: int}
     */
    public function pay(int $id, int $amount): array
    {
        if ($amount <= 0) {
            throw new InvoiceValidationException('Amount must be positive.');
        }

        return $this->tx(function () use ($id, $amount) {
            $inv = $this->lockInvoice($id);

            if ($inv['state'] !== 'issued' || $inv['doc_type'] !== 'INV') {
                throw new InvoiceValidationException('Payments are only allowed on issued INV invoices.');
            }

            $remaining = PaymentStatus::remaining(
                (int) $inv['grand_total'],
                $this->paidOnInvoice($id),
                $this->creditUsedOnInvoice($id)
            );

            $allocated = min($remaining, $amount);
            $excess    = $amount - $allocated;

            // Always record the full received amount as a payment
            $this->db->prepare(
                "INSERT INTO payments (customer_id, invoice_id, amount, kind, created_at)
                 VALUES (?, ?, ?, 'payment', ?)"
            )->execute([$inv['customer_id'], $id, $amount, $this->now()]);

            $paymentId = (int) $this->db->lastInsertId();

            // If there is excess, move it to customer credit
            if ($excess > 0) {
                $this->db->prepare(
                    "INSERT INTO credit_ledger
                     (customer_id, amount, reason, invoice_id, payment_id, created_at)
                     VALUES (?, ?, 'overpayment', ?, ?, ?)"
                )->execute([$inv['customer_id'], $excess, $id, $paymentId, $this->now()]);
            }

            $this->audit('pay', 'invoice', $id, [
                'amount'       => $amount,
                'allocated'    => $allocated,
                'credit_added' => $excess,
            ]);

            return [
                'allocated'    => $allocated,
                'credit_added' => $excess,
            ];
        });
    }

    /**
     * Manually apply existing customer credit to an invoice.
     */
    public function applyCredit(int $id, int $amount): void
    {
        if ($amount <= 0) {
            throw new InvoiceValidationException('Amount must be positive.');
        }

        $this->tx(function () use ($id, $amount) {
            $inv = $this->lockInvoice($id);

            if ($inv['state'] !== 'issued' || $inv['doc_type'] !== 'INV') {
                throw new InvoiceValidationException('Invoice is not payable.');
            }

            $remaining = PaymentStatus::remaining(
                (int) $inv['grand_total'],
                $this->paidOnInvoice($id),
                $this->creditUsedOnInvoice($id)
            );

            if ($amount > $remaining) {
                throw new InvoiceValidationException('Credit exceeds remaining balance.');
            }

            // Lock customer row to prevent concurrent credit use
            $this->db->prepare('SELECT id FROM customers WHERE id = ? FOR UPDATE')
                ->execute([$inv['customer_id']]);

            if ($amount > $this->creditBalance((int) $inv['customer_id'])) {
                throw new InvoiceValidationException('Insufficient credit.');
            }

            $this->db->prepare(
                "INSERT INTO credit_ledger
                 (customer_id, amount, reason, invoice_id, created_at)
                 VALUES (?, ?, 'apply_to_invoice', ?, ?)"
            )->execute([$inv['customer_id'], -$amount, $id, $this->now()]);

            $this->audit('apply_credit', 'invoice', $id, ['amount' => $amount]);
        });
    }

    /**
     * Cancel an issued invoice.
     *
     * Rules (locked decision):
     * - All previously received payments must be converted to customer credit.
     * - Credit already applied to this invoice is returned to the customer.
     * - After cancellation the invoice has zero financial impact.
     * - Real cash refund is a separate explicit operation (refundCredit).
     */
    public function cancel(int $id, string $reason = ''): void
    {
        $this->tx(function () use ($id, $reason) {
            $inv = $this->lockInvoice($id);

            if ($inv['state'] !== 'issued') {
                throw new InvoiceValidationException('Only issued invoices can be cancelled.');
            }

            $paid = $this->paidOnInvoice($id);
            $used = $this->creditUsedOnInvoice($id);

            // Return any credit that was applied to this invoice
            if ($used > 0) {
                $this->db->prepare(
                    "INSERT INTO credit_ledger
                     (customer_id, amount, reason, invoice_id, created_at)
                     VALUES (?, ?, 'cancel_return_credit', ?, ?)"
                )->execute([$inv['customer_id'], $used, $id, $this->now()]);
            }

            // Convert all net payments on this invoice into customer credit
            if ($paid > 0) {
                $this->db->prepare(
                    "INSERT INTO credit_ledger
                     (customer_id, amount, reason, invoice_id, created_at)
                     VALUES (?, ?, 'cancel_to_credit', ?, ?)"
                )->execute([$inv['customer_id'], $paid, $id, $this->now()]);
            }

            $this->db->prepare(
                "UPDATE invoices
                 SET state = 'cancelled', cancelled_at = ?, cancellation_reason = ?
                 WHERE id = ?"
            )->execute([$this->now(), $reason, $id]);

            $this->audit('cancel', 'invoice', $id, [
                'paid_to_credit'   => $paid,
                'credit_returned'  => $used,
                'reason'           => $reason,
            ]);
        });
    }

    /**
     * Real cash refund from customer credit balance.
     * Only Admin should call this.
     */
    public function refundCredit(int $customerId, int $amount): void
    {
        if ($amount <= 0) {
            throw new InvoiceValidationException('Amount must be positive.');
        }

        $this->tx(function () use ($customerId, $amount) {
            $this->db->prepare('SELECT id FROM customers WHERE id = ? FOR UPDATE')
                ->execute([$customerId]);

            if ($amount > $this->creditBalance($customerId)) {
                throw new InvoiceValidationException('Refund exceeds available credit.');
            }

            $this->db->prepare(
                "INSERT INTO credit_ledger
                 (customer_id, amount, reason, created_at)
                 VALUES (?, ?, 'refund', ?)"
            )->execute([$customerId, -$amount, $this->now()]);

            $this->audit('refund', 'customer', $customerId, ['amount' => $amount]);
        });
    }

    /**
     * Current payment status of an invoice.
     */
    public function status(int $id): array
    {
        $inv = $this->lockInvoice($id); // still locks to be consistent
        $paid = $this->paidOnInvoice($id);
        $used = $this->creditUsedOnInvoice($id);

        return [
            'remaining' => PaymentStatus::remaining((int) $inv['grand_total'], $paid, $used),
            'status'    => PaymentStatus::status((int) $inv['grand_total'], $paid, $used),
            'paid'      => $paid,
            'credit_used' => $used,
        ];
    }
}
