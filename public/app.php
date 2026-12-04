<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once app_private_dir() . '/src/Security/AccessControl.php';
require_login(false);
$private=app_private_dir();
foreach (['Money','InvoiceValidationException','InvoiceCalculator','PaymentStatus','DocumentNumber','PersianText','InvoiceView','InvoiceService'] as $class) require_once $private.'/src/'.$class.'.php';
use Invoice\{Money,InvoiceService,InvoiceValidationException,InvoiceView};
$db=db(); $cfg=app_config();
$profileRow=$db->query('SELECT * FROM company_profile WHERE id=1')->fetch() ?: [];
$sellerProfile = array_merge((array)($cfg['seller'] ?? []), $profileRow);
$actor=(int)($_SESSION['uid']??0); $svc=new InvoiceService($db,$actor,$sellerProfile);
function go(string $url): never {
    // Only permit local application routes; never reflect arbitrary Location headers.
    if (!preg_match('/\\Aapp\\.php(?:\\?[A-Za-z0-9_=&%.-]*)?\\z/', $url)) {
        $url = 'app.php';
    }
    header('Location: ' . $url);
    exit;
}
function money_fa(int|string $n): string { return number_format((int)$n,0,'.',','); }
function quantity_format(int $milli): string { $whole=intdiv($milli,1000); $fraction=$milli%1000; return $fraction===0?(string)$whole:$whole.'.'.rtrim(str_pad((string)$fraction,3,'0',STR_PAD_LEFT),'0'); }
function invoice_date_fa(?string $value): string {
    if (!$value) return '—';
    try { $d=new DateTimeImmutable($value,new DateTimeZone('Asia/Tehran')); } catch (Throwable) { return $value; }
    $gy=(int)$d->format('Y'); $gm=(int)$d->format('n'); $gd=(int)$d->format('j');
    $gdm=[0,31,59,90,120,151,181,212,243,273,304,334]; $gy2=$gm>2?$gy+1:$gy;
    $days=355666+365*$gy+intdiv($gy2+3,4)-intdiv($gy2+99,100)+intdiv($gy2+399,400)+$gd+$gdm[$gm-1];
    $jy=-1595+33*intdiv($days,12053); $days%=12053; $jy+=4*intdiv($days,1461); $days%=1461;
    if($days>365){$jy+=intdiv($days-1,365);$days=($days-1)%365;}
    if($days<186){$jm=1+intdiv($days,31);$jd=1+($days%31);}else{$days-=186;$jm=7+intdiv($days,30);$jd=1+($days%30);}
    return sprintf('%04d/%02d/%02d - %s',$jy,$jm,$jd,$d->format('H:i'));
}
function flash_set(string $m,string $type='ok'): void { $_SESSION['flash']=['m'=>$m,'t'=>$type]; }
function field(string $name,string $label,string $value='',string $type='text'): void { echo '<label>'.h($label).'<input type="'.h($type).'" name="'.h($name).'" value="'.h($value).'"></label>'; }
$action=(string)($_POST['action']??'');
require_once $private . '/src/Http/UserManagementHandler.php';
require_once $private . '/src/Http/PostActionHandler.php';
require_once $private . '/src/ReadModel/Pagination.php';
require_once $private . '/src/ReadModel/Queries/CustomerPageQueries.php';
require_once $private . '/src/ReadModel/Queries/CatalogPageQueries.php';
require_once $private . '/src/ReadModel/Queries/DashboardPageQueries.php';
require_once $private . '/src/ReadModel/Queries/ReportPageQueries.php';
require_once $private . '/src/ReadModel/Queries/InvoicePageQueries.php';
require_once $private . '/src/ReadModel/Queries/UsersPageQueries.php';
require_once $private . '/src/ReadModel/PageDataLoader.php';
require_once $private . '/src/Http/PageController.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    InvoicePostActionHandler::handle($db, $svc, $profileRow, $actor, $action);
}

