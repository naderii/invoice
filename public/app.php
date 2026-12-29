<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
require_once app_private_dir() . '/src/Security/AccessControl.php';
require_login(false);
$private=app_private_dir();
require_once $private.'/src/Ui.php';
foreach (['Money','InvoiceValidationException','InvoiceCalculator','PaymentStatus','DocumentNumber','PersianText','InvoiceView','InvoiceService'] as $class) require_once $private.'/src/'.$class.'.php';
use Invoice\{Money,InvoiceService,InvoiceValidationException,InvoiceView};
$db=db(); $cfg=app_config();
$actor=(int)($_SESSION['uid']??0);
$profileStmt=$db->prepare('SELECT * FROM user_profiles WHERE user_id=?');
$profileStmt->execute([$actor]);
$profileRow=$profileStmt->fetch(PDO::FETCH_ASSOC) ?: [];
$sellerProfile = array_merge((array)($cfg['seller'] ?? []), $profileRow); $svc=new InvoiceService($db,$actor,$sellerProfile);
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
function invoice_today_fa(): array {
    $now=new DateTimeImmutable('now',new DateTimeZone('Asia/Tehran'));
    $parts=explode('/',substr(invoice_date_fa($now->format('Y-m-d H:i:s')),0,10));
    $months=['','فروردین','اردیبهشت','خرداد','تیر','مرداد','شهریور','مهر','آبان','آذر','دی','بهمن','اسفند'];
    $weekdays=['یکشنبه','دوشنبه','سه‌شنبه','چهارشنبه','پنجشنبه','جمعه','شنبه'];
    $h=(int)$now->format('G');
    $greet=$h<5?'شب بخیر':($h<12?'صبح بخیر':($h<17?'روز بخیر':($h<21?'عصر بخیر':'شب بخیر')));
    return ['weekday'=>$weekdays[(int)$now->format('w')],'date'=>\Invoice\PersianText::digits((int)$parts[2].' '.$months[(int)$parts[1]].' '.$parts[0]),'greeting'=>$greet];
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
$active=['home'=>'داشبورد','reports'=>'گزارش‌های مالی','customers'=>'مشتریان','catalog'=>'کالاها و خدمات','new'=>'سند جدید','invoices'=>'فاکتورها','invoice'=>'جزئیات سند','edit'=>'ویرایش پیش‌نویس','settings'=>'اطلاعات فروشنده','system'=>'تنظیمات سامانه','users'=>'مدیریت کاربران','account'=>'حساب کاربری','activity'=>'آخرین فعالیت‌ها'];
$isAdmin = InvoiceAccessControl::isAdmin($db, $actor);
$pageDataLoader = new InvoicePageDataLoader($db, $svc, $cfg, $profileRow, $actor, $isAdmin);
$pageController = new InvoicePageController($pageDataLoader);
$pageContext = $pageController->prepare($_GET);
$pagePermission = InvoiceAccessControl::pagePermission((string)$pageContext['page']);
if ($pagePermission === null && !in_array((string)$pageContext['page'], ['settings','activity'], true)) { http_response_code(404); exit('صفحه درخواستی معتبر نیست.'); }
if ((string)$pageContext['page'] === 'account') { /* هر کاربر فقط حساب خودش را مدیریت می‌کند. */ }
elseif ((string)$pageContext['page'] === 'settings') { /* پروفایل صادرکننده برای هر کاربر اختصاصی است. */ }
elseif ((string)$pageContext['page'] === 'users') {
    if (!InvoiceAccessControl::has($db,$actor,'users.manage') && !InvoiceAccessControl::has($db,$actor,'roles.manage')) { http_response_code(403); exit('برای مشاهده این بخش مجوز کافی ندارید.'); }
} elseif ((string)$pageContext['page'] === 'activity') {
    if (!$isAdmin) { http_response_code(403); exit('مشاهده سوابق فعالیت فقط برای مدیر کل مجاز است.'); }
} else { InvoiceAccessControl::require($db, $pagePermission); }
if (in_array((string)$pageContext['page'], ['new','edit'], true)) {
    InvoiceAccessControl::require($db, 'customers.view');
    InvoiceAccessControl::require($db, 'catalog.view');
}
extract($pageContext, EXTR_SKIP);
$activityRows=[]; $activityUsers=[]; $activityFilterUser=max(0,(int)($_GET['user_id']??0));
if ($page==='activity' && $isAdmin) {
    $activityUsers=$db->query('SELECT id,username,full_name FROM users ORDER BY full_name,username')->fetchAll(PDO::FETCH_ASSOC);
    $from=(string)($_GET['from']??''); $to=(string)($_GET['to']??'');
    $validDate=static fn(string $v):bool => preg_match('/^\d{4}-\d{2}-\d{2}$/',$v)===1;
    if(!$validDate($from)) $from=''; if(!$validDate($to)) $to='';
    $sql="SELECT * FROM (
      SELECT al.id,al.actor_user_id AS user_id,COALESCE(NULLIF(u.full_name,''),u.username,'حساب حذف‌شده') AS user_label,u.username,al.action,al.entity,al.entity_id,NULL AS ip_address,NULL AS user_agent,al.detail AS details,al.created_at
      FROM audit_logs al LEFT JOIN users u ON u.id=al.actor_user_id
      UNION ALL
      SELECT ua.id,ua.user_id,COALESCE(NULLIF(u.full_name,''),NULLIF(ua.username,''),'کاربر ناشناس') AS user_label,ua.username,ua.event_type AS action,'auth' AS entity,ua.id AS entity_id,ua.ip_address,ua.user_agent,ua.details,ua.created_at
      FROM user_activity_logs ua LEFT JOIN users u ON u.id=ua.user_id
    ) activity WHERE (?=0 OR user_id=? OR (user_id IS NULL AND username=(SELECT username FROM users WHERE id=? LIMIT 1))) AND (?='' OR created_at>=CONCAT(?,' 00:00:00')) AND (?='' OR created_at<DATE_ADD(CONCAT(?,' 00:00:00'),INTERVAL 1 DAY)) ORDER BY created_at DESC LIMIT 300";
    $q=$db->prepare($sql); $q->execute([$activityFilterUser,$activityFilterUser,$activityFilterUser,$from,$from,$to,$to]); $activityRows=$q->fetchAll(PDO::FETCH_ASSOC);
}
$export=(string)($_GET['export']??'');
if($page==='reports' && $export==='invoices'){
    require_once $private . '/src/Http/InvoiceReportCsvExporter.php';
    (new InvoiceReportCsvExporter($db, $actor, $isAdmin))->export($rangeStart, $rangeEnd, $reportFrom, $reportTo);
}
extract($pageController->load($pageContext, $_GET), EXTR_SKIP);
if ($page === 'invoice' && InvoiceAccessControl::has($db, $actor, 'invoices.share')) {
    $shareQuery=$db->prepare('SELECT t.expires_at,t.created_at,t.view_count FROM invoice_share_tokens t JOIN invoices i ON i.id=t.invoice_id WHERE t.invoice_id=? AND (i.owner_user_id=? OR ?=1) AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at>NOW()) ORDER BY t.id DESC LIMIT 1');
    $shareQuery->execute([(int)($_GET['id']??0),$actor,$isAdmin?1:0]); $activeShare=$shareQuery->fetch(PDO::FETCH_ASSOC) ?: null;
} else { $activeShare=null; }
?><!doctype html><html lang="fa" dir="rtl" data-app-version="<?=h(app_version())?>"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><title><?=h($active[$page]??'سامانه فاکتور')?> | سامانه فاکتور</title>
<script>try{var t=localStorage.getItem('invoice-theme');if(!t&&window.matchMedia&&matchMedia('(prefers-color-scheme: dark)').matches)t='dark';if(t==='dark')document.documentElement.setAttribute('data-theme','dark');}catch(e){}</script>
<meta name="theme-color" content="#4f46e5">
<meta name="color-scheme" content="light dark">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="فاکتور">
<link rel="manifest" href="manifest.webmanifest">
<link rel="apple-touch-icon" href="assets/pwa/icon-192.png">
<link rel="icon" type="image/png" sizes="192x192" href="assets/pwa/icon-192.png">
<link rel="preload" href="assets/fonts/Vazirmatn-var.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="assets/app.css?v=<?=rawurlencode(app_version())?>">
<?php if($page==='invoice'):?><link rel="stylesheet" href="assets/doc.css?v=<?=rawurlencode(app_version())?>">
<?php endif?></head><body><a class="skip-link" href="#main">رفتن به محتوای اصلی</a><?php
$can=function(string ...$perms) use($db,$actor):bool{foreach($perms as $p) if(InvoiceAccessControl::has($db,$actor,$p)) return true; return false;};
$navGroups=[
 'کار روزانه'=>[
  ['home','داشبورد','app.php','home',['dashboard.view'],['home']],
  ['invoices','فاکتورها و پیش‌فاکتورها','app.php?page=invoices','file',['invoices.view'],['invoices','invoice']],
  ['customers','مشتریان','app.php?page=customers','users',['customers.view'],['customers']],
  ['catalog','کالاها و خدمات','app.php?page=catalog','package',['catalog.view'],['catalog']],
 ],
 'تحلیل'=>[
  ['reports','گزارش‌های مالی','app.php?page=reports','chart',['reports.view'],['reports']],
 ],
 'مدیریت'=>[
  ['settings','پروفایل فروشنده','app.php?page=settings','building',[],['settings']],
  ['system','تنظیمات سامانه','app.php?page=system','lock',['sms.manage'],['system']],
  ['users','کاربران و نقش‌ها','app.php?page=users','shield',['users.manage','roles.manage'],['users']],
  ['activity','آخرین فعالیت‌ها','app.php?page=activity','clock',[],['activity']],
 ],
];
$subtitles=['account'=>'مدیریت رمز عبور و امنیت نشست‌ها','home'=>'خلاصهٔ وضعیت اسناد و مشتریان','reports'=>'گزارش بر اساس تاریخ صدور اسناد','customers'=>'اشخاص حقیقی و حقوقی و سوابق آن‌ها','catalog'=>'کالاها و خدماتی که در فاکتور استفاده می‌شوند','new'=>'ثبت پیش‌نویس فاکتور یا پیش‌فاکتور','edit'=>'ویرایش پیش‌نویس تا پیش از صدور','invoices'=>'جست‌وجو و مدیریت همهٔ اسناد','invoice'=>'جزئیات، چاپ، پرداخت و اشتراک‌گذاری','settings'=>'مشخصات و لوگوی فروشنده روی اسناد','system'=>'پیامک، اتصال سرویس‌ها و تنظیمات حساس سامانه','users'=>'حساب‌ها، نقش‌ها و سطح دسترسی','activity'=>'ورودها و رویدادهای ثبت‌شده کاربران'];
$displayName=(string)(($_SESSION['full_name']??'')?:($_SESSION['username']??''));
$today=invoice_today_fa();
$initial=function_exists('mb_substr')?mb_substr($displayName,0,1,'UTF-8'):substr($displayName,0,1);
?><div class="shell"><aside class="side"><div class="brand"><span class="brand-mark"><?=ui_icon('calc','lg')?></span><span>سامانه صدور فاکتور<small>مدیریت مالی و اسناد فروش</small></span></div>
<nav class="nav" aria-label="ناوبری اصلی">
<?php if($can('invoices.create')):?><a class="cta" href="app.php?page=new"><?=ui_icon('plus')?> ایجاد سند جدید</a><?php endif?>
<?php foreach($navGroups as $navGroupLabel=>$navGroupItems): $navVisible=array_filter($navGroupItems,fn($navIt)=>($navIt[0]==='activity' ? $isAdmin : (empty($navIt[4]) || $can(...$navIt[4])))); if(!$navVisible) continue;?>
<div class="nav-label"><?=h($navGroupLabel)?></div>
<?php foreach($navVisible as $navIt):?><a class="<?=in_array($page,$navIt[5],true)?'active':''?>" href="<?=h($navIt[2])?>"<?=in_array($page,$navIt[5],true)?' aria-current="page"':''?>><?=ui_icon($navIt[3])?><span><?=h($navIt[1])?></span></a>
<?php endforeach; endforeach?></nav>
<div class="sidefoot">نسخه <?=h(app_version())?> · مبالغ به تومان</div></aside>
<main class="main" id="main"><header class="top"><div><h1><?=$page==='home'?h($today['greeting'].'، '.$displayName):h($active[$page]??'سامانه فاکتور')?></h1><div class="muted"><?=$page==='home'?h($today['weekday'].' '.$today['date'].' · '):''?><?=h($subtitles[$page]??'مدیریت ساده و متمرکز اسناد مالی')?></div></div>
<div class="top-tools"><span class="date-chip no-print"><?=ui_icon('clock','sm')?><?=h($today['weekday'].' '.$today['date'])?></span><button type="button" class="icon-btn theme-toggle no-print" data-theme-toggle aria-label="تغییر پوستهٔ روشن/تیره" title="پوستهٔ روشن/تیره"><?=ui_icon('sun','i-sun')?><?=ui_icon('moon','i-moon')?></button>
<div class="user"><span class="avatar" aria-hidden="true"><?=h($initial)?></span><a class="user-name" href="app.php?page=account" title="تنظیمات حساب کاربری"><?=h($displayName)?></a><form method="post" action="logout.php" class="no-print"><input type="hidden" name="csrf" value="<?=h(csrf())?>"><button class="icon-btn" title="خروج از حساب" aria-label="خروج از حساب"><?=ui_icon('logout')?></button></form></div></div></header>
<?php if($flash):?><div class="flash <?=($flash['t']??'')==='err'?'err':''?>" role="<?=($flash['t']??'')==='err'?'alert':'status'?>"><?=ui_icon(($flash['t']??'')==='err'?'alert':'check')?><span><?=h($flash['m'])?></span><button type="button" class="flash-x" data-flash-close aria-label="بستن پیام"><?=ui_icon('x','sm')?></button></div><?php endif?>
<?php if($page==='home'): require dirname(__DIR__) . '/views/pages/home.php'; elseif($page==='reports'): require dirname(__DIR__) . '/views/pages/reports.php'; elseif($page==='customers'): require dirname(__DIR__) . '/views/pages/customers.php'; elseif($page==='catalog'): require dirname(__DIR__) . '/views/pages/catalog.php'; elseif($page==='settings'): require dirname(__DIR__) . '/views/pages/settings.php'; elseif($page==='system'): require dirname(__DIR__) . '/views/pages/system.php'; elseif($page==='users'): require dirname(__DIR__) . '/views/pages/users.php'; elseif($page==='activity'): require dirname(__DIR__) . '/views/pages/activity.php'; elseif($page==='account'): require dirname(__DIR__) . '/views/pages/account.php'; elseif($page==='new'): require dirname(__DIR__) . '/views/pages/new.php'; elseif($page==='edit'): require dirname(__DIR__) . '/views/pages/edit.php'; elseif($page==='invoices'): require dirname(__DIR__) . '/views/pages/invoices.php'; elseif($page==='invoice'): require dirname(__DIR__) . '/views/pages/invoice.php'; else:?><div class="card empty"><?=ui_icon('info')?>صفحه درخواستی معتبر نیست.</div><?php endif?>
</main></div>
<nav class="mobile-nav no-print" aria-label="ناوبری اصلی موبایل">
<?php if($can('dashboard.view')):?><a class="<?= $page==='home'?'active':''?>" href="app.php"><span class="mobile-nav-icon"><?=ui_icon('home')?></span><span>خانه</span></a><?php endif?>
<?php if($can('invoices.view')):?><a class="<?= $page==='invoices' || $page==='invoice'?'active':''?>" href="app.php?page=invoices"><span class="mobile-nav-icon"><?=ui_icon('file')?></span><span>اسناد</span></a><?php endif?>
<?php if($can('invoices.create')):?><a class="mobile-nav-create <?= in_array($page,['new','edit'],true)?'active':''?>" href="app.php?page=new"><span class="mobile-nav-icon"><?=ui_icon('plus')?></span><span>ثبت سند</span></a><?php endif?>
<?php if($can('customers.view')):?><a class="<?= $page==='customers'?'active':''?>" href="app.php?page=customers"><span class="mobile-nav-icon"><?=ui_icon('users')?></span><span>مشتریان</span></a><?php endif?>
<?php if($actor>0):?><details class="mobile-nav-more <?= in_array($page,['reports','catalog','settings','system','users','activity','account'],true)?'active':''?>"><summary aria-label="بخش‌های بیشتر"><span class="mobile-nav-icon"><?=ui_icon('more')?></span><span>بیشتر</span></summary><div class="mobile-nav-menu"><?php if($can('reports.view')):?><a href="app.php?page=reports" <?= $page==='reports'?'aria-current="page"':''?>><?=ui_icon('chart')?>گزارش‌های مالی</a><?php endif?><?php if($can('catalog.view')):?><a href="app.php?page=catalog" <?= $page==='catalog'?'aria-current="page"':''?>><?=ui_icon('package')?>کالاها و خدمات</a><?php endif?><a href="app.php?page=settings" <?= $page==='settings'?'aria-current="page"':''?>><?=ui_icon('building')?>پروفایل فروشنده</a><?php if($can('sms.manage')):?><a href="app.php?page=system" <?= $page==='system'?'aria-current="page"':''?>><?=ui_icon('lock')?>تنظیمات سامانه</a><?php endif?><?php if($can('users.manage','roles.manage')):?><a href="app.php?page=users" <?= $page==='users'?'aria-current="page"':''?>><?=ui_icon('shield')?>کاربران و نقش‌ها</a><?php endif?><?php if($isAdmin):?><a href="app.php?page=activity" <?= $page==='activity'?'aria-current="page"':''?>><?=ui_icon('clock')?>آخرین فعالیت‌ها</a><?php endif?><a href="app.php?page=account" <?= $page==='account'?'aria-current="page"':''?>><?=ui_icon('user')?>حساب کاربری و تغییر رمز</a></div></details><?php endif?>
</nav>
<div class="pwa-install-wrap"><button type="button" class="pwa-install-btn" id="pwaInstall" hidden>نصب اپلیکیشن</button></div>
<div class="pwa-ios-help" id="pwaIosHelp" hidden role="dialog" aria-modal="true" aria-labelledby="pwaIosTitle"><div class="pwa-ios-card"><button type="button" class="pwa-ios-close" id="pwaIosClose" aria-label="بستن">×</button><strong id="pwaIosTitle">افزودن به صفحه اصلی</strong><p>در مرورگر Safari دکمه اشتراک‌گذاری را بزنید و گزینه «Add to Home Screen» یا «افزودن به صفحه اصلی» را انتخاب کنید.</p></div></div>
<script>
// فیلدهای تخفیف در فرم‌های صدور و ویرایش همیشه قابل مشاهده‌اند.
const docTypeField=document.querySelector('[name="type"]');
if(docTypeField){const syncTax=()=>document.querySelectorAll('.tax-field').forEach(el=>{el.hidden=docTypeField.value==='OFF';if(el.hidden){const c=el.querySelector('input[type="checkbox"]');if(c)c.checked=false;}});docTypeField.addEventListener('change',syncTax);syncTax();}
</script>
<?php $v=rawurlencode(app_version()); $isForm=in_array($page,['new','edit'],true);?>
<script src="assets/js/ui.js?v=<?=$v?>" defer></script>
<?php if(in_array($page,['new','edit','invoice','catalog'],true)):?><script src="assets/js/money-words.js?v=<?=$v?>" defer></script>
<?php endif?><script src="assets/js/pwa.js?v=<?=$v?>" defer></script>
<script src="assets/js/keyboard.js?v=<?=$v?>" defer></script>
<?php if($isForm):?><script src="assets/js/autocomplete.js?v=<?=$v?>" defer></script>
<script src="assets/js/invoice-form.js?v=<?=$v?>" defer></script>
<?php endif?></body></html>
