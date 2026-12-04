<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

$passed = 0;
$failed = 0;
$test = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try { $fn(); $passed++; echo "[PASS] {$name}\n"; }
    catch (Throwable $e) { $failed++; fwrite(STDERR, "[FAIL] {$name}: {$e->getMessage()}\n"); }
};
$assert = static function (bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
};
$makeCustomer = static function (string $suffix) use ($db): int {
    $name = 'Integration ' . $suffix . ' ' . bin2hex(random_bytes(4));
    $st = $db->prepare('INSERT INTO customers(name,customer_type,created_at) VALUES(?,?,NOW())');
    $st->execute([$name, 'individual']);
    return (int)$db->lastInsertId();
};
$line = static fn(bool $taxable = false): array => [[
    'description' => 'Integration test item', 'quantity' => '1', 'unit_price' => '125000',
    'line_discount' => '0', 'taxable' => $taxable, 'tax_rate_bp' => $taxable ? 1000 : 0,
]];

$test('OFF draft forcibly stores zero tax', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('OFF');
    $invoiceId = $service->createDraft($customerId, $line(true), 0, 0, 'OFF');
    $st = $db->prepare('SELECT sum_tax,grand_total FROM invoices WHERE id=?');
    $st->execute([$invoiceId]); $row = $st->fetch();
    $assert((int)$row['sum_tax'] === 0, 'OFF sum_tax must be zero');
    $assert((int)$row['grand_total'] === 125000, 'OFF total must exclude tax');
});

$test('issue and full payment settle an invoice exactly once', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('PAY');
    $invoiceId = $service->createDraft($customerId, $line(false), 0, 0, 'INV');
    $number = $service->issue($invoiceId);
    $assert($number !== '', 'issued invoice number must not be empty');
    $payment = $service->pay($invoiceId, 125000, 'bank_transfer', 'IT-' . bin2hex(random_bytes(3)), 'integration-pay-' . bin2hex(random_bytes(8)));
    $assert($payment['allocated'] === 125000, 'payment must allocate the full invoice amount');
    $status = $service->status($invoiceId);
    $assert($status['status'] === 'paid' && $status['remaining'] === 0, 'invoice must be paid');
});

$test('duplicate idempotency key is rejected without duplicate payment', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('IDEMP');
    $invoiceId = $service->createDraft($customerId, $line(false), 0, 0, 'INV');
    $service->issue($invoiceId);
    $key = 'integration-idem-' . bin2hex(random_bytes(6));
    $service->pay($invoiceId, 50000, 'cash', null, $key);
    $rejected = false;
    try { $service->pay($invoiceId, 50000, 'cash', null, $key); }
    catch (Invoice\InvoiceValidationException) { $rejected = true; }
    $assert($rejected, 'duplicate idempotency key must be rejected');
    $st = $db->prepare('SELECT COUNT(*) FROM payments WHERE idempotency_key=?');
    $st->execute([$key]);
    $assert((int)$st->fetchColumn() === 1, 'only one payment row may exist');
});

$test('inactive customer can complete historical invoice payment', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('INACTIVE');
    $invoiceId = $service->createDraft($customerId, $line(false), 0, 0, 'INV');
    $service->issue($invoiceId);
    $db->prepare('UPDATE customers SET is_active=0 WHERE id=?')->execute([$customerId]);
    $payment = $service->pay($invoiceId, 125000, 'cash', null, 'integration-inactive-' . bin2hex(random_bytes(6)));
    $assert($payment['allocated'] === 125000, 'historical payment must remain available for inactive customer');
});


$test('invoice cancellation is idempotent and settles exactly once', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('CANCEL-IDEM');
    $invoiceId = $service->createDraft($customerId, $line(false), 0, 0, 'INV');
    $service->issue($invoiceId);
    $service->pay($invoiceId, 50000, 'cash', null, 'integration-cancel-pay-' . bin2hex(random_bytes(5)));
    $stPayment = $db->prepare('SELECT id FROM payments WHERE invoice_id=? ORDER BY id DESC LIMIT 1'); $stPayment->execute([$invoiceId]); $paymentId = (int)$stPayment->fetchColumn();
    $key = 'integration-cancel-' . bin2hex(random_bytes(6));
    $service->cancel($invoiceId, 'integration cancellation', [$paymentId => ['refund' => 50000, 'credit' => 0, 'method' => 'bank_transfer']], $key);
    $duplicateRejected = false;
    try {
        $service->cancel($invoiceId, 'integration cancellation', [$paymentId => ['refund' => 50000, 'credit' => 0, 'method' => 'bank_transfer']], $key);
    } catch (Invoice\InvoiceValidationException) { $duplicateRejected = true; }
    $assert($duplicateRejected, 'duplicate cancellation key must be rejected');
    $st = $db->prepare("SELECT COUNT(*) FROM refunds WHERE payment_id=? AND reason=?");
    $st->execute([$paymentId, 'integration cancellation']);
    $assert((int)$st->fetchColumn() === 1, 'exactly one refund row must exist');
    $st = $db->prepare("SELECT state FROM invoices WHERE id=?");
    $st->execute([$invoiceId]);
    $assert($st->fetchColumn() === 'cancelled', 'invoice must be cancelled');
});

$test('failed cancellation rolls back request key and settlement writes', static function () use ($db, $service, $makeCustomer, $line, $assert): void {
    $customerId = $makeCustomer('CANCEL-ROLLBACK');
    $invoiceId = $service->createDraft($customerId, $line(false), 0, 0, 'INV');
    $service->issue($invoiceId);
    $service->pay($invoiceId, 50000, 'cash', null, 'integration-cancel-rollback-pay-' . bin2hex(random_bytes(4)));
    $stPayment = $db->prepare('SELECT id FROM payments WHERE invoice_id=? ORDER BY id DESC LIMIT 1'); $stPayment->execute([$invoiceId]); $paymentId = (int)$stPayment->fetchColumn();
    $key = 'integration-cancel-rollback-' . bin2hex(random_bytes(5));
    $rejected = false;
    try {
        $service->cancel($invoiceId, 'invalid settlement', [$paymentId => ['refund' => 40000, 'credit' => 0, 'method' => 'bank_transfer']], $key);
    } catch (Invoice\InvoiceValidationException) { $rejected = true; }
    $assert($rejected, 'invalid settlement must fail');
    $st = $db->prepare('SELECT state FROM invoices WHERE id=?'); $st->execute([$invoiceId]);
    $assert($st->fetchColumn() === 'issued', 'invoice state must remain issued after rollback');
    $st = $db->prepare('SELECT COUNT(*) FROM financial_requests WHERE idempotency_key=?'); $st->execute([$key]);
    $assert((int)$st->fetchColumn() === 0, 'failed transaction must not retain its idempotency key');
    $st = $db->prepare('SELECT COUNT(*) FROM refunds WHERE payment_id=?'); $st->execute([$paymentId]);
    $assert((int)$st->fetchColumn() === 0, 'failed transaction must not retain refund rows');
});

echo "\nIntegration tests: {$passed} passed, {$failed} failed\n";
exit($failed === 0 ? 0 : 1);
