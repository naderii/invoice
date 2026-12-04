<?php
declare(strict_types=1);

/*
 * One-time browser installer for cPanel shared hosting.
 * Requires a manually-created install.token file containing a random secret.
 * The installer never overwrites an existing config and never drops tables.
 */

const INSTALL_TOKEN_FILE = __DIR__ . '/install.token';
const CONFIG_FILE = __DIR__ . '/config/config.local.php';
const SCHEMA_FILE = __DIR__ . '/sql/schema.sql';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');

$isHttps = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off');

ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
ini_set('session.cookie_httponly', '1');
ini_set('session.cookie_samesite', 'Strict');
session_name('invoice_installer');
$installerScriptDir = str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/')));
$installerCookiePath = ($installerScriptDir === '/' || $installerScriptDir === '.' || $installerScriptDir === '')
    ? '/'
    : rtrim($installerScriptDir, '/') . '/';
session_set_cookie_params([
    'lifetime' => 0,
    'path' => $installerCookiePath,
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Strict',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

class InstallerException extends RuntimeException {}

function fail_install(string $message): never
{
    throw new InstallerException($message);
}

function split_sql_statements(string $sql): array
{
    $statements = [];
    $buffer = '';
    $quote = null;
    $lineComment = false;
    $blockComment = false;
    $length = strlen($sql);

    for ($i = 0; $i < $length; $i++) {
        $ch = $sql[$i];
        $next = $i + 1 < $length ? $sql[$i + 1] : '';

        if ($lineComment) {
            $buffer .= $ch;
            if ($ch === "\n") $lineComment = false;
            continue;
        }
        if ($blockComment) {
            $buffer .= $ch;
            if ($ch === '*' && $next === '/') {
                $buffer .= '/';
                $i++;
                $blockComment = false;
            }
            continue;
        }
        if ($quote !== null) {
            $buffer .= $ch;
            if ($ch === '\\' && $quote !== '`' && $i + 1 < $length) {
                $buffer .= $sql[++$i];
                continue;
            }
            if ($ch === $quote) {
                if ($next === $quote && $quote !== '`') {
                    $buffer .= $sql[++$i];
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($ch === '-' && $next === '-' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) {
            $buffer .= '--';
            $i++;
            $lineComment = true;
            continue;
        }
        if ($ch === '#') {
            $buffer .= $ch;
            $lineComment = true;
            continue;
        }
        if ($ch === '/' && $next === '*') {
            $buffer .= '/*';
            $i++;
            $blockComment = true;
            continue;
        }
        if ($ch === "'" || $ch === '"' || $ch === '`') {
            $quote = $ch;
            $buffer .= $ch;
            continue;
        }
        if ($ch === ';') {
            if (trim($buffer) !== '') $statements[] = trim($buffer);
            $buffer = '';
            continue;
        }
        $buffer .= $ch;
    }

    if (trim($buffer) !== '') $statements[] = trim($buffer);
    return $statements;
}

function render_page(string $title, string $content): never
{
    echo '<!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . esc($title) . '</title><style>';
    echo 'body{margin:0;background:#f1f5f9;color:#172033;font:15px Tahoma,Arial,sans-serif;line-height:2;padding:24px}';
    echo '.wrap{max-width:760px;margin:4vh auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:28px;box-shadow:0 12px 40px #0f172a0c}';
    echo 'h1{font-size:22px;margin:0 0 8px}.muted{color:#64748b;font-size:13px}.notice{padding:12px 14px;border-radius:10px;background:#eff6ff;margin:14px 0}';
    echo '.error{background:#fef2f2;color:#991b1b}.ok{background:#ecfdf5;color:#065f46}label{display:block;font-weight:bold;margin:12px 0 4px}input{width:100%;box-sizing:border-box;padding:11px 12px;border:1px solid #cbd5e1;border-radius:9px;font:inherit}button{margin-top:20px;background:#1d4ed8;color:#fff;border:0;border-radius:9px;padding:12px 22px;font:inherit;cursor:pointer}button:disabled{opacity:.5;cursor:not-allowed}.grid{display:grid;grid-template-columns:1fr 1fr;gap:0 14px}.small{font-size:12px;color:#64748b}code{direction:ltr;display:inline-block;background:#f1f5f9;padding:1px 5px;border-radius:4px}ul{padding-right:22px}@media(max-width:600px){.grid{grid-template-columns:1fr}.wrap{padding:20px}}';
    echo '</style></head><body><main class="wrap"><h1>' . esc($title) . '</h1>' . $content . '</main></body></html>';
    exit;
}

function app_tables_from_schema(string $schema): array
{
    preg_match_all('/CREATE\\s+TABLE\\s+(?:IF\\s+NOT\\s+EXISTS\\s+)?`?([A-Za-z0-9_]+)`?/i', $schema, $matches);
    return array_values(array_unique($matches[1] ?? []));
}

$locked = is_file(CONFIG_FILE) || is_file(__DIR__ . '/config/.installed');
if ($locked) {
    http_response_code(404);
    render_page('نصب سامانه', '<div class="notice ok">سامانه قبلاً پیکربندی شده است. نصب‌کننده دیگر قابل استفاده نیست.</div><p>برای امنیت، فایل <code>install.php</code> را از File Manager حذف کنید.</p>');
}

if (PHP_VERSION_ID < 80300 || !extension_loaded('pdo_mysql')) {
    http_response_code(500);
    render_page('پیش‌نیازهای نصب', '<div class="notice error">برای نصب به PHP نسخه 8.3 یا بالاتر و افزونه PDO MySQL نیاز است. این موارد را از MultiPHP Manager و Select PHP Version بررسی کنید.</div>');
}

if (!is_file(INSTALL_TOKEN_FILE)) {
    http_response_code(403);
    render_page('فعال‌سازی نصب‌کننده', '<div class="notice error">فایل امن‌ساز نصب پیدا نشد.</div><p>در File Manager کنار فایل <code>install.php</code> یک فایل متنی با نام دقیق <code>install.token</code> بسازید و یک رمز تصادفی حداقل ۳۲ نویسه‌ای داخل آن قرار دهید. این مقدار را در Git یا پیام عمومی قرار ندهید.</p><p>می‌توانید از مولد رمز یک مدیر رمزعبور برای ساخت یک مقدار تصادفی طولانی استفاده کنید. سپس صفحه را دوباره بارگذاری کنید.</p>');
}

$installToken = trim((string) @file_get_contents(INSTALL_TOKEN_FILE));
if (strlen($installToken) < 32) {
    http_response_code(403);
    render_page('فعال‌سازی نصب‌کننده', '<div class="notice error">محتوای install.token باید حداقل ۳۲ نویسه تصادفی داشته باشد. آن را در File Manager اصلاح کنید.</div>');
}

$_SESSION['installer_csrf'] ??= bin2hex(random_bytes(32));
$error = '';
$success = false;
$dbHost = 'localhost';
$dbName = '';
$dbUser = '';
$adminUser = 'admin';
$sellerName = '';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!$isHttps) fail_install('نصب فقط از طریق HTTPS مجاز است. ابتدا SSL دامنه را فعال و صفحه را با https باز کنید.');
        $csrf = (string) ($_POST['csrf'] ?? '');
        if ($csrf === '' || !hash_equals((string) $_SESSION['installer_csrf'], $csrf)) fail_install('نشست نصب معتبر نیست. صفحه را تازه‌سازی کنید.');
        $postedToken = (string) ($_POST['install_token'] ?? '');
        if (!hash_equals($installToken, $postedToken)) fail_install('کلید نصب صحیح نیست. مقدار فایل install.token را وارد کنید.');

        $dbHost = trim((string) ($_POST['db_host'] ?? 'localhost'));
        $dbName = trim((string) ($_POST['db_name'] ?? ''));
        $dbUser = trim((string) ($_POST['db_user'] ?? ''));
        $dbPass = (string) ($_POST['db_pass'] ?? '');
        $adminUser = trim((string) ($_POST['admin_user'] ?? 'admin'));
        $adminPass = (string) ($_POST['admin_pass'] ?? '');
        $adminPassConfirm = (string) ($_POST['admin_pass_confirm'] ?? '');
        $sellerName = trim((string) ($_POST['seller_name'] ?? ''));

        if (!preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $dbHost)) fail_install('مقدار میزبان دیتابیس نامعتبر است.');
        foreach ([$dbName, $dbUser] as $identifier) {
            if ($identifier === '' || strlen($identifier) > 128 || preg_match('/[\x00-\x20;]/', $identifier)) fail_install('نام دیتابیس یا کاربر دیتابیس نامعتبر است.');
        }
        if ($dbPass === '' || strlen($dbPass) > 1024) fail_install('رمز دیتابیس را وارد کنید.');
        if (!preg_match('/^[A-Za-z0-9_.-]{3,60}$/', $adminUser)) fail_install('نام مدیر باید ۳ تا ۶۰ نویسه و شامل حروف انگلیسی، عدد، نقطه، خط تیره یا زیرخط باشد.');
        if (strlen($adminPass) < 12 || strlen($adminPass) > 4096) fail_install('رمز مدیر باید حداقل ۱۲ نویسه داشته باشد.');
        if (!hash_equals($adminPass, $adminPassConfirm)) fail_install('تکرار رمز مدیر مطابقت ندارد.');
        if (strlen($sellerName) > 570) fail_install('نام فروشنده بیش از حد طولانی است.');

        if (!is_dir(__DIR__ . '/config') || !is_writable(__DIR__ . '/config')) fail_install('پوشه config قابل نوشتن نیست. در File Manager مالکیت و مجوز پوشه را بررسی کنید.');
        if (!is_file(SCHEMA_FILE) || !is_readable(SCHEMA_FILE)) fail_install('فایل sql/schema.sql پیدا نشد یا قابل خواندن نیست.');

        $dsn = 'mysql:host=' . $dbHost . ';dbname=' . $dbName . ';charset=utf8mb4';
        $pdo = new PDO($dsn, $dbUser, $dbPass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        $serverVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
        $isMariaDb = stripos($serverVersion, 'mariadb') !== false;
        $versionMatch = [];
        if ($isMariaDb) {
            preg_match('/([0-9]+\.[0-9]+\.[0-9]+)-MariaDB/i', $serverVersion, $versionMatch);
            $minimumVersion = '10.5.0';
            $engineLabel = 'MariaDB 10.5 یا بالاتر';
        } else {
            preg_match('/^([0-9]+\.[0-9]+\.[0-9]+)/', $serverVersion, $versionMatch);
            $minimumVersion = '8.0.16'; // CHECK constraints are enforced from MySQL 8.0.16.
            $engineLabel = 'MySQL 8.0.16 یا بالاتر';
        }
        if (empty($versionMatch[1]) || version_compare($versionMatch[1], $minimumVersion, '<')) {
            fail_install('نسخه دیتابیس پشتیبانی نمی‌شود؛ حداقل نسخه موردنیاز ' . $engineLabel . ' است. نسخه شناسایی‌شده: ' . $serverVersion);
        }

        $schema = (string) file_get_contents(SCHEMA_FILE);
        $expectedTables = app_tables_from_schema($schema);
        if (count($expectedTables) < 10) fail_install('ساختار فایل Schema کامل یا قابل تشخیص نیست.');

        $existingTables = $pdo->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);
        $existingNames = array_map(static fn(array $row): string => (string) $row[0], $existingTables);
        $unexpected = array_values(array_diff($existingNames, $expectedTables));
        if ($unexpected !== []) fail_install('دیتابیس انتخاب‌شده خالی نیست و جدول‌های دیگری دارد. برای نصب، یک دیتابیس تازه و خالی بسازید.');

        foreach ($existingNames as $table) {
            $safeTable = str_replace('`', '``', $table);
            $count = (int) $pdo->query('SELECT COUNT(*) FROM `' . $safeTable . '`')->fetchColumn();
            if ($count > 0 && $table !== 'users') fail_install('جدول ' . $table . ' دارای اطلاعات است؛ نصب روی دیتابیس دارای داده انجام نمی‌شود.');
            if ($table === 'users' && $count > 1) fail_install('جدول کاربران بیش از یک رکورد دارد؛ نصب خودکار متوقف شد.');
        }

        $statements = split_sql_statements($schema);
        foreach ($statements as $statement) {
            if (preg_match('/CREATE\\s+TABLE\\s+(?:IF\\s+NOT\\s+EXISTS\\s+)?`?([A-Za-z0-9_]+)`?/i', $statement, $match)) {
                $tableName = $match[1];
                if (in_array($tableName, $existingNames, true)) continue;
            }
            $pdo->exec($statement);
        }

        $profile = $pdo->prepare("INSERT INTO company_profile (id, company_name, updated_at) VALUES (1, ?, NOW()) ON DUPLICATE KEY UPDATE company_name = IF(company_name = '', VALUES(company_name), company_name)");
        $profile->execute([$sellerName]);

        $usersCount = (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
        if ($usersCount === 0) {
            $insert = $pdo->prepare("INSERT INTO users (username,password_hash,role,is_active,created_at) VALUES (?,?,'admin',1,NOW())");
            $insert->execute([$adminUser, password_hash($adminPass, PASSWORD_DEFAULT)]);
        } else {
            $find = $pdo->prepare('SELECT username,password_hash,role,is_active FROM users WHERE username=? LIMIT 1');
            $find->execute([$adminUser]);
            $existingAdmin = $find->fetch();
            if (!$existingAdmin || $existingAdmin['role'] !== 'admin' || (int) $existingAdmin['is_active'] !== 1 || !password_verify($adminPass, (string) $existingAdmin['password_hash'])) {
                fail_install('یک مدیر از اجرای قبلی نصب‌کننده وجود دارد. برای ادامه بازیابی، همان نام کاربری و رمز مدیر قبلی را وارد کنید.');
            }
        }

        $config = [
            'db_host' => $dbHost,
            'db_name' => $dbName,
            'db_user' => $dbUser,
            'db_pass' => $dbPass,
            'api_token' => '',
            'timezone' => 'Asia/Tehran',
            'seller' => [
                'name' => $sellerName,
                'national_id' => '',
                'economic_code' => '',
                'address' => '',
                'phone' => '',
            ],
        ];
        $configPhp = "<?php\ndeclare(strict_types=1);\n\nreturn " . var_export($config, true) . ";\n";
        $tempConfig = CONFIG_FILE . '.tmp-' . bin2hex(random_bytes(6));
        if (file_put_contents($tempConfig, $configPhp, LOCK_EX) === false) fail_install('ذخیره تنظیمات انجام نشد. مجوز نوشتن پوشه config را بررسی کنید.');
        @chmod($tempConfig, 0600);
        if (!@rename($tempConfig, CONFIG_FILE)) {
            @unlink($tempConfig);
            fail_install('امکان ثبت نهایی فایل تنظیمات وجود ندارد.');
        }
        @chmod(CONFIG_FILE, 0600);
        @file_put_contents(__DIR__ . '/config/.installed', "installed\n", LOCK_EX);
        @chmod(__DIR__ . '/config/.installed', 0600);
        @unlink(INSTALL_TOKEN_FILE);
        unset($_SESSION['installer_csrf']);
        session_regenerate_id(true);
        $success = true;
        @unlink(__FILE__);
    } catch (Throwable $e) {
        error_log('Invoice installer error: ' . $e->getMessage());
        $error = $e instanceof InstallerException ? $e->getMessage() : 'نصب انجام نشد. اطلاعات اتصال دیتابیس و گزارش خطای PHP را بررسی کنید.';
    }
}

if ($success) {
    render_page('نصب با موفقیت انجام شد', '<div class="notice ok">ساختار دیتابیس، حساب مدیر و فایل تنظیمات ایجاد شدند.</div><ul><li>نام کاربری مدیر: <strong>' . esc($adminUser) . '</strong></li><li>رمز مدیر همان رمزی است که در فرم وارد کردید.</li><li>توکن نصب حذف و نصب‌کننده قفل شد.</li></ul><p>اکنون وارد سامانه شوید: <a href="login.php">صفحه ورود</a></p><div class="notice">اگر فایل <code>install.php</code> هنوز در File Manager وجود دارد، آن را دستی حذف کنید. فایل <code>install.token</code> نیز باید حذف شده باشد.</div>');
}

$disabled = !$isHttps;
$content = '<p class="muted">نصب امن یک‌باره برای PHP 8.3 و MySQL 8.0.16+ یا MariaDB 10.5+. این نصب‌کننده فقط دیتابیس خالی را می‌پذیرد و هیچ جدول یا اطلاعات موجودی را حذف نمی‌کند.</p>';
if (!$isHttps) $content .= '<div class="notice error">این صفحه با HTTP باز شده است. ابتدا SSL دامنه را فعال کنید و سپس از آدرس HTTPS استفاده کنید. ارسال اطلاعات روی HTTP غیرفعال است.</div>';
if ($error !== '') $content .= '<div class="notice error">' . esc($error) . '</div>';
$content .= '<form method="post" autocomplete="off">';
$content .= '<input type="hidden" name="csrf" value="' . esc((string) $_SESSION['installer_csrf']) . '">';
$content .= '<label>کلید یک‌بارمصرف نصب</label><input type="password" name="install_token" required autocomplete="off"><p class="small">همان مقدار تصادفی ذخیره‌شده در فایل install.token</p>';
$content .= '<h2>اتصال دیتابیس</h2><div class="grid">';
$content .= '<div><label>Database Host</label><input name="db_host" value="' . esc($dbHost) . '" required></div>';
$content .= '<div><label>Database Name</label><input name="db_name" value="' . esc($dbName) . '" required></div>';
$content .= '<div><label>Database User</label><input name="db_user" value="' . esc($dbUser) . '" required></div>';
$content .= '<div><label>Database Password</label><input type="password" name="db_pass" required autocomplete="new-password"></div></div>';
$content .= '<h2>حساب مدیر اولیه</h2><div class="grid">';
$content .= '<div><label>نام کاربری مدیر</label><input name="admin_user" value="' . esc($adminUser) . '" minlength="3" maxlength="60" required></div>';
$content .= '<div><label>نام فروشنده (اختیاری)</label><input name="seller_name" value="' . esc($sellerName) . '"></div>';
$content .= '<div><label>رمز عبور مدیر</label><input type="password" name="admin_pass" minlength="12" maxlength="4096" required autocomplete="new-password"></div>';
$content .= '<div><label>تکرار رمز عبور مدیر</label><input type="password" name="admin_pass_confirm" minlength="12" maxlength="4096" required autocomplete="new-password"></div></div>';
$content .= '<div class="notice">دیتابیس باید تازه و خالی باشد. رمز مدیر حداقل ۱۲ نویسه داشته باشد. رمزها در این صفحه ذخیره یا در گزارش‌ها ثبت نمی‌شوند.</div>';
$content .= '<button type="submit"' . ($disabled ? ' disabled' : '') . '>بررسی و نصب سامانه</button></form>';
render_page('نصب سامانه فاکتور', $content);
