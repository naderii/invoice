<?php
declare(strict_types=1);

final class InvoiceShareHandler
{
    public static function handle(PDO $db, int $actor, string $action, array $cfg): void
    {
        $invoiceId=(int)($_POST['id']??0);
        if($invoiceId<1) throw new \Invoice\InvoiceValidationException('شناسه فاکتور معتبر نیست.');
        $roleQ=$db->prepare('SELECT role FROM users WHERE id=? AND is_active=1'); $roleQ->execute([$actor]); $isAdmin=(string)$roleQ->fetchColumn()==='admin';
        $ownerQ=$db->prepare('SELECT owner_user_id FROM invoices WHERE id=?'); $ownerQ->execute([$invoiceId]); $owner=$ownerQ->fetchColumn();
        if($owner===false || (!$isAdmin && (int)$owner!==$actor)) throw new \Invoice\InvoiceValidationException('شما اجازه دسترسی به فاکتور کاربر دیگری را ندارید.');
        if($action==='invoice_share_revoke'){
            $db->prepare('UPDATE invoice_share_tokens SET revoked_at=NOW() WHERE invoice_id=? AND revoked_at IS NULL')->execute([$invoiceId]);
            flash_set('تمام لینک‌های فعال این فاکتور لغو شدند.');go('app.php?page=invoice&id='.$invoiceId);
        }

        require_once app_private_dir() . '/src/Sms/SmsSettings.php';
        $smsCfg=InvoiceSmsSettings::load($db, (array)($cfg['sms']??[]));
        if($action==='invoice_share_send' && empty($smsCfg['share_link_approved'])) throw new \Invoice\InvoiceValidationException('ارسال لینک هنوز فعال نشده است؛ ابتدا باید ملی‌پیامک امکان ارسال لینک در متن یا متغیر پترن را برای پنل شما تأیید کند. از گزینه ایجاد لینک می‌توانید لینک را جداگانه بسازید.');
        if($action==='invoice_share_send'){ $rate=$db->prepare("SELECT COUNT(*) FROM sms_logs WHERE actor_user_id=? AND purpose='invoice_share' AND status='sent' AND created_at>=DATE_SUB(NOW(),INTERVAL 1 HOUR)");$rate->execute([$actor]);if((int)$rate->fetchColumn()>=20)throw new \Invoice\InvoiceValidationException('محدودیت ارسال پیامک این کاربر در یک ساعت اخیر تکمیل شده است.'); }
        $rawRequestKey=(string)($_POST['idempotency_key']??'');
        if(!preg_match('/\\A[a-f0-9]{64}\\z/',$rawRequestKey)) throw new \Invoice\InvoiceValidationException('کلید درخواست معتبر نیست؛ صفحه را تازه‌سازی و دوباره تلاش کنید.');
        $requestKey=hash('sha256',$rawRequestKey);
        $base=rtrim((string)($cfg['app_url']??'https://factore.parsysnet.ir'),'/');
        if(!filter_var($base,FILTER_VALIDATE_URL)||!str_starts_with(strtolower($base),'https://')) throw new RuntimeException('HTTPS app_url is missing from private config.');

        $db->beginTransaction();
        try {
            $q=$db->prepare('SELECT i.id,i.state,i.number,i.owner_user_id,c.mobile,c.name FROM invoices i INNER JOIN customers c ON c.id=i.customer_id WHERE i.id=?' . ($isAdmin ? '' : ' AND i.owner_user_id=?') . ' LIMIT 1 FOR UPDATE');
            $q->execute($isAdmin ? [$invoiceId] : [$invoiceId,$actor]);$invoice=$q->fetch(PDO::FETCH_ASSOC);
            if(!$invoice || $invoice['state']!=='issued') throw new \Invoice\InvoiceValidationException('فقط فاکتور صادرشده قابل اشتراک‌گذاری است.');
            $existing=$db->prepare('SELECT id FROM invoice_share_tokens WHERE request_key=? LIMIT 1 FOR UPDATE');$existing->execute([$requestKey]);
            if($existing->fetchColumn()){
                $db->commit();flash_set('این درخواست قبلاً پردازش شده است؛ برای ایجاد لینک یا ارسال جدید، صفحه فاکتور را تازه‌سازی کنید.');go('app.php?page=invoice&id='.$invoiceId);
            }
            $mobile=InvoiceUserManagementHandler::normalizeMobile((string)($invoice['mobile']??''));
            if($action==='invoice_share_send' && !preg_match('/\\A09\\d{9}\\z/',$mobile)) throw new \Invoice\InvoiceValidationException('شماره همراه معتبر برای مشتری ثبت نشده است.');
            $token=bin2hex(random_bytes(32));$hash=hash('sha256',$token);
            $db->prepare('UPDATE invoice_share_tokens SET revoked_at=NOW() WHERE invoice_id=? AND revoked_at IS NULL')->execute([$invoiceId]);
            $db->prepare('INSERT INTO invoice_share_tokens(invoice_id,token_hash,request_key,expires_at,created_by,created_at) VALUES(?,?,?,DATE_ADD(NOW(),INTERVAL 30 DAY),?,NOW())')->execute([$invoiceId,$hash,$requestKey,$actor]);
            $db->commit();
        } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }

