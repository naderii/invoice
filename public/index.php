<?php
declare(strict_types=1);

/**
 * Minimal JSON API for the invoice core.
 * Authentication: Authorization: Bearer <ADMIN_TOKEN>
 *
 * Endpoints:
 *   POST /calculate
 *   POST /invoices          → create draft
 *   POST /issue             → {id}
 *   POST /pay               → {id, amount}
 *   POST /apply-credit      → {id, amount}
 *   POST /cancel            → {id, reason?}
 *   POST /refund            → {customer_id, amount}
 *   GET  /status?id=        → payment status
 */

foreach ([
    'Money',
    'InvoiceValidationException',
    'InvoiceCalculator',
    'PaymentStatus',
    'DocumentNumber',
    'InvoiceService',
] as $class) {
    require __DIR__ . "/../src/{$class}.php";
}

use Invoice\{InvoiceService, InvoiceCalculator, InvoiceValidationException};

header('Content-Type: application/json; charset=utf-8');

// --- Auth -----------------------------------------------------------------
$token = getenv('ADMIN_TOKEN') ?: '';
$auth  = $_SERVER['HTTP_AUTHORIZATION'] ?? '';

if ($token === '' || !hash_equals("Bearer {$token}", $auth)) {
    http_response_code(401);
    echo json_encode(['error' => 'unauthorized']);
    exit;
}

// --- Input ----------------------------------------------------------------
$input = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
$path  = trim(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '', '/');

try {
    // Pure calculation (no DB)
    if ($path === 'calculate') {
        $result = (new InvoiceCalculator())->calculate(
            $input['lines'] ?? [],
            (int) ($input['global_discount'] ?? 0),
            (int) ($input['extra_cost'] ?? 0)
        );
        echo json_encode($result, JSON_UNESCAPED_UNICODE);
        exit;
    }

    // DB required
    $dsn  = getenv('DB_DSN')  ?: 'mysql:host=127.0.0.1;dbname=invoicing;charset=utf8mb4';
    $user = getenv('DB_USER') ?: 'root';
    $pass = getenv('DB_PASS') ?: '';

    $db = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $service = new InvoiceService($db);

    $response = match ($path) {
        'invoices' => [
            'id' => $service->createDraft(
                (int) $input['customer_id'],
                $input['lines'] ?? [],
                (int) ($input['global_discount'] ?? 0),
                (int) ($input['extra_cost'] ?? 0),
                $input['type'] ?? 'INV',
                $input['notes'] ?? null
            ),
        ],

        'issue' => [
            'number' => $service->issue((int) $input['id']),
        ],

        'pay' => $service->pay(
            (int) $input['id'],
            (int) $input['amount']
        ),

        'apply-credit' => (function () use ($service, $input) {
            $service->applyCredit((int) $input['id'], (int) $input['amount']);
            return ['ok' => true];
        })(),

        'cancel' => (function () use ($service, $input) {
            $service->cancel(
                (int) $input['id'],
                (string) ($input['reason'] ?? '')
            );
            return ['ok' => true];
        })(),

        'refund' => (function () use ($service, $input) {
            $service->refundCredit(
                (int) $input['customer_id'],
                (int) $input['amount']
            );
            return ['ok' => true];
        })(),

        'status' => $service->status(
            (int) ($_GET['id'] ?? $input['id'] ?? 0)
        ),

        default => throw new InvoiceValidationException('Unknown endpoint.'),
    };

    echo json_encode($response, JSON_UNESCAPED_UNICODE);

} catch (InvoiceValidationException $e) {
    http_response_code(422);
    echo json_encode(['error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (\Throwable $e) {
    http_response_code(500);
    // Never expose internal details in production
    echo json_encode(['error' => 'server error']);
}
