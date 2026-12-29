<?php
declare(strict_types=1);

$root = dirname(__DIR__);
foreach (['InvoiceValidationException','Money','InvoiceCalculator','PaymentStatus','DocumentNumber','PersianText'] as $class) {
    require_once $root . '/src/' . $class . '.php';
}
require_once $root . '/src/ReadModel/Pagination.php';
require_once $root . '/src/ReadModel/Queries/CustomerPageQueries.php';
require_once $root . '/src/ReadModel/Queries/CatalogPageQueries.php';
require_once $root . '/src/ReadModel/Queries/DashboardPageQueries.php';
require_once $root . '/src/ReadModel/Queries/ReportPageQueries.php';
require_once $root . '/src/ReadModel/Queries/InvoicePageQueries.php';
require_once $root . '/src/ReadModel/PageDataLoader.php';
require_once $root . '/src/Http/PageController.php';
require_once $root . '/src/Http/InvoiceReportCsvExporter.php';

use Invoice\DocumentNumber;
use Invoice\InvoiceCalculator;
use Invoice\InvoiceValidationException;
use Invoice\Money;
use Invoice\PaymentStatus;


$failed = 0;
$test = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        $failed++;
        fwrite(STDERR, "[FAIL] {$name}: {$e->getMessage()}\n");
    }
};
$test('Seller profile navigation remains visible without a dedicated permission', static function (): void {
    $app = file_get_contents(dirname(__DIR__) . '/public/app.php');
    if (!str_contains($app, 'empty($navIt[4]) || $can(...$navIt[4])')) {
        throw new RuntimeException('Navigation must show entries intentionally configured without a permission list.');
    }
});
$assertSame = static function (mixed $expected, mixed $actual, string $message = ''): void {
    if ($expected !== $actual) {
        throw new RuntimeException(($message !== '' ? $message . ': ' : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
};
$assertThrows = static function (callable $fn, string $class = InvoiceValidationException::class): void {
    try { $fn(); } catch (Throwable $e) { if ($e instanceof $class) return; throw $e; }
    throw new RuntimeException('Expected exception ' . $class);
};

$test('Persian and Arabic digit normalization', static function () use ($assertSame): void {
    $assertSame(123456, Money::parseAmount('۱۲۳۴۵۶'));
    $assertSame(987, Money::parseAmount('٩٨٧'));
});
$test('Large Toman amounts and grouped input are accepted within BIGINT-safe ceiling', static function () use ($assertSame, $assertThrows): void {
    $assertSame(3500000000000, Money::parseAmount('۳٬۵۰۰٬۰۰۰٬۰۰۰٬۰۰۰'));
    $assertSame(3500000000000, Money::parseUnitPrice('3,500,000,000,000'));
    $assertThrows(static fn() => Money::parseUnitPrice('9000000000001')); 
    $assertSame(Money::MAX_AMOUNT, Money::parseAmount((string)Money::MAX_AMOUNT));
    $assertThrows(static fn() => Money::parseAmount('12,34,567'));
    $assertThrows(static fn() => Money::parseAmount('9000000000000001'));
});
$test('Unit price accepts multi-billion and trillion Toman values', static function () use ($assertSame, $assertThrows): void {
    $result = (new InvoiceCalculator())->calculate([['description'=>'سرور سازمانی','quantity'=>'1','unit_price'=>'3500000000']]);
    $assertSame(3500000000, $result['totals']['grand_total']);
    $result = (new InvoiceCalculator())->calculate([['description'=>'زیرساخت دیتاسنتر','quantity'=>'1','unit_price'=>'3500000000000']]);
    $assertSame(3500000000000, $result['totals']['grand_total']);
    $assertThrows(static fn() => (new InvoiceCalculator())->calculate([['description'=>'بیش از سقف','quantity'=>'1','unit_price'=>'9000000000001']]));
    $result = (new InvoiceCalculator())->calculate([['description'=>'حداکثر قیمت واحد','quantity'=>'1','unit_price'=>'9000000000000']]);
    $assertSame(9000000000000, $result['totals']['grand_total']);
});
$test('Persian amount words cover large prices', static function () use ($assertSame): void {
    $assertSame('سه میلیارد و پانصد میلیون', \Invoice\PersianText::words('3500000000'));
    $assertSame('صفر', \Invoice\PersianText::words('0'));
});
$test('Quantity parsing to milli-units', static function () use ($assertSame): void {
    $assertSame(1250, Money::parseQuantityMilli('۱٫۲۵'));
    $assertSame(2000, Money::parseQuantityMilli('2'));
});
$test('Exact multiplication and division', static function () use ($assertSame): void {
    $assertSame('121932631112635269', Money::bcmul('123456789', '987654321'));
    $assertSame(['12345', '0'], Money::divmod('123450000', '10000'));
});
$test('Money rounding is half-up', static function () use ($assertSame): void {
    $assertSame('2', Money::roundDiv('5', '3'));
    $assertSame('1', Money::roundDiv('4', '3'));
});
$test('Invoice calculation and tax', static function () use ($assertSame): void {
    $result = (new InvoiceCalculator())->calculate([[
        'description' => 'خدمت آزمایشی', 'quantity' => '2', 'unit_price' => '100000',
        'line_discount' => '0', 'taxable' => true, 'tax_rate_bp' => 1000,
    ]]);
    $assertSame(200000, $result['totals']['sum_net']);
    $assertSame(20000, $result['totals']['sum_tax']);
    $assertSame(220000, $result['totals']['grand_total']);
});
$test('Unofficial document forcibly removes tax', static function () use ($assertSame): void {
    $calculator = new InvoiceCalculator();
    $lines = $calculator->normalizeLinesForDocumentType([[
        'description' => 'قلم غیررسمی', 'quantity' => '1', 'unit_price' => '500000',
        'taxable' => true, 'tax_rate_bp' => 1000,
    ]], 'OFF');
    $result = $calculator->calculate($lines);
    $assertSame(0, $result['totals']['sum_tax']);
    $assertSame(500000, $result['totals']['grand_total']);
});
$test('Largest remainder discount allocation preserves total', static function () use ($assertSame): void {
    $shares = (new InvoiceCalculator())->distributeDiscount([100, 100, 100], 10);
    $assertSame(10, array_sum($shares));
    $assertSame([4, 3, 3], $shares);
});
$test('Empty invoice line description is rejected', static function () use ($assertThrows): void {
    $assertThrows(static fn() => (new InvoiceCalculator())->calculate([[
        'description' => ' ', 'quantity' => '1', 'unit_price' => '100',
    ]]));
});
$test('Invoice line cap is enforced', static function () use ($assertThrows): void {
    $lines = array_fill(0, 151, ['description' => 'ردیف', 'quantity' => '1', 'unit_price' => '1']);
    $assertThrows(static fn() => (new InvoiceCalculator())->calculate($lines));
});
$test('Payment status handles paid and partial balances', static function () use ($assertSame): void {
    $assertSame(PaymentStatus::PAID, PaymentStatus::status(100, 80, 20));
    $assertSame(PaymentStatus::PARTIAL, PaymentStatus::status(100, 30, 0));
    $assertSame(PaymentStatus::UNPAID, PaymentStatus::status(100, 0, 0));
});
$test('Document number format is stable', static function () use ($assertSame): void {
    $assertSame('OFF-1405-000042', DocumentNumber::format('OFF', 1405, 42));
});
$test('Negative and malformed money are rejected', static function () use ($assertSame, $assertThrows): void {
    $assertThrows(static fn() => Money::parseAmount('-1'));
    $assertSame(1000, Money::parseAmount('1,000'));
    $assertThrows(static fn() => Money::parseAmount('1,00')); 
});
$test('Inventory quantities are parsed exactly without floats', static function () use ($assertSame, $assertThrows): void {
    $assertSame(12345, Money::parseStockMilli('۱۲٫۳۴۵'));
    $assertSame('12.345', Money::formatMilliDecimal(12345));
    $assertSame('0', Money::formatMilliDecimal(0));
    $assertThrows(static fn() => Money::parseStockMilli('-1'));
    $assertThrows(static fn() => Money::parseStockMilli('1.2345'));
});
$test('Tax rate accepts Persian decimal percentages', static function () use ($assertSame): void {
    $assertSame(1050, Money::parseTaxRateBp('۱۰٫۵'));
});
$test('Tax rate above 100 percent is rejected', static function () use ($assertThrows): void {
    $assertThrows(static fn() => Money::parseTaxRateBp('100.01'));
});
$test('Payment balance cannot become negative', static function () use ($assertThrows): void {
    $assertThrows(static fn() => PaymentStatus::remaining(100, 101, 0));
});
$test('GET page controller normalizes reversed report dates', static function () use ($assertSame): void {
    $reflection = new ReflectionClass(InvoicePageDataLoader::class);
    $loader = $reflection->newInstanceWithoutConstructor();
    $controller = new InvoicePageController($loader);
    $context = $controller->prepare(['page' => 'reports', 'from' => '2026-02-20', 'to' => '2026-02-01']);
    $assertSame('reports', $context['page']);
    $assertSame('2026-02-01', $context['reportFrom']);
    $assertSame('2026-02-20', $context['reportTo']);
    $assertSame('2026-02-01 00:00:00', $context['rangeStart']);
    $assertSame('2026-02-21 00:00:00', $context['rangeEnd']);
});

$test('Page read model owns page SQL and views stay query-free', static function () use ($root): void {
    $loader = $root . '/src/ReadModel/PageDataLoader.php';
    if (!is_file($loader)) throw new RuntimeException('Page data loader is missing');
    $source = (string)file_get_contents($loader);
    foreach (['home','reports','customers','catalog','settings','new','edit','invoices','invoice'] as $page) {
        if (!str_contains($source, "'{$page}'")) throw new RuntimeException('Read model route missing: ' . $page);
    }
    foreach (glob($root . '/views/pages/*.php') ?: [] as $view) {
        $body = (string)file_get_contents($view);
        if (preg_match('/\$db\s*->|\$pdo\s*->|\b(?:prepare|query|exec)\s*\(/i', $body)) {
            throw new RuntimeException('Database access found in view: ' . basename($view));
        }
    }
});



$test('Invoice cancellation requires and claims a financial idempotency key', static function () use ($root): void {
    $service = (string)file_get_contents($root . '/src/InvoiceService.php');
    $handler = (string)file_get_contents($root . '/src/Http/PostActionHandler.php');
    $view = (string)file_get_contents($root . '/views/pages/invoice.php');
    foreach (['validateIdempotencyKey($idempotencyKey)', 'claimFinancialRequest($idempotencyKey, \'cancel_invoice\', $id, 0)'] as $needle) {
        if (!str_contains($service, $needle)) throw new RuntimeException('Cancellation idempotency missing: ' . $needle);
    }
    if (!str_contains($handler, '$_POST[\'idempotency_key\']??\'\'')) throw new RuntimeException('Cancellation handler does not pass request key');
    if (!str_contains($view, 'ui-cancel-')) throw new RuntimeException('Cancellation form does not generate a stable request key');
});

$test('Customer and catalog read queries are isolated from the page loader', static function () use ($root): void {
    $customerFile = $root . '/src/ReadModel/Queries/CustomerPageQueries.php';
    $catalogFile = $root . '/src/ReadModel/Queries/CatalogPageQueries.php';
    if (!is_file($customerFile) || !is_file($catalogFile)) throw new RuntimeException('Dedicated query classes are missing');
    $loader = (string)file_get_contents($root . '/src/ReadModel/PageDataLoader.php');
    if (!str_contains($loader, '$this->customerQueries->load($query)')) throw new RuntimeException('Customer page is not delegated');
    if (!str_contains($loader, '$this->catalogQueries->load($query)')) throw new RuntimeException('Catalog page is not delegated');
    $customer = (string)file_get_contents($customerFile);
    $catalog = (string)file_get_contents($catalogFile);
    foreach (['InvoicePagination::fromQuery', 'customer_type=?', 'total_billed', ' OFFSET '] as $needle) {
        if (!str_contains($customer, $needle)) throw new RuntimeException('Customer query behavior missing: ' . $needle);
    }
    foreach (['InvoicePagination::fromQuery', 'item_type=?', 'ORDER BY id DESC', ' OFFSET '] as $needle) {
        if (!str_contains($catalog, $needle)) throw new RuntimeException('Catalog query behavior missing: ' . $needle);
    }
});

$test('Dashboard, report and invoice SQL are delegated to dedicated query objects', static function () use ($root): void {
    $loader = (string)file_get_contents($root . '/src/ReadModel/PageDataLoader.php');
    $checks = [
        'DashboardPageQueries.php' => ['$this->dashboardQueries->home()'],
        'ReportPageQueries.php' => ['$this->reportQueries->reports($rangeStart, $rangeEnd)'],
        'InvoicePageQueries.php' => [
            '$this->invoiceQueries->newInvoice()', '$this->invoiceQueries->editInvoice($query)',
            '$this->invoiceQueries->invoices($query)', '$this->invoiceQueries->invoice($query)',
        ],
    ];
    foreach ($checks as $file => $delegations) {
        if (!is_file($root . '/src/ReadModel/Queries/' . $file)) throw new RuntimeException('Missing query object: ' . $file);
        foreach ($delegations as $delegation) {
            if (!str_contains($loader, $delegation)) throw new RuntimeException('Missing delegation: ' . $delegation);
        }
    }
    if (preg_match('/\$this->db\s*->\s*(?:query|prepare|exec)\s*\(/i', $loader)) {
        throw new RuntimeException('SQL execution remains in the page data loader');
    }
});

$test('CSV export neutralizes spreadsheet formula-leading text', static function () use ($assertSame): void {
    $assertSame("'=1+1", InvoiceReportCsvExporter::safeTextCell('=1+1'));
    $assertSame("'+SUM(A1:A2)", InvoiceReportCsvExporter::safeTextCell('+SUM(A1:A2)'));
    $assertSame("'@cmd", InvoiceReportCsvExporter::safeTextCell('@cmd'));
    $assertSame("'-1+2", InvoiceReportCsvExporter::safeTextCell('-1+2'));
    $assertSame('مشتری عادی', InvoiceReportCsvExporter::safeTextCell('مشتری عادی'));
});

$test('HTTP action handler and all page views are present and protected', static function () use ($root): void {
    if (!is_file($root . '/src/Http/PostActionHandler.php')) throw new RuntimeException('POST action handler is missing');
    if (!is_file($root . '/src/Http/PageController.php')) throw new RuntimeException('GET page controller is missing');
    $pages = ['home','reports','customers','catalog','settings','new','edit','invoices','invoice'];
    foreach ($pages as $page) {
        if (!is_file($root . '/views/pages/' . $page . '.php')) throw new RuntimeException('Missing page view: ' . $page);
    }
    $guard = (string)file_get_contents($root . '/views/.htaccess');
    if (!preg_match('/Require\s+all\s+denied/i', $guard)) throw new RuntimeException('Direct HTTP access to views must be denied');
});


$test('Pagination clamps invalid page numbers and bounds page size', static function () use ($assertSame): void {
    $first = InvoicePagination::fromQuery(['page_no' => '-5'], 61);
    $assertSame(1, $first['pageNo']);
    $assertSame(25, $first['perPage']);
    $assertSame(0, $first['offset']);
    $last = InvoicePagination::fromQuery(['page_no' => '999'], 61);
    $assertSame(3, $last['pageNo']);
    $assertSame(50, $last['offset']);
    $bounded = InvoicePagination::fromQuery(['page_no' => '2'], 500, 500);
    $assertSame(100, $bounded['perPage']);
    $assertSame(100, $bounded['offset']);
});

$test('Customer, catalog and invoice list queries use bounded server pagination', static function () use ($root): void {
    foreach (['CustomerPageQueries.php','CatalogPageQueries.php','InvoicePageQueries.php'] as $file) {
        $source = (string)file_get_contents($root . '/src/ReadModel/Queries/' . $file);
        if (!str_contains($source, 'InvoicePagination::fromQuery')) throw new RuntimeException('Pagination missing in ' . $file);
        if (!str_contains($source, ' OFFSET ')) throw new RuntimeException('SQL OFFSET missing in ' . $file);
    }
    foreach (['customers.php','catalog.php','invoices.php'] as $file) {
        $view = (string)file_get_contents($root . '/views/pages/' . $file);
        if (!str_contains($view, "_pagination.php")) throw new RuntimeException('Pager missing in ' . $file);
    }
});

$test('Multi-process concurrency suite covers duplicate payments and shared-credit contention', static function () use ($root): void {
    $path = $root . '/tests/integration/concurrency.php';
    if (!is_file($path)) throw new RuntimeException('Concurrency integration runner is missing.');
    $source = (string)file_get_contents($path);
    foreach (['pcntl_fork()', 'Concurrent duplicate payment', "'apply_credit'"] as $needle) {
        if (!str_contains($source, $needle)) throw new RuntimeException('Concurrency coverage missing: ' . $needle);
    }
    $bootstrap = (string)file_get_contents($root . '/tests/integration/bootstrap.php');
    if (!str_contains($bootstrap, "INVOICE_TEST_ALLOW_WRITE") || !str_contains($bootstrap, "preg_match('/(?:^|_)test(?:_|$)/'")) throw new RuntimeException('Concurrency tests must inherit the disposable-database write guard.');
});

$test('Invoice detail view references the namespaced InvoiceView class explicitly', static function () use ($root): void {
    $view = (string)file_get_contents($root . '/views/pages/invoice.php');
    if (!str_contains($view, '\\Invoice\\InvoiceView::TEMPLATES')) throw new RuntimeException('Invoice template selector must use the fully-qualified class name.');
    if (!str_contains($view, '\\Invoice\\InvoiceView::render(')) throw new RuntimeException('Invoice renderer must use the fully-qualified class name.');
    $withoutQualified = str_replace('\\Invoice\\InvoiceView::', '', $view);
    if (str_contains($withoutQualified, 'InvoiceView::')) throw new RuntimeException('Unqualified InvoiceView reference remains in the included view.');
});

$test('Database transactions retry only bounded deadlock and lock-timeout failures', static function () use ($root): void {
    $service = (string)file_get_contents($root . '/src/InvoiceService.php');
    foreach ([
        '$maxAttempts = 3',
        'isRetryableTransactionError($e)',
        'usleep((50_000 * $attempt) + random_int(0, 25_000))',
        'in_array($driverCode, [1205, 1213], true)',
        '$sqlState === \'40001\'',
    ] as $needle) {
        if (!str_contains($service, $needle)) throw new RuntimeException('Bounded transaction retry policy is incomplete: ' . $needle);
    }
    if (strpos($service, 'rollBack();') > strpos($service, 'usleep(')) throw new RuntimeException('Transaction must roll back before retry delay.');
});

$test('Seller settings logo preview safely handles missing and managed logo paths', static function () use ($root): void {
    $view = (string)file_get_contents($root . '/views/pages/settings.php');
    if (!str_contains($view, '$sp[\'logo_path\'] ?? \'\'')) throw new RuntimeException('Seller logo must be sourced from the loaded profile.');
    if (!str_contains($view, 'uploads/company/[a-f0-9]{40}')) throw new RuntimeException('Seller logo path must be restricted to managed uploads.');
    if (!str_contains($view, 'if($logo!==\'\')')) throw new RuntimeException('Logo preview must be conditional.');
});


$test('Authenticated sessions immediately respect disabled accounts and changed roles', static function () use ($root): void {
    $bootstrap = (string)file_get_contents($root . '/public/bootstrap.php');
    foreach ([
        "function destroy_invoice_session(): void",
        "SELECT username, role, is_active, session_version, full_name FROM users WHERE id=? LIMIT 1",
        '(int)$account[\'is_active\'] !== 1',
        '$_SESSION[\'role\'] = (string)$account[\'role\']',
        "header('Location: login.php?disabled=1')",
    ] as $needle) {
        if (!str_contains($bootstrap, $needle)) throw new RuntimeException('Session/account revalidation missing: ' . $needle);
    }
});

$test('Logo uploads require genuine files and matching image MIME metadata', static function () use ($root): void {
    $handler = (string)file_get_contents($root . '/src/Http/PostActionHandler.php');
    foreach ([
        '!is_uploaded_file($tmpName)',
        '($imageInfo[\'mime\']??\'\')!==$mime',
        '$imageInfo[0]>3000',
        '$imageInfo[1]>3000',
    ] as $needle) {
        if (!str_contains($handler, $needle)) throw new RuntimeException('Logo upload validation missing: ' . $needle);
    }
    foreach (['uploads/.htaccess', 'uploads/company/.htaccess'] as $relative) {
        $guard = (string)file_get_contents($root . '/' . $relative);
        if (!preg_match('/RewriteRule.*(?:php|phtml|phar).*\[F/i', $guard)) throw new RuntimeException('Executable upload denial missing in ' . $relative);
        if (!preg_match('/Options\s+-Indexes/i', $guard)) throw new RuntimeException('Directory listing must be disabled in ' . $relative);
    }
});

$test('Printed invoice only renders logos from the managed upload path', static function () use ($root): void {
    $view = (string)file_get_contents($root . '/src/InvoiceView.php');
    if (!str_contains($view, "uploads/company/[a-f0-9]{40}")) throw new RuntimeException('Invoice snapshot logo path is not restricted');
    if (!str_contains($view, 'if ($sellerLogo !== \'\')')) throw new RuntimeException('Invoice logo output is not conditional');
    if (str_contains($view, 'self::e($seller[\'logo_path\'])')) throw new RuntimeException('Unvalidated seller logo path is rendered');
});

$test('Security response headers consistently prevent framing', static function () use ($root): void {
    $bootstrap = (string)file_get_contents($root . '/public/bootstrap.php');
    $htaccess = (string)file_get_contents($root . '/.htaccess');
    if (!str_contains($bootstrap, "header('X-Frame-Options: DENY')")) throw new RuntimeException('PHP X-Frame-Options policy missing');
    if (!str_contains($bootstrap, "frame-ancestors 'none'")) throw new RuntimeException('CSP frame-ancestors policy missing');
    if (!str_contains($htaccess, 'Header always set X-Frame-Options "DENY"')) throw new RuntimeException('Apache X-Frame-Options policy does not match PHP');
});

$test('Keyboard save shortcut submits a valid invoice and quick modal restores focus', static function () use ($root): void {
    $keyboard = (string)file_get_contents($root . '/assets/js/keyboard.js');
    $newView = (string)file_get_contents($root . '/views/pages/new.php');
    if (!str_contains($keyboard, 'if(form.reportValidity())form.requestSubmit()')) throw new RuntimeException('Ctrl+S must validate and submit the invoice form');
    if (!str_contains($newView, 'quickDialogReturnFocus')) throw new RuntimeException('Quick dialog focus return target is missing');
    if (!str_contains($newView, 'if(target?.isConnected)setTimeout(()=>target.focus(),0)')) throw new RuntimeException('Quick dialog does not restore focus');
    if (!str_contains($newView, 'راهنمای صفحه‌کلید')) throw new RuntimeException('Create-invoice keyboard help is missing');
});


$test('Role-based access control protects both page routes and POST actions', static function () use ($root): void {
    $access=(string)file_get_contents($root.'/src/Security/AccessControl.php');
    $handler=(string)file_get_contents($root.'/src/Http/PostActionHandler.php');
    foreach (['dashboard.view','customers.manage','invoices.pay','users.manage','roles.manage','invoices.share'] as $permission) {
        if (!str_contains($access,$permission)) throw new RuntimeException('Permission missing: '.$permission);
    }
    if (!str_contains($handler,'InvoiceAccessControl::require($db, $permission)')) throw new RuntimeException('POST action permission gate is missing.');
    if (!str_contains($access,"'invoice_ajax_catalog'=>'catalog.manage'")) throw new RuntimeException('Quick catalog creation must require catalog.manage.');
    if (!str_contains((string)file_get_contents($root.'/views/pages/users.php'),'role_save')) throw new RuntimeException('Role administration UI is missing.');
});

$test('User administration migration is repeatable and creates the required RBAC schema', static function () use ($root): void {
    $migration=(string)file_get_contents($root.'/bin/migrate-1.10.0.php');
    foreach (['CREATE TABLE IF NOT EXISTS roles','CREATE TABLE IF NOT EXISTS permissions','CREATE TABLE IF NOT EXISTS role_permissions','CREATE TABLE IF NOT EXISTS password_reset_tokens','CREATE TABLE IF NOT EXISTS invoice_share_tokens','CREATE TABLE IF NOT EXISTS app_migrations','request_key','session_version','uq_users_mobile'] as $needle) {
        if (!str_contains($migration,$needle)) throw new RuntimeException('Migration element missing: '.$needle);
    }
    if (!str_contains($migration,'app_migrations WHERE version=?')) throw new RuntimeException('Migration seed marker is missing.');
    if (str_contains($migration,'$db->beginTransaction();' ) && strpos($migration,'$db->beginTransaction();') < strpos($migration,'CREATE TABLE IF NOT EXISTS roles')) throw new RuntimeException('DDL must not be wrapped in a transaction on MySQL.');
});

$test('Password recovery stores only hashed OTPs and invalidates prior sessions', static function () use ($root): void {
    $forgot=(string)file_get_contents($root.'/public/forgot-password.php');
    $reset=(string)file_get_contents($root.'/public/reset-password.php');
    foreach (['password_hash((string)$code','INTERVAL 10 MINUTE','attempts','password_reset'] as $needle) if (!str_contains($forgot,$needle)) throw new RuntimeException('OTP creation/rate limit missing: '.$needle);
    foreach (['password_verify($code','session_version=session_version+1','used_at=NOW()'] as $needle) if (!str_contains($reset,$needle)) throw new RuntimeException('OTP verification/session invalidation missing: '.$needle);
});

$test('Password recovery is SMS OTP only and exposes a mobile-friendly code field', static function () use ($root): void {
    $forgot=(string)file_get_contents($root.'/public/forgot-password.php');
    $reset=(string)file_get_contents($root.'/public/reset-password.php');
    if (!str_contains($forgot, '$sms->sendOtp($mobile,$code)')) throw new RuntimeException('Password recovery must send OTP by SMS.');
    if (preg_match('/\bmail\s*\(/i', $forgot.$reset)) throw new RuntimeException('Password recovery must not send email links.');
    if (!str_contains($forgot, 'autocomplete="one-time-code"')) throw new RuntimeException('OTP autofill hint is missing.');
    if (!str_contains($reset, "preg_match_all('/[\\s\\S]/u'")) throw new RuntimeException('Password length must count Unicode characters.');
});

$test('Password recovery page has responsive two-step UX without changing OTP flow', static function () use ($root): void {
    $forgot=(string)file_get_contents($root.'/public/forgot-password.php');
    $css=(string)file_get_contents($root.'/assets/app.css');
    foreach (['recovery-step','step-one-title','step-two-title','autocomplete="one-time-code"','reset-password-confirm','$sms->sendOtp($mobile,$code)','password_hash((string)$code'] as $needle) {
        if (!str_contains($forgot,$needle)) throw new RuntimeException('Recovery UI/OTP behavior missing: '.$needle);
    }
    foreach (['.recovery-page','.recovery-password-grid','@media(max-width:560px)'] as $needle) {
        if (!str_contains($css,$needle)) throw new RuntimeException('Responsive recovery styling missing: '.$needle);
    }
    if (preg_match('/\\bmail\\s*\\(/i', $forgot)) throw new RuntimeException('Recovery page must not send email.');
});

$test('Every user can change their own password without elevated permissions', static function () use ($root): void {
    $handler=(string)file_get_contents($root.'/src/Http/PostActionHandler.php');
    $access=(string)file_get_contents($root.'/src/Security/AccessControl.php');
    $app=(string)file_get_contents($root.'/public/app.php');
    $view=(string)file_get_contents($root.'/views/pages/account.php');
    foreach (['change_password','password_verify($currentPassword','session_version','password_change','session_regenerate_id(true)'] as $needle) if (!str_contains($handler,$needle)) throw new RuntimeException('Self-service password change behavior missing: '.$needle);
    if (!str_contains($access, "'account'=>'account.view'")) throw new RuntimeException('Account route is not registered.');
    if (!str_contains($app, "pageContext['page'] === 'account'")) throw new RuntimeException('Account page route is missing.');
    foreach (['current_password','new_password','new_password_confirm'] as $field) if (!str_contains($view, 'name="'.$field.'"')) throw new RuntimeException('Account password form field missing: '.$field);
});

$test('Invoice sharing uses high-entropy hashed expiring tokens and a read-only public endpoint', static function () use ($root): void {
    $handler=(string)file_get_contents($root.'/src/Http/InvoiceShareHandler.php');
    $public=(string)file_get_contents($root.'/public/share.php');
    foreach (['random_bytes(32)','hash(\'sha256\',$token)','INTERVAL 30 DAY','revoked_at=NOW()','idempotency_key','request_key'] as $needle) if (!str_contains($handler,$needle)) throw new RuntimeException('Secure share token behavior missing: '.$needle);
    foreach (['hash(\'sha256\',$token)','t.revoked_at IS NULL','t.expires_at>NOW()','InvoiceView::render'] as $needle) if (!str_contains($public,$needle)) throw new RuntimeException('Public share validation missing: '.$needle);
});

$test('Melipayamak integration uses HTTPS, API key credentials and bounded requests', static function () use ($root): void {
    $sms=(string)file_get_contents($root.'/src/Sms/MelipayamakClient.php');
    foreach (['https://rest.payamak-panel.com','/api/SendSMS/SendOtp','/api/SendSMS/SendSMS','CURLOPT_SSL_VERIFYPEER=>true','CURLOPT_TIMEOUT=>15','api_key'] as $needle) if (!str_contains($sms,$needle)) throw new RuntimeException('SMS transport security/configuration missing: '.$needle);
    if (str_contains($sms,'CURLOPT_SSL_VERIFYPEER=>false')) throw new RuntimeException('TLS certificate verification must remain enabled.');
});


$test('Invoice SMS link delivery stays disabled until provider approval and role controls are hidden', static function () use ($root): void {
    $share=(string)file_get_contents($root.'/src/Http/InvoiceShareHandler.php');
    $invoiceView=(string)file_get_contents($root.'/views/pages/invoice.php');
    $config=(string)file_get_contents($root.'/config/config.local.php.example');
    if (!str_contains($share,"empty(\$smsCfg['share_link_approved'])")) throw new RuntimeException('Provider approval gate is missing.');
    if (!str_contains($share,'INTERVAL 1 HOUR')) throw new RuntimeException('Invoice SMS hourly rate limit is missing.');
    if (!str_contains($config, '\'share_link_approved\' => false')) throw new RuntimeException('Link approval must default to false.');
    if (!str_contains($invoiceView, '!$shareHasMobile || !$shareSmsEnabled?\'disabled\':\'\'')) throw new RuntimeException('Invoice SMS action should be disabled until approval and a valid customer mobile exists.');
    $customersView=(string)file_get_contents($root.'/views/pages/customers.php');
    $catalogView=(string)file_get_contents($root.'/views/pages/catalog.php');
    foreach (['customers.manage','catalog.manage','invoices.issue','invoices.pay','invoices.cancel'] as $permission) {
        if (!str_contains($invoiceView.$customersView.$catalogView,$permission)) throw new RuntimeException('UI permission gating missing: '.$permission);
    }
});



$test('Fresh-install schema includes migration ledger and default RBAC grants', static function () use ($root): void {
    $schema=(string)file_get_contents($root.'/sql/schema.sql');
    foreach (['CREATE TABLE app_migrations','CREATE TABLE users','CREATE TABLE roles','CREATE TABLE permissions','CREATE TABLE role_permissions','INSERT IGNORE INTO role_permissions'] as $needle) {
        if (!str_contains($schema,$needle)) throw new RuntimeException('Fresh-install schema is missing: '.$needle);
    }
});

$test('User mobile normalization accepts Persian, Arabic and international Iran formats', static function () use ($root): void {
    require_once $root.'/src/Http/UserManagementHandler.php';
    if (InvoiceUserManagementHandler::normalizeMobile('۰۹۱۲۳۴۵۶۷۸۹') !== '09123456789') throw new RuntimeException('Persian mobile digits were not normalized.');
    if (InvoiceUserManagementHandler::normalizeMobile('+98 912 345 6789') !== '09123456789') throw new RuntimeException('International mobile format was not normalized.');
    if (InvoiceUserManagementHandler::normalizeMobile('٠٩١٢٣٤٥٦٧٨٩') !== '09123456789') throw new RuntimeException('Arabic mobile digits were not normalized.');
});


$test('Role permission implications and post-login destination prevent dead-end accounts', static function () use ($root): void {
    $access=(string)file_get_contents($root.'/src/Security/AccessControl.php');
    $login=(string)file_get_contents($root.'/public/login.php');
    foreach (['customers.manage'=>"'customers.view'",'catalog.manage'=>"'catalog.view'",'invoices.create'=>"'invoices.view'"] as $source=>$target) {
        if (!str_contains($access,$source) || !str_contains($access,$target)) throw new RuntimeException('Permission implication missing for '.$source);
    }
    if (!str_contains($login,'$destinations=') || !str_contains($login,'InvoiceAccessControl::has')) throw new RuntimeException('Login must redirect to a page the role can access.');
});

$test('Multi-user seller profiles are migrated and initialized for newly created users', static function () use ($root): void {
    $handler=(string)file_get_contents($root.'/src/Http/UserManagementHandler.php');
    $migration=(string)file_get_contents($root.'/bin/migrate-1.12.0-user-profiles.php');
    $sql=(string)file_get_contents($root.'/sql/migrations/1.12.0-user-profiles-cpanel.sql');
    $schema=(string)file_get_contents($root.'/sql/schema.sql');
    $postHandler=(string)file_get_contents($root.'/src/Http/PostActionHandler.php');
    foreach (["INSERT INTO user_profiles(user_id,company_name,updated_at)", "VALUES(?,'',NOW())", "userCount>=5"] as $needle) {
        if (!str_contains($handler,$needle)) throw new RuntimeException('New-user profile initialization or account cap missing: '.$needle);
    }
    foreach (['CREATE TABLE IF NOT EXISTS user_profiles','LEFT JOIN company_profile cp ON cp.id=1','INSERT IGNORE INTO app_migrations'] as $needle) {
        if (!str_contains($migration,$needle)) throw new RuntimeException('CLI migration is missing: '.$needle);
    }
    foreach (['CREATE TABLE IF NOT EXISTS `user_profiles`','LEFT JOIN `company_profile` AS cp ON cp.`id` = 1',"VALUES ('1.12.0', NOW())"] as $needle) {
        if (!str_contains($sql,$needle)) throw new RuntimeException('cPanel SQL migration is missing: '.$needle);
    }
    if (!str_contains($schema,'CREATE TABLE user_profiles')) throw new RuntimeException('Fresh-install schema does not define user_profiles.');
    if (str_contains($postHandler,'@unlink(')) throw new RuntimeException('Old seller logos must remain available to other profiles and issued invoice snapshots.');
});

$test('Invoice create and edit forms share responsive line-item layout rules', static function () use ($root): void {
    $css=(string)file_get_contents($root.'/assets/app.css');
    $new=(string)file_get_contents($root.'/views/pages/new.php');
    $edit=(string)file_get_contents($root.'/views/pages/edit.php');
    foreach (['@media (min-width:721px) and (max-width:1100px)', '.line-row{grid-template-columns:repeat(6,minmax(0,1fr))', '.line-row{grid-template-columns:repeat(2,minmax(0,1fr))', '.line-total{grid-column:1/-1'] as $needle) {
        if (!str_contains($css,$needle)) throw new RuntimeException('Responsive invoice layout rule missing: '.$needle);
    }
    foreach ([$new,$edit] as $view) {
        if ((!str_contains($view,'class="line-row"') && !str_contains($view,'class="line-row line-row--redesign"') && !str_contains($view,'class="nf-row"')) || !str_contains($view,'name="quantity[]"') || !str_contains($view,'name="unit_price[]"')) {
            throw new RuntimeException('Create/edit invoice form lost a required line-item field.');
        }
    }
    $version=require $root.'/config/version.php';
    if (($version['version']??'')!=='1.14.1') throw new RuntimeException('Current release version is not 1.14.1.');
    foreach (['nf-fields','nf-disc','nf-tax','nf-sum','nf-grand','nf-bar','data-catalog-search'] as $needle) if (!str_contains($new,$needle)) throw new RuntimeException('Redesigned invoice form element missing: '.$needle);
    if (str_contains($new,'mini-total') || str_contains($new,'invoice-aside')) throw new RuntimeException('Old cramped summary layout must not remain in new invoice page.');
});

$test('Invoice ownership migration and per-user access scopes are present', static function () use ($root): void {
    $migration=(string)file_get_contents($root.'/sql/migrations/1.13.0-invoice-ownership-cpanel.sql');
    $queries=(string)file_get_contents($root.'/src/ReadModel/Queries/InvoicePageQueries.php');
    $service=(string)file_get_contents($root.'/src/InvoiceService.php');
    $dashboard=(string)file_get_contents($root.'/src/ReadModel/Queries/DashboardPageQueries.php');
    $reports=(string)file_get_contents($root.'/src/ReadModel/Queries/ReportPageQueries.php');
    foreach ([$migration,$queries,$service,$dashboard,$reports] as $source) if ($source==='') throw new RuntimeException('Ownership source file missing.');
    foreach (['owner_user_id','create_draft','1.13.0'] as $needle) if (!str_contains($migration,$needle)) throw new RuntimeException('Ownership migration incomplete.');
    if (!str_contains($queries,'i.owner_user_id=?') || !str_contains($service,'اجازه دسترسی به فاکتور کاربر دیگری')) throw new RuntimeException('Invoice read/write ownership checks missing.');
    if (!str_contains($dashboard,'owner_user_id=?') || !str_contains($reports,'owner_user_id=?')) throw new RuntimeException('Dashboard/report ownership filters missing.');
});

$test('User activity audit is admin-only and includes auth event recording', static function (): void {
    $root=dirname(__DIR__);
    $bootstrap=(string)file_get_contents($root.'/public/bootstrap.php');
    $login=(string)file_get_contents($root.'/public/login.php');
    $logout=(string)file_get_contents($root.'/public/logout.php');
    $app=(string)file_get_contents($root.'/public/app.php');
    $schema=(string)file_get_contents($root.'/sql/schema.sql');
    if(!str_contains($bootstrap,'function invoice_log_access_event') || !str_contains($bootstrap,'REMOTE_ADDR')) throw new RuntimeException('Access-event recorder or remote IP capture is missing.');
    foreach(['login_success','login_failed','login_blocked'] as $event) if(!str_contains($login,"'{$event}'")) throw new RuntimeException('Missing login event: '.$event);
    if(!str_contains($logout,"'logout'")) throw new RuntimeException('Logout event is not recorded.');
    if(!str_contains($app,"'activity'") || !str_contains($app,'if (!$isAdmin)')) throw new RuntimeException('Activity page must be admin-only.');
    if(!str_contains($schema,'CREATE TABLE user_activity_logs')) throw new RuntimeException('Activity log table is missing from fresh schema.');
});

fwrite(STDOUT, "\nTests: {$passed} passed, {$failed} failed\n");
exit($failed === 0 ? 0 : 1);

