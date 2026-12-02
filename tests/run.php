<?php
declare(strict_types=1);

/**
 * Calculation & core logic test suite (Doc 3 scenarios).
 * Run: php tests/run.php
 */

require __DIR__ . '/../src/Money.php';
require __DIR__ . '/../src/InvoiceValidationException.php';
require __DIR__ . '/../src/InvoiceCalculator.php';
require __DIR__ . '/../src/PaymentStatus.php';
require __DIR__ . '/../src/DocumentNumber.php';

use Invoice\{InvoiceCalculator, Money, InvoiceValidationException, PaymentStatus, DocumentNumber};

$pass = 0;
$fail = 0;

function check(string $name, $actual, $expected): void
{
    global $pass, $fail;
    if ($actual === $expected) {
        $pass++;
        echo "PASS  $name\n";
    } else {
        $fail++;
        echo "FAIL  $name\n";
        echo "      expected: " . json_encode($expected) . "\n";
        echo "      actual  : " . json_encode($actual) . "\n";
    }
}

function throws(string $name, callable $fn): void
{
    global $pass, $fail;
    try {
        $fn();
        $fail++;
        echo "FAIL  $name (no exception thrown)\n";
    } catch (InvoiceValidationException $e) {
        $pass++;
        echo "PASS  $name\n";
    }
}

$c = new InvoiceCalculator();

// ------------------------------------------------------------------
// T1 – simple line
// ------------------------------------------------------------------
$r = $c->calculate([['quantity' => '1', 'unit_price' => 10000000]]);
check('T1 gross', $r['lines'][0]['gross'], 10000000);
check('T1 grand_total', $r['totals']['grand_total'], 10000000);

// ------------------------------------------------------------------
// T2 – line discount
// ------------------------------------------------------------------
$r = $c->calculate([['quantity' => '2', 'unit_price' => 5000000, 'line_discount' => 500000]]);
check('T2 gross', $r['lines'][0]['gross'], 10000000);
check('T2 net', $r['lines'][0]['net'], 9500000);
check('T2 grand_total', $r['totals']['grand_total'], 9500000);

// ------------------------------------------------------------------
// T3 – global discount + tax recalculation (classic scenario)
// ------------------------------------------------------------------
$r = $c->calculate([
    ['quantity' => '1', 'unit_price' => 400000, 'taxable' => true, 'tax_rate_bp' => 1000],
    ['quantity' => '1', 'unit_price' => 600000, 'taxable' => true, 'tax_rate_bp' => 1000],
], 100000);

check('T3 shares', array_column($r['lines'], 'global_discount_share'), [40000, 60000]);
check('T3 finals', array_column($r['lines'], 'final'), [360000, 540000]);
check('T3 taxes',  array_column($r['lines'], 'tax'), [36000, 54000]);
check('T3 sum_after_discount', $r['totals']['sum_after_discount'], 900000);
check('T3 sum_tax', $r['totals']['sum_tax'], 90000);
check('T3 grand_total', $r['totals']['grand_total'], 990000);

// ------------------------------------------------------------------
// T4 – mixed taxable / exempt + global discount
// ------------------------------------------------------------------
$r = $c->calculate([
    ['quantity' => '1', 'unit_price' => 500000, 'taxable' => true,  'tax_rate_bp' => 1000],
    ['quantity' => '1', 'unit_price' => 500000, 'taxable' => false],
], 100000);

check('T4 shares', array_column($r['lines'], 'global_discount_share'), [50000, 50000]);
check('T4 finals', array_column($r['lines'], 'final'), [450000, 450000]);
check('T4 taxes',  array_column($r['lines'], 'tax'), [45000, 0]);
check('T4 grand_total', $r['totals']['grand_total'], 945000);

// ------------------------------------------------------------------
// Rounding tests
// ------------------------------------------------------------------
check('round 123.5 → 124', Money::roundDiv('247', '2'), '124');
check('round 123.4 → 123', Money::roundDiv('1234', '10'), '123');
check('round 123.6 → 124', Money::roundDiv('1236', '10'), '124');
check('round 122.5 → 123 (not banker)', Money::roundDiv('245', '2'), '123');

// Tax rounding per line (not on total)
$r = $c->calculate([
    ['quantity' => '1', 'unit_price' => 5, 'taxable' => true, 'tax_rate_bp' => 1000], // 0.5 → 1
    ['quantity' => '1', 'unit_price' => 5, 'taxable' => true, 'tax_rate_bp' => 1000],
]);
check('tax per line (1+1=2)', $r['totals']['sum_tax'], 2);

// ------------------------------------------------------------------
// Large numbers (no overflow)
// ------------------------------------------------------------------
$big = 5_000_000_000_000;
$d = $c->distributeDiscount([$big, $big], $big);
check('big values no overflow', $d, [2_500_000_000_000, 2_500_000_000_000]);


// Exact arbitrary-length integer arithmetic (works without BCMath)
check('big add exact', Money::bcadd('8999999999999999', '1'), '9000000000000000');
check('big multiply exact', Money::bcmul('999999999', '9000000000'), '8999999991000000000');
check('big divide exact', Money::bcdiv('8999999991000000000', '1000'), '8999999991000000');
check('big modulo exact', Money::bcmod('1000000000000000001', '97'), '90');
check('big compare exact', Money::bccomp('9007199254740993', '9007199254740992'), 1);
check('subtract exact', Money::bcsub('10000000000000000', '1'), '9999999999999999');