        $url=$base.'/share.php?token='.$token;
        if($action==='invoice_share_create'){flash_set('لینک اختصاصی فاکتور (۳۰ روز اعتبار): '.$url);go('app.php?page=invoice&id='.$invoiceId);}

        try{
            $client=new InvoiceMelipayamakClient($smsCfg);
            $number=(string)($invoice['number']?:('فاکتور #'.$invoiceId));
            $mode=(string)($smsCfg['share_mode']??'pattern');
            if($mode==='pattern'){
                $argsTemplate=$smsCfg['share_pattern_args']??[];
                if(!is_array($argsTemplate) || !in_array('{link}',$argsTemplate,true))throw new RuntimeException('SMS pattern arguments must include {link} in the approved variable order.');
                $args=array_map(static fn($v)=>str_replace(['{link}','{invoice_number}'],[$url,$number],(string)$v),$argsTemplate);
                $messageId=$client->sendPattern($mobile,(int)($smsCfg['share_pattern_id']??0),implode(';',$args));
            }else{
                if(!$client->configuredForText())throw new RuntimeException('SMS text sending is not configured.');
                $message='مشتری گرامی، لینک مشاهده فاکتور شماره '.$number.': '.$url.' (اعتبار لینک: ۳۰ روز)';
                $messageId=$client->sendText($mobile,$message);
            }
            $masked=substr($mobile,0,3).'*****'.substr($mobile,-3);
            $db->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,provider_message_id,status,created_at) VALUES(?,'invoice_share',?,?,'sent',NOW())")->execute([$actor,$masked,$messageId]);
            flash_set('لینک فاکتور با موفقیت به شماره '.$masked.' برای ارسال به سرویس پیامکی تحویل داده شد. شناسه پیامک: '.$messageId);
        }catch(Throwable $e){
            $masked=substr($mobile,0,3).'*****'.substr($mobile,-3);
            $providerCode=preg_match('/code ([0-9-]+)/',(string)$e->getMessage(),$m)?$m[1]:'provider_error';
            $db->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,status,error_code,created_at) VALUES(?,'invoice_share',?,'failed',?,NOW())")->execute([$actor,$masked,$providerCode]);
            error_log('Invoice share SMS failed: '.$e->getMessage());
            throw new \Invoice\InvoiceValidationException('ارسال پیامک ناموفق بود؛ لینک همچنان فعال است و می‌توانید آن را دستی در اختیار مشتری قرار دهید: '.$url);
        }
        go('app.php?page=invoice&id='.$invoiceId);
    }
}
