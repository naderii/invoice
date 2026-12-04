<?php
declare(strict_types=1);

/** Integration tests may connect only to an explicitly named disposable test database. */
$dsn = trim((string)getenv('INVOICE_TEST_DB_DSN'));
$user = (string)getenv('INVOICE_TEST_DB_USER');
$password = (string)getenv('INVOICE_TEST_DB_PASSWORD');
if ($dsn === '') {
    fwrite(STDERR, "INVOICE_TEST_DB_DSN is required. See tests/integration/README.md\n");
    exit(2);
}
if (!preg_match('/\Amysql:.*(?:^|;)dbname=([A-Za-z0-9_]+)(?:;|$)/i', $dsn, $match)) {
    fwrite(STDERR, "Only a MySQL/MariaDB DSN with an explicit dbname is supported.\n");
    exit(2);
}
$dbName = strtolower($match[1]);
if (!preg_match('/(?:^|_)test(?:_|$)/', $dbName)) {
    fwrite(STDERR, "Refusing to run: database name must contain a separate 'test' segment (for example invoice_test).\n");
    exit(2);
}
if (!in_array('mysql', PDO::getAvailableDrivers(), true)) {
    fwrite(STDERR, "The pdo_mysql extension is required for integration tests.\n");
    exit(2);
}
if (getenv('INVOICE_TEST_ALLOW_WRITE') !== '1') {
    fwrite(STDERR, "Refusing to write: set INVOICE_TEST_ALLOW_WRITE=1 only for a disposable test database.\n");
    exit(2);
}

try {
    $db = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "Database connection failed: {$e->getMessage()}\n");
    exit(2);
}

$requiredTables = [
    'customers','invoices','invoice_items','invoice_sequences','payments',
    'payment_allocations','credit_ledger','credit_allocations','refunds',
    'financial_requests','audit_logs',
];
$st = $db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
foreach ($requiredTables as $table) {
    $st->execute([$table]);
    if ((int)$st->fetchColumn() !== 1) {
        fwrite(STDERR, "Missing table '{$table}'. Import sql/schema.sql into the isolated test database first.\n");
        exit(2);
    }
}

$root = dirname(__DIR__, 2);
foreach (['InvoiceValidationException','Money','InvoiceCalculator','PaymentStatus','DocumentNumber','InvoiceService'] as $class) {
    require_once $root . '/src/' . $class . '.php';
}
$service = new Invoice\InvoiceService($db, null, ['company_name' => 'Integration Test']);
