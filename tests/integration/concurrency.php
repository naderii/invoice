<?php
declare(strict_types=1);

/**
 * Multi-process MySQL/MariaDB concurrency checks.
 * Run only against the disposable database configured for integration tests.
 */
require __DIR__ . '/bootstrap.php';

if (!function_exists('pcntl_fork') || !function_exists('stream_socket_pair')) {
    fwrite(STDERR, "The pcntl and sockets extensions are required for concurrency tests.\n");
    exit(2);
}

$makeCustomer = static function (string $suffix) use ($db): int {
    $st = $db->prepare('INSERT INTO customers(name,customer_type,created_at) VALUES(?,?,NOW())');
    $st->execute(['Concurrency ' . $suffix . ' ' . bin2hex(random_bytes(4)), 'individual']);
    return (int)$db->lastInsertId();
};
$makeIssuedInvoice = static function (int $customerId) use ($service): int {
    $id = $service->createDraft($customerId, [[
        'description' => 'Concurrency test item', 'quantity' => '1', 'unit_price' => '125000',
        'line_discount' => '0', 'taxable' => false, 'tax_rate_bp' => 0,
    ]], 0, 0, 'INV');
    $service->issue($id);
    return $id;
};

/** @return array{success:int,rejected:int} */
$race = static function (array $jobs) use ($dsn, $user, $password): array {
    $children = [];
    foreach ($jobs as $job) {
        $pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        if ($pair === false) throw new RuntimeException('Unable to create process barrier.');
        $pid = pcntl_fork();
        if ($pid === -1) throw new RuntimeException('Unable to fork concurrency worker.');
        if ($pid === 0) {
            fclose($pair[0]);
            fread($pair[1], 1); // Release all workers together.
            fclose($pair[1]);
            try {
                $workerDb = new PDO($dsn, $user, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false,
                ]);
                $worker = new Invoice\InvoiceService($workerDb, null, ['company_name' => 'Concurrency Test']);
                if ($job['action'] === 'pay') {
                    $worker->pay($job['invoice_id'], $job['amount'], 'cash', null, $job['key']);
                } elseif ($job['action'] === 'apply_credit') {
                    $worker->applyCredit($job['invoice_id'], $job['amount'], $job['key']);
                } else {
                    throw new RuntimeException('Unknown concurrency job.');
                }
                exit(0);
            } catch (Invoice\InvoiceValidationException $e) {
                exit(10);
            } catch (Throwable $e) {
                fwrite(STDERR, '[worker] ' . $e::class . ': ' . $e->getMessage() . "\n");
                exit(20);
            }
        }
        fclose($pair[1]);
        $children[] = ['pid' => $pid, 'gate' => $pair[0]];
    }

    foreach ($children as $child) {
        fwrite($child['gate'], 'G');
        fclose($child['gate']);
    }

    $success = 0;
    $rejected = 0;
    foreach ($children as $child) {
        pcntl_waitpid($child['pid'], $status);
        if (!pcntl_wifexited($status)) throw new RuntimeException('A concurrency worker terminated abnormally.');
        $code = pcntl_wexitstatus($status);
        if ($code === 0) $success++;
        elseif ($code === 10) $rejected++;
        else throw new RuntimeException('Concurrency worker failed with exit code ' . $code . '.');
    }
    return ['success' => $success, 'rejected' => $rejected];
};

$checks = 0;

// Same request key from two independent connections must create one payment only.
$customerId = $makeCustomer('DUPLICATE-PAYMENT');
$invoiceId = $makeIssuedInvoice($customerId);
$key = 'race-pay-' . bin2hex(random_bytes(8));
$result = $race([
    ['action' => 'pay', 'invoice_id' => $invoiceId, 'amount' => 50000, 'key' => $key],
    ['action' => 'pay', 'invoice_id' => $invoiceId, 'amount' => 50000, 'key' => $key],
]);
if ($result !== ['success' => 1, 'rejected' => 1]) throw new RuntimeException('Duplicate-payment race did not produce exactly one success and one rejection.');
$st = $db->prepare('SELECT COUNT(*) FROM payments WHERE idempotency_key=?');
$st->execute([$key]);
if ((int)$st->fetchColumn() !== 1) throw new RuntimeException('Duplicate-payment race created more than one payment.');
$checks++;
echo "[PASS] Concurrent duplicate payment is recorded exactly once\n";

// Different invoices of the same customer must serialize credit consumption on the customer row.
$customerId = $makeCustomer('CREDIT-CONTENTION');
$invoiceA = $makeIssuedInvoice($customerId);
$invoiceB = $makeIssuedInvoice($customerId);
$db->prepare("INSERT INTO credit_ledger (customer_id,amount,reason,created_at) VALUES (?,125000,'manual_credit',NOW())")
    ->execute([$customerId]);
$result = $race([
    ['action' => 'apply_credit', 'invoice_id' => $invoiceA, 'amount' => 100000, 'key' => 'race-credit-a-' . bin2hex(random_bytes(5))],
    ['action' => 'apply_credit', 'invoice_id' => $invoiceB, 'amount' => 100000, 'key' => 'race-credit-b-' . bin2hex(random_bytes(5))],
]);
if ($result !== ['success' => 1, 'rejected' => 1]) throw new RuntimeException('Credit-contention race did not serialize to one success and one rejection.');
$st = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM credit_ledger WHERE customer_id=?');
$st->execute([$customerId]);
if ((int)$st->fetchColumn() !== 25000) throw new RuntimeException('Credit-contention race overspent the customer credit balance.');
$st = $db->prepare('SELECT COALESCE(SUM(amount),0) FROM credit_allocations WHERE invoice_id IN (?,?)');
$st->execute([$invoiceA, $invoiceB]);
if ((int)$st->fetchColumn() !== 100000) throw new RuntimeException('Credit-contention race created an unexpected allocation total.');
$checks++;
echo "[PASS] Concurrent credit consumption cannot overspend customer balance\n";

echo "\nConcurrency checks: {$checks} passed\n";