$flash=$_SESSION['flash']??null; unset($_SESSION['flash']);
$active=['home'=>'داشبورد','reports'=>'گزارش‌های مالی','customers'=>'مشتریان','catalog'=>'کالاها و خدمات','new'=>'سند جدید','invoices'=>'فاکتورها','invoice'=>'جزئیات سند','settings'=>'اطلاعات فروشنده','users'=>'مدیریت کاربران'];
$pageDataLoader = new InvoicePageDataLoader($db, $svc, $cfg, $profileRow);
$pageController = new InvoicePageController($pageDataLoader);
$pageContext = $pageController->prepare($_GET);
$pagePermission = InvoiceAccessControl::pagePermission((string)$pageContext['page']);
if ($pagePermission === null) { http_response_code(404); exit('صفحه درخواستی معتبر نیست.'); }
if ((string)$pageContext['page'] === 'users') {
    if (!InvoiceAccessControl::has($db,$actor,'users.manage') && !InvoiceAccessControl::has($db,$actor,'roles.manage')) { http_response_code(403); exit('برای مشاهده این بخش مجوز کافی ندارید.'); }
} else { InvoiceAccessControl::require($db, $pagePermission); }
if (in_array((string)$pageContext['page'], ['new','edit'], true)) {
    InvoiceAccessControl::require($db, 'customers.view');
    InvoiceAccessControl::require($db, 'catalog.view');
}
extract($pageContext, EXTR_SKIP);
$export=(string)($_GET['export']??'');
if($page==='reports' && $export==='invoices'){
    require_once $private . '/src/Http/InvoiceReportCsvExporter.php';
    (new InvoiceReportCsvExporter($db))->export($rangeStart, $rangeEnd, $reportFrom, $reportTo);
}
extract($pageController->load($pageContext, $_GET), EXTR_SKIP);
if ($page === 'invoice' && InvoiceAccessControl::has($db, $actor, 'invoices.share')) {
    $shareQuery=$db->prepare('SELECT expires_at,created_at,view_count FROM invoice_share_tokens WHERE invoice_id=? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY id DESC LIMIT 1');
    $shareQuery->execute([(int)($_GET['id']??0)]); $activeShare=$shareQuery->fetch(PDO::FETCH_ASSOC) ?: null;
} else { $activeShare=null; }
?><!doctype html><html lang="fa" dir="rtl" data-app-version="<?=h(app_version())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=h($active[$page]??'سامانه فاکتور')?> | سامانه فاکتور</title>
<meta name="theme-color" content="#172554">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="فاکتور">
<link rel="manifest" href="manifest.webmanifest">
<link rel="apple-touch-icon" href="assets/pwa/icon-192.png">
<link rel="icon" type="image/png" sizes="192x192" href="assets/pwa/icon-192.png">
<link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>">
<link rel="stylesheet" href="assets/doc.css?v=<?=rawurlencode(app_version())?>">
<link rel="stylesheet" href="assets/mobile.css?v=<?=rawurlencode(app_version())?>"></head><body><div class="shell"><aside class="side"><div class="brand">سامانه صدور فاکتور<small>مدیریت مالی و اسناد فروش</small></div><nav class="nav">
<?php if(InvoiceAccessControl::has($db,$actor,'dashboard.view')):?><a class="<?= $page==='home'?'active':''?>" href="app.php">◫ &nbsp; داشبورد</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'reports.view')):?><a class="<?= $page==='reports'?'active':''?>" href="app.php?page=reports">▥ &nbsp; گزارش‌های مالی</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'customers.view')):?><a class="<?= $page==='customers'?'active':''?>" href="app.php?page=customers">♙ &nbsp; مشتریان</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'catalog.view')):?><a class="<?= $page==='catalog'?'active':''?>" href="app.php?page=catalog">▦ &nbsp; کالاها و خدمات</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a class="<?= in_array($page,['new','edit'],true)?'active':''?>" href="app.php?page=new">＋ &nbsp; ایجاد سند</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'invoices.view')):?><a class="<?= in_array($page,['invoices','invoice'],true)?'active':''?>" href="app.php?page=invoices">▤ &nbsp; فاکتورها و پیش‌فاکتورها</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'settings.manage')):?><a class="<?= $page==='settings'?'active':''?>" href="app.php?page=settings">⚙ &nbsp; اطلاعات فروشنده</a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'users.manage') || InvoiceAccessControl::has($db,$actor,'roles.manage')):?><a class="<?= $page==='users'?'active':''?>" href="app.php?page=users">♙ &nbsp; مدیریت کاربران</a><?php endif?></nav><div class="sidefoot">نسخه <?=h(app_version())?><br>مبالغ بر حسب تومان</div></aside><main class="main"><header class="top"><div><h1><?=h($active[$page]??'سامانه فاکتور')?></h1><div class="muted">مدیریت ساده و متمرکز اسناد مالی</div></div><div class="user"><?=h((string)(($_SESSION['full_name']??'')?:$_SESSION['username']))?> <form method="post" action="logout.php" class="no-print" style="display:inline"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><button class="btn gray sm">خروج</button></form></div></header>
<?php if($flash):?><div class="flash <?=($flash['t']??'')==='err'?'err':''?>"><?=h($flash['m'])?></div><?php endif?>
<?php if($page==='home'): require dirname(__DIR__) . '/views/pages/home.php'; elseif($page==='reports'): require dirname(__DIR__) . '/views/pages/reports.php'; elseif($page==='customers'): require dirname(__DIR__) . '/views/pages/customers.php'; elseif($page==='catalog'): require dirname(__DIR__) . '/views/pages/catalog.php'; elseif($page==='settings'): require dirname(__DIR__) . '/views/pages/settings.php'; elseif($page==='users'): require dirname(__DIR__) . '/views/pages/users.php'; elseif($page==='new'): require dirname(__DIR__) . '/views/pages/new.php'; elseif($page==='edit'): require dirname(__DIR__) . '/views/pages/edit.php'; elseif($page==='invoices'): require dirname(__DIR__) . '/views/pages/invoices.php'; elseif($page==='invoice'): require dirname(__DIR__) . '/views/pages/invoice.php'; else:?><div class="card empty">صفحه درخواستی معتبر نیست.</div><?php endif?>
</main></div>
<nav class="mobile-nav" aria-label="ناوبری اصلی موبایل">
<?php if(InvoiceAccessControl::has($db,$actor,'dashboard.view')):?><a class="<?= $page==='home'?'active':''?>" href="app.php"><span class="mobile-nav-icon" aria-hidden="true">⌂</span><span>خانه</span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'invoices.view')):?><a class="<?= $page==='invoices' || $page==='invoice'?'active':''?>" href="app.php?page=invoices"><span class="mobile-nav-icon" aria-hidden="true">▤</span><span>اسناد</span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'invoices.create')):?><a class="mobile-nav-create <?= in_array($page,['new','edit'],true)?'active':''?>" href="app.php?page=new"><span class="mobile-nav-icon" aria-hidden="true">＋</span><span>ثبت سند</span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'customers.view')):?><a class="<?= $page==='customers'?'active':''?>" href="app.php?page=customers"><span class="mobile-nav-icon" aria-hidden="true">♙</span><span>مشتریان</span></a><?php endif?>
<?php if(InvoiceAccessControl::has($db,$actor,'reports.view') || InvoiceAccessControl::has($db,$actor,'catalog.view') || InvoiceAccessControl::has($db,$actor,'settings.manage') || InvoiceAccessControl::has($db,$actor,'users.manage') || InvoiceAccessControl::has($db,$actor,'roles.manage')):?><details class="mobile-nav-more <?= in_array($page,['reports','catalog','settings','users'],true)?'active':''?>"><summary aria-label="بخش‌های بیشتر"><span class="mobile-nav-icon" aria-hidden="true">•••</span><span>بیشتر</span></summary><div class="mobile-nav-menu"><?php if(InvoiceAccessControl::has($db,$actor,'reports.view')):?><a href="app.php?page=reports" <?= $page==='reports'?'aria-current="page"':''?>>گزارش‌های مالی</a><?php endif?><?php if(InvoiceAccessControl::has($db,$actor,'catalog.view')):?><a href="app.php?page=catalog" <?= $page==='catalog'?'aria-current="page"':''?>>کالاها و خدمات</a><?php endif?><?php if(InvoiceAccessControl::has($db,$actor,'settings.manage')):?><a href="app.php?page=settings" <?= $page==='settings'?'aria-current="page"':''?>>اطلاعات فروشنده</a><?php endif?><?php if(InvoiceAccessControl::has($db,$actor,'users.manage') || InvoiceAccessControl::has($db,$actor,'roles.manage')):?><a href="app.php?page=users" <?= $page==='users'?'aria-current="page"':''?>>مدیریت کاربران</a><?php endif?></div></details><?php endif?>
</nav>
<div class="pwa-install-wrap"><button type="button" class="pwa-install-btn" id="pwaInstall" hidden>نصب اپلیکیشن</button></div>
<div class="pwa-ios-help" id="pwaIosHelp" hidden role="dialog" aria-modal="true" aria-labelledby="pwaIosTitle"><div class="pwa-ios-card"><button type="button" class="pwa-ios-close" id="pwaIosClose" aria-label="بستن">×</button><strong id="pwaIosTitle">افزودن به صفحه اصلی</strong><p>در مرورگر Safari دکمه اشتراک‌گذاری را بزنید و گزینه «Add to Home Screen» یا «افزودن به صفحه اصلی» را انتخاب کنید.</p></div></div>
<script>
function setupDiscountField(el){const label=el.closest('label');if(!label||label.dataset.discountReady)return;label.dataset.discountReady='1';const btn=document.createElement('button');btn.type='button';btn.className='btn light sm discount-reveal';btn.textContent='＋ افزودن تخفیف';label.parentNode.insertBefore(btn,label);const sync=()=>{const has=Number(el.value)>0;label.hidden=!has;btn.hidden=has;};btn.addEventListener('click',()=>{label.hidden=false;btn.hidden=true;el.focus();});el.addEventListener('input',sync);sync();}
document.querySelectorAll('[name="line_discount[]"],[name="global_discount"]').forEach(setupDiscountField);
new MutationObserver(ms=>ms.forEach(m=>m.addedNodes.forEach(n=>{if(n.nodeType===1){if(n.matches?.('[name="line_discount[]"],[name="global_discount"]'))setupDiscountField(n);n.querySelectorAll?.('[name="line_discount[]"],[name="global_discount"]').forEach(setupDiscountField);}}))).observe(document.getElementById('invoiceForm')||document.body,{childList:true,subtree:true});
const docTypeField=document.querySelector('[name="type"]');
if(docTypeField){const syncTax=()=>document.querySelectorAll('.tax-field').forEach(el=>{el.hidden=docTypeField.value==='OFF';if(el.hidden){const c=el.querySelector('input[type="checkbox"]');if(c)c.checked=false;}});docTypeField.addEventListener('change',syncTax);syncTax();}
</script>
<script src="assets/js/money-words.js?v=<?=rawurlencode(app_version())?>" defer></script>
<script src="assets/js/pwa.js?v=<?=rawurlencode(app_version())?>" defer></script>
<script src="assets/js/autocomplete.js?v=<?=rawurlencode(app_version())?>" defer></script>
<script src="assets/js/keyboard.js?v=<?=rawurlencode(app_version())?>" defer></script>
</body></html>
