<?php
declare(strict_types=1);

$privateDir=getenv('INVOICE_APP_PRIVATE') ?: dirname(__DIR__);
foreach (['Money','InvoiceValidationException','InvoiceCalculator','PaymentStatus','DocumentNumber','InvoiceService'] as $class) require $privateDir.'/src/'.$class.'.php';
use Invoice\{Money,InvoiceService,InvoiceCalculator,InvoiceValidationException};

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(array $data,int $status=200): never { http_response_code($status); echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE); exit; }
require_once $privateDir . '/config/load.php';
try {
    $cfg = invoice_load_config($privateDir);
} catch (Throwable $e) {
    error_log('Invoice API configuration error: ' . $e->getMessage());
    respond(['error' => 'configuration_error'], 500);
}
date_default_timezone_set($cfg['timezone']??'Asia/Tehran');
$token = getenv('ADMIN_TOKEN') ?: (string)($cfg['api_token'] ?? '');
if (!preg_match('/\A[a-fA-F0-9]{64}\z/', $token)) {
    $token = ''; // API stays disabled until a strong, generated token is configured.
}
$auth=$_SERVER['HTTP_AUTHORIZATION']??'';
if ($token==='' || !hash_equals('Bearer '.$token,$auth)) respond(['error'=>'unauthorized'],401);
if (($_SERVER['REQUEST_METHOD']??'GET')==='OPTIONS') respond(['error'=>'method_not_allowed'],405);
if ((int)($_SERVER['CONTENT_LENGTH']??0)>1_048_576) respond(['error'=>'request_too_large'],413);
$path=trim((string)(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)??''),'/');
$endpoint=(string)($_GET['r']??basename($path));
$httpMethod=$_SERVER['REQUEST_METHOD']??'GET';
$readOnlyEndpoints=['status','invoice','customer-credit'];
$writeEndpoints=['calculate','issue','convert-proforma','pay','apply-credit','replace-credit-with-payment','cancel','refund-credit','reverse-payment'];
if (in_array($endpoint,$readOnlyEndpoints,true) && $httpMethod!=='GET') respond(['error'=>'method_not_allowed'],405);
if ($endpoint==='customers' && !in_array($httpMethod,['GET','POST'],true)) respond(['error'=>'method_not_allowed'],405);
if ($endpoint==='invoices' && !in_array($httpMethod,['GET','POST'],true)) respond(['error'=>'method_not_allowed'],405);
if (in_array($endpoint,$writeEndpoints,true) && $httpMethod!=='POST') respond(['error'=>'method_not_allowed'],405);
if (!in_array($endpoint,array_merge($readOnlyEndpoints,['customers','invoices','calculate','issue','convert-proforma','pay','apply-credit','replace-credit-with-payment','cancel','refund-credit','reverse-payment']),true)) respond(['error'=>'not_found'],404);
$raw=file_get_contents('php://input', false, null, 0, 1_048_577) ?: '{}';
if (strlen($raw)>1_048_576) respond(['error'=>'request_too_large'],413);
$input=json_decode($raw,true);
if (!is_array($input)) respond(['error'=>'invalid_json'],400);

