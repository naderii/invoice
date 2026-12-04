<?php
declare(strict_types=1);
require __DIR__.'/bootstrap.php';
require_once app_private_dir().'/src/Money.php';
require_once app_private_dir().'/src/InvoiceValidationException.php';
require_once app_private_dir().'/src/InvoiceCalculator.php';
require_once app_private_dir().'/src/DocumentNumber.php';
require_once app_private_dir().'/src/PersianText.php';
require_once app_private_dir().'/src/InvoiceView.php';
require_once app_private_dir().'/src/PaymentStatus.php';
require_once app_private_dir().'/src/InvoiceService.php';
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('Cache-Control: no-store, private');
header('Referrer-Policy: no-referrer');
$token=is_string($_GET['token']??null)?(string)$_GET['token']:'';
if(!preg_match('/\A[a-f0-9]{64}\z/',$token)){http_response_code(404);exit('لینک معتبر نیست یا منقضی شده است.');}
$q=db()->prepare('SELECT t.id AS share_id,i.*,c.name AS customer_name,c.mobile AS customer_mobile,c.national_id AS customer_national_id,c.address AS customer_address FROM invoice_share_tokens t INNER JOIN invoices i ON i.id=t.invoice_id INNER JOIN customers c ON c.id=i.customer_id WHERE t.token_hash=? AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at>NOW()) LIMIT 1');
$q->execute([hash('sha256',$token)]);$inv=$q->fetch(PDO::FETCH_ASSOC);
if(!$inv || $inv['state']!=='issued'){http_response_code(404);exit('لینک معتبر نیست یا منقضی شده است.');}
db()->prepare('UPDATE invoice_share_tokens SET last_viewed_at=NOW(),view_count=view_count+1 WHERE id=?')->execute([(int)$inv['share_id']]);
$it=db()->prepare('SELECT * FROM invoice_items WHERE invoice_id=? ORDER BY sort_order,id');$it->execute([(int)$inv['id']]);$items=$it->fetchAll(PDO::FETCH_ASSOC);
$customerSnap=json_decode((string)($inv['customer_snapshot']??''),true)?:[];$seller=json_decode((string)($inv['seller_snapshot']??''),true)?:[];
$service=new Invoice\InvoiceService(db(),null,$seller);$status=$service->status((int)$inv['id']);
$type=(string)$inv['doc_type'];$docLabel=$type==='PRO'?'پیش‌فاکتور':($type==='OFF'?'فاکتور غیررسمی':'فاکتور رسمی');
$dateFmt=static function(?string $v):string{return $v?date('Y/m/d H:i',strtotime($v)):'—';};
?><!doctype html><html lang="fa" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow,noarchive"><title><?=h($docLabel)?> | مشاهده فاکتور</title><link rel="stylesheet" href="assets/doc.css?v=<?=rawurlencode(app_version())?>"><style>body{background:#f3f6fb;padding:20px}.share-wrap{max-width:1000px;margin:auto}.share-note{text-align:center;color:#536176;margin:0 auto 14px;font:14px sans-serif}@media print{body{padding:0;background:#fff}.share-note{display:none}}</style></head><body><main class="share-wrap"><p class="share-note">این لینک فقط برای مشاهده همین سند صادر شده است. از بازنشر آن خودداری کنید.</p><?=Invoice\InvoiceView::render($inv,$items,$seller,$customerSnap,$status,'classic',$docLabel,$dateFmt)?></main></body></html>