// Largest-remainder tie and large-number cases
check('largest remainder equal thirds', $c->distributeDiscount([100,100,100],100), [34,33,33]);
check('largest remainder zero-weight row', $c->distributeDiscount([0,100,100],1), [0,1,0]);
check('large round half-up', Money::roundDiv('17999999982000000000','2000'), '8999999991000000');

// Additional validation
throws('decimal money rejected', fn() => Money::parseAmount('12.5'));
throws('negative money rejected', fn() => Money::parseAmount('-1'));
throws('too large money rejected', fn() => Money::parseAmount('9000000000000001'));


check('Persian quantity digits', Money::parseQuantityMilli('۱٫۵') === 1500 ? true : false, true);
check('Persian amount digits', Money::parseAmount('۱۲۳۴۵') , 12345);
check('Persian tax rate digits', Money::parseTaxRateBp('۱۰٫۵'), 1050);
check('tax rate integer percent', Money::parseTaxRateBp('10'), 1000);
check('tax rate max 100 percent', Money::parseTaxRateBp('100.00'), 10000);
throws('tax rate above 100 percent', fn() => Money::parseTaxRateBp('100.01'));
throws('invalid tax rate precision', fn() => Money::parseTaxRateBp('10.555'));

// ------------------------------------------------------------------
// Payment status
// ------------------------------------------------------------------
check('T5 remaining', PaymentStatus::remaining(100000000, 50000000, 0), 50000000);
check('T5 partial',   PaymentStatus::status(100000000, 50000000, 0), 'partial');
check('T6 paid',      PaymentStatus::status(100000000, 100000000, 0), 'paid');
check('unpaid',       PaymentStatus::status(100000000, 0, 0), 'unpaid');
check('credit partial', PaymentStatus::status(50000000, 0, 20000000), 'partial');
check('zero invoice is paid', PaymentStatus::status(0, 0, 0), 'paid');
throws('negative remaining rejected', fn() => PaymentStatus::remaining(100, 150, 0));

// ------------------------------------------------------------------
// Document numbers
// ------------------------------------------------------------------
check('INV format', DocumentNumber::format('INV', 1405, 1), 'INV-1405-000001');
check('PRO format', DocumentNumber::format('PRO', 1405, 123), 'PRO-1405-000123');

// ------------------------------------------------------------------
// Limits & validation
// ------------------------------------------------------------------
throws('unit price over cap', fn() => $c->calculate([['quantity' => '1', 'unit_price' => 9000000001]]));
throws('quantity over cap',   fn() => $c->calculate([['quantity' => '1000000', 'unit_price' => 1]]));
throws('quantity below 0.001', fn() => $c->calculate([['quantity' => '0.0001', 'unit_price' => 1]]));
throws('quantity zero',        fn() => $c->calculate([['quantity' => '0', 'unit_price' => 1]]));
throws('negative unit price',  fn() => $c->calculate([['quantity' => '1', 'unit_price' => -10]]));
throws('line discount > gross', fn() => $c->calculate([['quantity' => '1', 'unit_price' => 1000, 'line_discount' => 1001]]));
throws('global discount > sum', fn() => $c->calculate([['quantity' => '1', 'unit_price' => 1000]], 2000));
throws('invalid taxable flag', fn() => $c->calculate([['quantity' => '1', 'unit_price' => 1000, 'taxable' => 'maybe']]));
throws('float quantity rejected', fn() => $c->calculate([['quantity' => 1.5, 'unit_price' => 1000]]));
throws('long description rejected', fn() => $c->calculate([['quantity' => '1', 'unit_price' => 1000, 'description' => str_repeat('x',501)]]));

$r = $c->calculate([['quantity' => '999999.999', 'unit_price' => 9000000000]]);
check('max line within cap', $r['lines'][0]['gross'], 8999999991000000);

throws('invoice total over cap (tax)', fn() => $c->calculate([
    ['quantity' => '999999.999', 'unit_price' => 9000000000, 'taxable' => true, 'tax_rate_bp' => 1000]
]));

$r = $c->calculate([['quantity' => '1', 'unit_price' => 1000, 'line_discount' => 1000]]);
check('full discount → zero invoice', $r['totals']['grand_total'], 0);

// Extra cost
$r = $c->calculate([['quantity' => '1', 'unit_price' => 1000000]], 0, 50000);
check('extra cost added', $r['totals']['grand_total'], 1050000);

// ------------------------------------------------------------------
// Jalali year
// ------------------------------------------------------------------
check('jalali 2026-12-01 → 1405', DocumentNumber::jalaliYear(new DateTime('2026-12-01')), 1405);
check('jalali 2026-03-21 → 1405', DocumentNumber::jalaliYear(new DateTime('2026-03-21 12:00')), 1405);
check('jalali 2026-03-20 → 1404', DocumentNumber::jalaliYear(new DateTime('2026-03-20 12:00')), 1404);

// ------------------------------------------------------------------
echo "\n$pass passed, $fail failed\n";
exit($fail === 0 ? 0 : 1);
