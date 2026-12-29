<?php
declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Application Configuration
|--------------------------------------------------------------------------
*/

$privateDir = getenv('INVOICE_APP_PRIVATE') ?: dirname(__DIR__);
$invoiceVersionInfo = require $privateDir . '/config/version.php';
$GLOBALS['invoice_version_info'] = $invoiceVersionInfo;
require_once $privateDir . '/config/load.php';

try {
    $cfg = invoice_load_config($privateDir);
    $GLOBALS['invoice_app_config'] = $cfg;
} catch (Throwable $e) {
    error_log('Invoice configuration error: ' . $e->getMessage());
    http_response_code(500);
    exit('Application configuration is missing or invalid.');
}

date_default_timezone_set($cfg['timezone'] ?? 'Asia/Tehran');

// Security headers for all session-backed application endpoints.
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: frame-ancestors 'none'");
header('X-Permitted-Cross-Domain-Policies: none');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');


/*
|--------------------------------------------------------------------------
| HTTPS Detection
|--------------------------------------------------------------------------
*/

$isHttps =
    (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off')
    || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');


/*
|--------------------------------------------------------------------------
| Session Security
|--------------------------------------------------------------------------
*/

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Lax');

/*
 * Automatically detect application URL path.
 * Examples:
 * /login.php           => /
 * /invoice/login.php   => /invoice/
 */

$scriptName = str_replace(
    '\\',
    '/',
    (string)($_SERVER['SCRIPT_NAME'] ?? '/')
);

$scriptDir = dirname($scriptName);

$cookiePath = ($scriptDir === '/' || $scriptDir === '.' || $scriptDir === '\\')
    ? '/'
    : rtrim($scriptDir, '/') . '/';

session_name('invoice_session');

session_set_cookie_params([
    'lifetime' => 0,
    'path' => $cookiePath,
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}


/*
|--------------------------------------------------------------------------
| Application Helpers
|--------------------------------------------------------------------------
*/

function app_private_dir(): string
{
    return getenv('INVOICE_APP_PRIVATE') ?: dirname(__DIR__);
}


function app_version(): string
{
    $info = $GLOBALS['invoice_version_info'] ?? [];
    return is_array($info) ? (string)($info['version'] ?? '0.0.0') : '0.0.0';
}

function app_config(): array
{
    if (isset($GLOBALS['invoice_app_config']) && is_array($GLOBALS['invoice_app_config'])) {
        return $GLOBALS['invoice_app_config'];
    }

    require_once app_private_dir() . '/config/load.php';
    $GLOBALS['invoice_app_config'] = invoice_load_config(app_private_dir());

    return $GLOBALS['invoice_app_config'];
}


/*
|--------------------------------------------------------------------------
| Database
|--------------------------------------------------------------------------
*/

function db(): PDO
{
    static $db;

    if ($db instanceof PDO) {
        return $db;
    }

    $c = app_config();

    $dsn = getenv('DB_DSN')
        ?: "mysql:host={$c['db_host']};dbname={$c['db_name']};charset=utf8mb4";

    $db = new PDO($dsn, $c['db_user'], $c['db_pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $db;
}

/** Record authentication events without allowing logging failures to block sign-in/out. */
function invoice_log_access_event(PDO $db, ?int $userId, string $username, string $event, array $details = []): void
{
    try {
        $ip = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP) === false) $ip = '';
        $agent = trim((string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        $json = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $st = $db->prepare('INSERT INTO user_activity_logs (user_id,username,event_type,ip_address,user_agent,details,created_at) VALUES (?,?,?,?,?,?,NOW())');
        $st->execute([$userId && $userId > 0 ? $userId : null, substr($username, 0, 60), $event, $ip !== '' ? $ip : null, substr($agent, 0, 512), $json === false ? '{}' : $json]);
    } catch (Throwable $e) {
        error_log('Invoice activity log error: ' . $e->getMessage());
    }
}


/*
|--------------------------------------------------------------------------
| Output Escaping
|--------------------------------------------------------------------------
*/

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}


/*
|--------------------------------------------------------------------------
| CSRF Protection
|--------------------------------------------------------------------------
*/

function csrf(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function check_csrf(): void
{
    $sessionToken = (string)($_SESSION['csrf'] ?? '');
    $requestToken = (string)($_POST['csrf'] ?? '');

    if (
        $sessionToken === ''
        || $requestToken === ''
        || !hash_equals($sessionToken, $requestToken)
    ) {
        http_response_code(400);
        exit('درخواست نامعتبر است.');
    }
}


/*
|--------------------------------------------------------------------------
| Authentication & Session Timeout
|--------------------------------------------------------------------------
*/

function destroy_invoice_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'secure' => (bool)($params['secure'] ?? false),
            'httponly' => true,
            'samesite' => $params['samesite'] ?? 'Lax',
        ]);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function require_login(bool $admin = true): void
{
    $userId = (int)($_SESSION['uid'] ?? 0);
    if ($userId < 1) {
        header('Location: login.php');
        exit;
    }

    $last = (int)($_SESSION['last_activity'] ?? 0);
    if ($last < 1 || time() - $last > 1800) {
        destroy_invoice_session();
        header('Location: login.php?expired=1');
        exit;
    }

    // Re-check the account on every authenticated request (single query).
    // Disabling an account or changing its role must take effect immediately,
    // not after session expiry.
    $st = db()->prepare('SELECT username, role, is_active, session_version, full_name FROM users WHERE id=? LIMIT 1');
    $st->execute([$userId]);
    $account = $st->fetch();
    if (!$account || (int)$account['is_active'] !== 1) {
        destroy_invoice_session();
        header('Location: login.php?disabled=1');
        exit;
    }

    $_SESSION['username'] = (string)$account['username'];
    $_SESSION['role'] = (string)$account['role'];
    $sessionVersion = (int)($account['session_version'] ?? 0);
    $_SESSION['full_name'] = (string)($account['full_name'] ?? '');
    if ($sessionVersion < 1 || (int)($_SESSION['session_version'] ?? 0) !== $sessionVersion) {
        destroy_invoice_session();
        header('Location: login.php?revoked=1');
        exit;
    }
    if ($admin && $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        exit('دسترسی غیرمجاز');
    }

    $_SESSION['last_activity'] = time();
}