try {
    if ($endpoint==='calculate') {
        if (!is_array($input['lines']??null)) throw new InvoiceValidationException('ساختار ردیف‌های فاکتور نامعتبر است.');
        $result=(new InvoiceCalculator())->calculate($input['lines'],Money::parseAmount($input['global_discount']??0,'تخفیف کلی'),Money::parseAmount($input['extra_cost']??0,'هزینه جانبی'));
        respond($result);
    }
    $dsn=getenv('DB_DSN') ?: "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4";
    $db=new PDO($dsn,$cfg['db_user'],$cfg['db_pass'],[
        PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES=>false,
    ]);
    // API bearer tokens are not tied to a specific user; do not falsely attribute
    // API actions to an arbitrary first administrator in the audit log.
    $actorId = null;
    $service=new InvoiceService($db,$actorId,$cfg['seller']??[]);
    $id=static fn(): int => filter_var($input['id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]) ?: throw new InvoiceValidationException('شناسه نامعتبر است.');
    $amount=static fn(string $key): int => Money::parseAmount($input[$key]??null,'مبلغ');

    if ($endpoint==='customers' && $httpMethod==='GET') {
        $q=trim((string)($_GET['q']??'')); $limit=max(1,min(100,(int)($_GET['limit']??50)));
        $st=$db->prepare("SELECT id,name,mobile,national_id,email,is_active,created_at FROM customers WHERE is_active=1 AND (name LIKE ? OR mobile LIKE ?) ORDER BY name LIMIT $limit");
        $like='%'.$q.'%'; $st->execute([$like,$like]); respond(['customers'=>$st->fetchAll()]);
    }
    if ($endpoint==='invoices' && $httpMethod==='GET') {
        $limit=max(1,min(100,(int)($_GET['limit']??50))); $state=(string)($_GET['state']??'');
        if ($state!=='' && !in_array($state,['draft','issued','cancelled'],true)) throw new InvoiceValidationException('فیلتر وضعیت نامعتبر است.');
        if ($state==='') $st=$db->query('SELECT id,doc_type,number,customer_id,state,grand_total,issued_at,created_at FROM invoices ORDER BY id DESC LIMIT '.$limit);
        else { $st=$db->prepare('SELECT id,doc_type,number,customer_id,state,grand_total,issued_at,created_at FROM invoices WHERE state=? ORDER BY id DESC LIMIT '.$limit); $st->execute([$state]); }
        respond(['invoices'=>$st->fetchAll()]);
    }
    if ($endpoint==='invoice') {
        $invoiceId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: 0;
        if ($invoiceId<1) throw new InvoiceValidationException('شناسه فاکتور نامعتبر است.');
        $st=$db->prepare('SELECT * FROM invoices WHERE id=?'); $st->execute([$invoiceId]); $invoice=$st->fetch();
        if (!$invoice) throw new InvoiceValidationException('فاکتور پیدا نشد.');
        $items=$db->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id'); $items->execute([$invoiceId]);
        respond(['invoice'=>$invoice,'items'=>$items->fetchAll(),'payment_status'=>$service->status($invoiceId)]);
    }
    if ($endpoint==='customer-credit') {
        $customerId=filter_input(INPUT_GET,'customer_id',FILTER_VALIDATE_INT) ?: 0;
        if ($customerId<1) throw new InvoiceValidationException('شناسه مشتری نامعتبر است.');
        $exists=$db->prepare('SELECT id FROM customers WHERE id=?'); $exists->execute([$customerId]);
        if (!$exists->fetchColumn()) throw new InvoiceValidationException('مشتری پیدا نشد.');
        respond(['customer_id'=>$customerId,'credit_balance'=>$service->creditBalance($customerId)]);
    }

    switch ($endpoint) {
        case 'customers':
            $name=trim((string)($input['name']??''));
            if ($name==='' || invoice_text_length($name)>190) throw new InvoiceValidationException('نام مشتری الزامی است و حداکثر ۱۹۰ نویسه دارد.');
            $mobile=trim((string)($input['mobile']??'')); $nationalId=trim((string)($input['national_id']??'')); $email=trim((string)($input['email']??''));
            if (invoice_text_length($mobile)>30 || invoice_text_length($nationalId)>20 || invoice_text_length($email)>190 || invoice_text_length((string)($input['postal_code']??''))>20 || invoice_text_length(trim((string)($input['address']??'')))>2000) throw new InvoiceValidationException('یکی از اطلاعات مشتری بیش از حد مجاز طولانی است.');
            if ($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new InvoiceValidationException('ایمیل مشتری معتبر نیست.');
            $db->beginTransaction();
            try {
                $db->prepare('INSERT INTO customers (name,mobile,national_id,email,address,postal_code,created_at) VALUES (?,?,?,?,?,?,?)')->execute([$name,$mobile?:null,$nationalId?:null,$email?:null,trim((string)($input['address']??'')),trim((string)($input['postal_code']??''))?:null,date('Y-m-d H:i:s')]);
                $customerId=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,?)')->execute([$actorId>0?$actorId:null,'create','customer',$customerId,json_encode(['name'=>$name],JSON_UNESCAPED_UNICODE),date('Y-m-d H:i:s')]);
                $db->commit();
            } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
            respond(['id'=>$customerId],201);
        case 'invoices':
            if (!is_array($input['lines']??null)) throw new InvoiceValidationException('ساختار ردیف‌های فاکتور نامعتبر است.');
            $customerId=filter_var($input['customer_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$customerId) throw new InvoiceValidationException('شناسه مشتری نامعتبر است.');
            $newId=$service->createDraft((int)$customerId,$input['lines']??[],Money::parseAmount($input['global_discount']??0),Money::parseAmount($input['extra_cost']??0),(string)($input['type']??'INV'),isset($input['notes'])?(string)$input['notes']:null);
            respond(['id'=>$newId],201);
        case 'issue': respond(['number'=>$service->issue($id())]);
        case 'convert-proforma': respond(['id'=>$service->convertProformaToInvoice($id())],201);
        case 'pay':
            $result=$service->pay($id(),$amount('amount'),(string)($input['method']??'cash'),isset($input['tracking_code'])?(string)$input['tracking_code']:null,isset($input['idempotency_key'])?(string)$input['idempotency_key']:null);
            respond($result,201);
        case 'apply-credit': $service->applyCredit($id(),$amount('amount'),isset($input['idempotency_key'])?(string)$input['idempotency_key']:null); respond(['ok'=>true]);
        case 'replace-credit-with-payment':
            $newPaymentId=$service->replaceCreditWithPayment($id(),$amount('amount'),(string)($input['method']??'cash'),isset($input['tracking_code'])?(string)$input['tracking_code']:null,isset($input['idempotency_key'])?(string)$input['idempotency_key']:null);
            respond(['payment_id'=>$newPaymentId],201);
        case 'cancel': $service->cancel($id(),(string)($input['reason']??''),is_array($input['settlements']??null)?$input['settlements']:[]); respond(['ok'=>true]);
        case 'refund-credit':
            $customerId=filter_var($input['customer_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$customerId) throw new InvoiceValidationException('شناسه مشتری نامعتبر است.');
            $service->refundCredit((int)$customerId,$amount('amount'),(string)($input['method']??'bank_transfer'),(string)($input['reason']??''),isset($input['idempotency_key'])?(string)$input['idempotency_key']:null); respond(['ok'=>true]);
        case 'reverse-payment':
            $paymentId=filter_var($input['payment_id']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$paymentId) throw new InvoiceValidationException('شناسه پرداخت نامعتبر است.');
            $service->reversePayment((int)$paymentId,$amount('amount'),(string)($input['method']??'bank_transfer'),(string)($input['reason']??''),isset($input['idempotency_key'])?(string)$input['idempotency_key']:null); respond(['ok'=>true]);
        case 'status':
            $statusId=filter_input(INPUT_GET,'id',FILTER_VALIDATE_INT) ?: (int)($input['id']??0);
            if ($statusId<1) throw new InvoiceValidationException('شناسه نامعتبر است.');
            respond($service->status($statusId));
        default: respond(['error'=>'not_found'],404);
    }
} catch (InvoiceValidationException $e) {
    respond(['error'=>$e->getMessage()],422);
} catch (PDOException $e) {
    error_log('Invoice API database error: '.$e->getMessage());
    respond(['error'=>'database_error'],500);
} catch (Throwable $e) {
    error_log('Invoice API error: '.$e->getMessage());
    respond(['error'=>'server_error'],500);
}
