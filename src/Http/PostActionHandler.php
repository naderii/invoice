<?php
declare(strict_types=1);

use Invoice\InvoiceService;

/**
 * HTTP command handler for the authenticated application UI.
 * Dependencies are explicit; legacy global helpers remain the boundary for redirects/flash/CSRF.
 */
final class InvoicePostActionHandler
{
    public static function handle(\PDO $db, InvoiceService $svc, array $profileRow, int $actor, string $action): void
    {
if ($_SERVER['REQUEST_METHOD']==='POST') {
    check_csrf();
    $permission = InvoiceAccessControl::actionPermission($action);
    if ($permission === null && !in_array($action, ['change_password','company_save'], true)) { http_response_code(400); exit('عملیات نامعتبر است.'); }
    if ($permission !== null) InvoiceAccessControl::require($db, $permission);
    try {
        if ($action === 'change_password') {
            $currentPassword = (string)($_POST['current_password'] ?? '');
            $newPassword = (string)($_POST['new_password'] ?? '');
            $confirmPassword = (string)($_POST['new_password_confirm'] ?? '');
            $newLength = preg_match_all('/[\s\S]/u', $newPassword, $passwordChars);
            if ($currentPassword === '' || $newLength === false || $newLength < 12 || strlen($newPassword) > 4096 || !hash_equals($newPassword, $confirmPassword)) {
                throw new \Invoice\InvoiceValidationException('رمز جدید باید حداقل ۱۲ نویسه باشد و تکرار آن دقیقاً مطابقت داشته باشد.');
            }
            $db->beginTransaction();
            try {
                $q = $db->prepare('SELECT password_hash,session_version FROM users WHERE id=? AND is_active=1 LIMIT 1 FOR UPDATE');
                $q->execute([$actor]);
                $account = $q->fetch(PDO::FETCH_ASSOC);
                if (!$account || !password_verify($currentPassword, (string)$account['password_hash'])) {
                    throw new \Invoice\InvoiceValidationException('رمز عبور فعلی صحیح نیست.');
                }
                if (password_verify($newPassword, (string)$account['password_hash'])) {
                    throw new \Invoice\InvoiceValidationException('رمز جدید باید با رمز فعلی متفاوت باشد.');
                }
                $nextSessionVersion = (int)$account['session_version'] + 1;
                $db->prepare('UPDATE users SET password_hash=?,session_version=? WHERE id=?')->execute([password_hash($newPassword, PASSWORD_DEFAULT), $nextSessionVersion, $actor]);
                $db->prepare("INSERT INTO audit_logs(actor_user_id,action,entity,entity_id,detail,created_at) VALUES(?, 'password_change', 'user', ?, '{}', NOW())")->execute([$actor, $actor]);
                $db->commit();
            } catch (Throwable $e) {
                if ($db->inTransaction()) $db->rollBack();
                throw $e;
            }
            session_regenerate_id(true);
            $_SESSION['session_version'] = $nextSessionVersion;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            flash_set('رمز عبور با موفقیت تغییر کرد. نشست‌های دیگر این حساب باطل شدند.');
            go('app.php?page=account');
        }
        if (in_array($action, ['user_save','user_toggle','role_save'], true)) {
            InvoiceUserManagementHandler::handle($db, $actor, $action);
        }
        if (in_array($action, ['invoice_share_create','invoice_share_send','invoice_share_revoke'], true)) {
            require_once app_private_dir() . '/src/Sms/MelipayamakClient.php';
            require_once app_private_dir() . '/src/Http/InvoiceShareHandler.php';
            InvoiceShareHandler::handle($db, $actor, $action, app_config());
        }
        if ($action==='company_save') {
            $fields = [
                'company_name'=>trim((string)($_POST['company_name']??'')),
                'brand_name'=>trim((string)($_POST['brand_name']??'')),
                'national_id'=>trim((string)($_POST['national_id']??'')),
                'economic_code'=>trim((string)($_POST['economic_code']??'')),
                'registration_number'=>trim((string)($_POST['registration_number']??'')),
                'tax_id'=>trim((string)($_POST['tax_id']??'')),
                'phone'=>trim((string)($_POST['phone']??'')),
                'mobile'=>trim((string)($_POST['mobile']??'')),
                'email'=>trim((string)($_POST['email']??'')),
                'website'=>trim((string)($_POST['website']??'')),
                'postal_code'=>trim((string)($_POST['postal_code']??'')),
                'address'=>trim((string)($_POST['address']??'')),
                'bank_name'=>trim((string)($_POST['bank_name']??'')),
                'iban'=>str_replace(' ','',trim((string)($_POST['iban']??''))),
                'account_number'=>trim((string)($_POST['account_number']??'')),
                'footer_message'=>trim((string)($_POST['footer_message']??'')),
            ];
            if ($fields['company_name']==='' || invoice_text_length($fields['company_name'])>190) throw new \Invoice\InvoiceValidationException('نام رسمی فروشنده الزامی است و حداکثر ۱۹۰ نویسه دارد.');
            foreach ($fields as $key=>$value) {
                $max = ['address'=>2000,'footer_message'=>1000,'email'=>190,'website'=>190,'company_name'=>190,'brand_name'=>190,'national_id'=>20,'economic_code'=>30,'registration_number'=>40,'tax_id'=>40,'phone'=>30,'mobile'=>30,'postal_code'=>20,'bank_name'=>100,'iban'=>34,'account_number'=>40][$key] ?? 200;
                if (invoice_text_length($value)>$max) throw new \Invoice\InvoiceValidationException('طول یکی از فیلدهای اطلاعات فروشنده بیش از حد مجاز است.');
            }
            if ($fields['email']!=='' && !filter_var($fields['email'],FILTER_VALIDATE_EMAIL)) throw new \Invoice\InvoiceValidationException('ایمیل فروشنده معتبر نیست.');
            if ($fields['website']!=='' && !filter_var($fields['website'],FILTER_VALIDATE_URL)) throw new \Invoice\InvoiceValidationException('آدرس وب‌سایت معتبر نیست؛ نشانی را با https:// وارد کنید.');
            if ($fields['iban']!=='' && !preg_match('/^IR[0-9]{24}$/i',$fields['iban'])) throw new \Invoice\InvoiceValidationException('شماره شبا باید با IR و ۲۴ رقم وارد شود.');
            $logoPath=(string)($profileRow['logo_path']??'');
            if (isset($_POST['remove_logo']) && $_POST['remove_logo']==='1') $logoPath='';
            if (isset($_FILES['company_logo'])) {
                $file=$_FILES['company_logo'];
                if (!is_array($file) || is_array($file['error']??null) || is_array($file['tmp_name']??null) || is_array($file['size']??null)) {
                    throw new \Invoice\InvoiceValidationException('ساختار فایل لوگو نامعتبر است.');
                }
                $uploadError=(int)($file['error']??UPLOAD_ERR_NO_FILE);
                if ($uploadError!==UPLOAD_ERR_NO_FILE) {
                    $tmpName=(string)($file['tmp_name']??'');
                    $fileSize=(int)($file['size']??-1);
                    if ($uploadError!==UPLOAD_ERR_OK || $fileSize<1 || $fileSize>2*1024*1024 || !is_uploaded_file($tmpName)) throw new \Invoice\InvoiceValidationException('بارگذاری لوگو ناموفق است یا حجم آن بیش از ۲ مگابایت است.');
                    $finfo=new finfo(FILEINFO_MIME_TYPE);
                    $mime=$finfo->file($tmpName);
                    $allowed=['image/png'=>'png','image/jpeg'=>'jpg','image/webp'=>'webp'];
                    if (!isset($allowed[$mime])) throw new \Invoice\InvoiceValidationException('فرمت لوگو باید PNG، JPG یا WEBP باشد.');
                    $imageInfo=@getimagesize($tmpName);
                    if (!$imageInfo || ($imageInfo['mime']??'')!==$mime || $imageInfo[0]<1 || $imageInfo[1]<1 || $imageInfo[0]>3000 || $imageInfo[1]>3000) throw new \Invoice\InvoiceValidationException('فایل لوگو تصویر معتبر یا در ابعاد مجاز نیست.');
                    $uploadDir=dirname(__DIR__, 2).'/uploads/company';
                    if (!is_dir($uploadDir) && !mkdir($uploadDir,0755,true) && !is_dir($uploadDir)) throw new RuntimeException('ساخت پوشه لوگو ناموفق بود.');
                    $fileName=bin2hex(random_bytes(20)).'.'.$allowed[$mime];
                    if (!move_uploaded_file($tmpName,$uploadDir.'/'.$fileName)) throw new RuntimeException('ذخیره لوگو ناموفق بود.');
                    $logoPath='uploads/company/'.$fileName;
                }
            }
            $sql="INSERT INTO user_profiles (user_id,company_name,brand_name,national_id,economic_code,registration_number,tax_id,phone,mobile,email,website,postal_code,address,bank_name,iban,account_number,footer_message,logo_path,updated_at) VALUES (:user_id,:company_name,:brand_name,:national_id,:economic_code,:registration_number,:tax_id,:phone,:mobile,:email,:website,:postal_code,:address,:bank_name,:iban,:account_number,:footer_message,:logo_path,NOW()) ON DUPLICATE KEY UPDATE company_name=VALUES(company_name),brand_name=VALUES(brand_name),national_id=VALUES(national_id),economic_code=VALUES(economic_code),registration_number=VALUES(registration_number),tax_id=VALUES(tax_id),phone=VALUES(phone),mobile=VALUES(mobile),email=VALUES(email),website=VALUES(website),postal_code=VALUES(postal_code),address=VALUES(address),bank_name=VALUES(bank_name),iban=VALUES(iban),account_number=VALUES(account_number),footer_message=VALUES(footer_message),logo_path=VALUES(logo_path),updated_at=NOW()";
            $stmt=$db->prepare($sql); $fields['logo_path']=$logoPath; $fields['user_id']=$actor; $stmt->execute($fields);
            if (($profileRow['logo_path']??'')!=='' && $logoPath!==($profileRow['logo_path']??'')) {
                $old=(string)$profileRow['logo_path']; if (preg_match('~^uploads/company/[a-f0-9]{40}\\.(?:png|jpg|webp)$~',$old)) @unlink(dirname(__DIR__, 2).'/'.$old);
            }
            flash_set('اطلاعات فروشنده با موفقیت ذخیره شد. فاکتورهای جدید از این اطلاعات استفاده می‌کنند.'); go('app.php?page=settings');
        }
        if ($action==='sms_settings_save') {
            require_once app_private_dir() . '/src/Sms/SmsSettings.php';
            $current = InvoiceSmsSettings::load($db, (array)(app_config()['sms'] ?? []));
            InvoiceSmsSettings::save($db, $_POST, (string)($current['api_key'] ?? ''));
            flash_set('تنظیمات پیامک با موفقیت ذخیره شد.');
            go('app.php?page=system');
        }
        if ($action==='sms_test_send') {
            require_once app_private_dir() . '/src/Sms/SmsSettings.php';
            require_once app_private_dir() . '/src/Sms/MelipayamakClient.php';
            $smsCfg = InvoiceSmsSettings::load($db, (array)(app_config()['sms'] ?? []));
            $normalize = static function (string $v): string {
                $v = strtr($v, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
                $v = preg_replace('/[\s\-()]+/u', '', $v) ?? '';
                if (str_starts_with($v, '+98')) $v = '0' . substr($v, 3);
                elseif (str_starts_with($v, '0098')) $v = '0' . substr($v, 4);
                return $v;
            };
            $mobile = $normalize((string)($_POST['test_mobile'] ?? ''));
            $mode = (string)($_POST['test_mode'] ?? 'text');
            if (!preg_match('/\A09\d{9}\z/', $mobile)) {
                throw new \Invoice\InvoiceValidationException('شماره موبایل تست باید ۱۱ رقم و با ۰۹ شروع شود.');
            }
            $rate = $db->prepare("SELECT COUNT(*) FROM sms_logs WHERE actor_user_id=? AND purpose='sms_test' AND status='sent' AND created_at>=DATE_SUB(NOW(), INTERVAL 1 HOUR)");
            $rate->execute([$actor]);
            if ((int)$rate->fetchColumn() >= 5) {
                throw new \Invoice\InvoiceValidationException('محدودیت تست پیامک: حداکثر ۵ ارسال موفق در هر ساعت.');
            }
            $client = new InvoiceMelipayamakClient($smsCfg);
            $masked = substr($mobile, 0, 3) . '*****' . substr($mobile, -3);
            try {
                if ($mode === 'otp') {
                    if (!$client->configuredForOtp()) {
                        throw new \Invoice\InvoiceValidationException('برای تست OTP ابتدا نام کاربری، API Key و خط OTP را ذخیره کنید.');
                    }
                    $code = random_int(100000, 999999);
                    $messageId = $client->sendOtp($mobile, $code);
                    $detail = 'OTP';
                } else {
                    if (!$client->configuredForText()) {
                        throw new \Invoice\InvoiceValidationException('برای تست متنی ابتدا نام کاربری، API Key و خط ارسال عادی را ذخیره کنید.');
                    }
                    $text = 'پیامک آزمایشی سامانه فاکتور. اگر این پیام را دریافت کردید، اتصال ملی‌پیامک برقرار است.';
                    $messageId = $client->sendText($mobile, $text);
                    $detail = 'text';
                }
                $db->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,provider_message_id,status,created_at) VALUES(?,'sms_test',?,?,'sent',NOW())")
                    ->execute([$actor, $masked, $messageId]);
                flash_set('پیامک آزمایشی (' . $detail . ') به ' . $masked . ' ارسال شد. شناسه: ' . $messageId);
            } catch (\Invoice\InvoiceValidationException $e) {
                throw $e;
            } catch (Throwable $e) {
                $providerCode = preg_match('/code ([0-9-]+)/', (string)$e->getMessage(), $m) ? $m[1] : 'provider_error';
                $db->prepare("INSERT INTO sms_logs(actor_user_id,purpose,recipient_masked,status,error_code,created_at) VALUES(?,'sms_test',?,'failed',?,NOW())")
                    ->execute([$actor, $masked, $providerCode]);
                error_log('SMS test failed: ' . $e->getMessage());
                throw new \Invoice\InvoiceValidationException('ارسال پیامک آزمایشی ناموفق بود (کد: ' . $providerCode . '). تنظیمات و اعتبار پنل را بررسی کنید.');
            }
            go('app.php?page=system');
        }
        if ($action==='invoice_ajax_customer') {
            $name=trim((string)($_POST['name']??''));
            $mobile=trim((string)($_POST['mobile']??''));
            $type=(string)($_POST['customer_type']??'individual');
            if (!in_array($type,['individual','company'],true)) throw new \Invoice\InvoiceValidationException('نوع مشتری معتبر نیست.');
            if ($name==='' || invoice_text_length($name)>190) throw new \Invoice\InvoiceValidationException('نام مشتری الزامی است و حداکثر ۱۹۰ نویسه دارد.');
            if(invoice_text_length($mobile)>30) throw new \Invoice\InvoiceValidationException('شماره همراه بیش از حد طولانی است.');
            $db->beginTransaction();
            try {
                $st=$db->prepare('INSERT INTO customers(name,mobile,customer_type,company_name,created_at) VALUES(?,?,?,?,NOW())');
                $st->execute([$name,$mobile?:null,$type,$type==='company'?$name:null]);
                $newId=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'quick_create','customer',$newId,json_encode(['customer_type'=>$type],JSON_UNESCAPED_UNICODE)]);
                $db->commit();
            } catch (Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>true,'id'=>$newId,'name'=>$name,'mobile'=>$mobile,'customer_type'=>$type],JSON_UNESCAPED_UNICODE); exit;
        }
        if ($action==='invoice_ajax_catalog') {
            $name=trim((string)($_POST['name']??'')); $type=(string)($_POST['item_type']??'product');
            if(!in_array($type,['product','service'],true) || $name==='' || invoice_text_length($name)>190) throw new \Invoice\InvoiceValidationException('نام و نوع کالا/خدمت معتبر نیست.');
            $price=\Invoice\Money::parseUnitPrice($_POST['sale_price']??0, 'قیمت فروش');
            $unit=trim((string)($_POST['unit']??($type==='product'?'عدد':'خدمت')));
            if(invoice_text_length($unit)>30) throw new \Invoice\InvoiceValidationException('واحد بیش از حد طولانی است.');
            $db->beginTransaction();
            try {
                $st=$db->prepare('INSERT INTO catalog_items(item_type,name,unit,sale_price,purchase_price,stock_quantity,min_stock,created_at) VALUES(?,?,?,?,0,0,0,NOW())');
                $st->execute([$type,$name,$unit,$price]);
                $newId=(int)$db->lastInsertId();
                $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'quick_create','catalog_item',$newId,json_encode(['item_type'=>$type],JSON_UNESCAPED_UNICODE)]);
                $db->commit();
            } catch (Throwable $e) { if($db->inTransaction()) $db->rollBack(); throw $e; }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok'=>true,'id'=>$newId,'type'=>$type,'name'=>$name,'unit'=>$unit,'price'=>$price,'sku'=>null],JSON_UNESCAPED_UNICODE); exit;
        }
        if ($action==='customer_create') {
            $type=(string)($_POST['customer_type']??'individual');
            if (!in_array($type,['individual','company'],true)) throw new \Invoice\InvoiceValidationException('نوع مشتری نامعتبر است.');
            $name=trim((string)($_POST['name']??'')); $mobile=trim((string)($_POST['mobile']??'')); $nid=trim((string)($_POST['national_id']??'')); $email=trim((string)($_POST['email']??'')); $postal=trim((string)($_POST['postal_code']??''));
            $companyName=trim((string)($_POST['company_name']??'')); $registration=trim((string)($_POST['registration_number']??'')); $economic=trim((string)($_POST['economic_code']??'')); $contact=trim((string)($_POST['contact_person']??''));
            if ($type==='company' && $name==='') $name=$companyName;
            if ($name==='' || invoice_text_length($name)>190) throw new \Invoice\InvoiceValidationException('نام مشتری الزامی است و حداکثر ۱۹۰ نویسه دارد.');
            if(invoice_text_length($mobile)>30 || invoice_text_length($nid)>20 || invoice_text_length($email)>190 || invoice_text_length($postal)>20 || invoice_text_length($companyName)>190 || invoice_text_length($registration)>40 || invoice_text_length($economic)>30 || invoice_text_length($contact)>190 || invoice_text_length(trim((string)($_POST['address']??'')))>2000) throw new \Invoice\InvoiceValidationException('یکی از اطلاعات مشتری بیش از حد مجاز طولانی است.');
            if($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) throw new \Invoice\InvoiceValidationException('ایمیل مشتری معتبر نیست.');
            $st=$db->prepare('INSERT INTO customers(name,mobile,national_id,email,address,postal_code,customer_type,company_name,registration_number,economic_code,contact_person,created_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,NOW())');
            $st->execute([$name,$mobile?:null,$nid?:null,$email?:null,trim((string)($_POST['address']??'')),$postal?:null,$type,$companyName?:null,$registration?:null,$economic?:null,$contact?:null]);
            $newCustomerId=(int)$db->lastInsertId();
            $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'create','customer',$newCustomerId,json_encode(['customer_type'=>$type],JSON_UNESCAPED_UNICODE)]);
            flash_set('مشتری با موفقیت ثبت شد.'); go('app.php?page=customers');
        }
        if ($action==='customer_toggle') {
            $id=(int)($_POST['id']??0); $st=$db->prepare('UPDATE customers SET is_active=IF(is_active=1,0,1),updated_at=NOW() WHERE id=?'); $st->execute([$id]);
            if($st->rowCount()) $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'toggle_active','customer',$id,'{}']);
            flash_set('وضعیت مشتری به‌روزرسانی شد.'); go('app.php?page=customers');
        }
        if ($action==='catalog_save') {
            $id=(int)($_POST['id']??0); $type=(string)($_POST['item_type']??'product');
            if (!in_array($type,['product','service'],true)) throw new \Invoice\InvoiceValidationException('نوع قلم نامعتبر است.');
            $name=trim((string)($_POST['name']??'')); $sku=trim((string)($_POST['sku']??'')); $category=trim((string)($_POST['category']??'')); $unit=trim((string)($_POST['unit']??($type==='product'?'عدد':'خدمت')));
            $sale=\Invoice\Money::parseUnitPrice($_POST['sale_price']??0, 'قیمت فروش'); $purchase=\Invoice\Money::parseUnitPrice($_POST['purchase_price']??0, 'قیمت خرید'); $stockMilli=\Invoice\Money::parseStockMilli((string)($_POST['stock_quantity']??'0'),'موجودی'); $minMilli=\Invoice\Money::parseStockMilli((string)($_POST['min_stock']??'0'),'حداقل موجودی'); $stock=\Invoice\Money::formatMilliDecimal($stockMilli); $min=\Invoice\Money::formatMilliDecimal($minMilli);
            if ($name==='' || invoice_text_length($name)>190 || invoice_text_length($sku)>50 || invoice_text_length($category)>100 || invoice_text_length($unit)>30) throw new \Invoice\InvoiceValidationException('اطلاعات کالا یا خدمت معتبر نیست.');
            if ($id>0) { $st=$db->prepare('UPDATE catalog_items SET item_type=?,name=?,sku=?,category=?,unit=?,purchase_price=?,sale_price=?,stock_quantity=?,min_stock=?,updated_at=NOW() WHERE id=?'); $st->execute([$type,$name,$sku?:null,$category?:null,$unit,$purchase,$sale,$stock,$min,$id]); $savedId=$id; $auditAction='update'; }
            else { $st=$db->prepare('INSERT INTO catalog_items(item_type,name,sku,category,unit,purchase_price,sale_price,stock_quantity,min_stock,created_at) VALUES(?,?,?,?,?,?,?,?,?,NOW())'); $st->execute([$type,$name,$sku?:null,$category?:null,$unit,$purchase,$sale,$stock,$min]); $savedId=(int)$db->lastInsertId(); $auditAction='create'; }
            $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,$auditAction,'catalog_item',$savedId,json_encode(['item_type'=>$type],JSON_UNESCAPED_UNICODE)]);
            flash_set('اطلاعات قلم با موفقیت ذخیره شد.'); go('app.php?page=catalog');
        }
        if ($action==='catalog_toggle') { $id=(int)($_POST['id']??0); $st=$db->prepare('UPDATE catalog_items SET is_active=IF(is_active=1,0,1),updated_at=NOW() WHERE id=?'); $st->execute([$id]); if($st->rowCount()) $db->prepare('INSERT INTO audit_logs (actor_user_id,action,entity,entity_id,detail,created_at) VALUES (?,?,?,?,?,NOW())')->execute([$actor,'toggle_active','catalog_item',$id,'{}']); flash_set('وضعیت قلم به‌روزرسانی شد.'); go('app.php?page=catalog'); }
        if ($action==='invoice_create' || $action==='invoice_update') {
            $desc=$_POST['description']??[]; $qty=$_POST['quantity']??[]; $price=$_POST['unit_price']??[]; $discount=$_POST['line_discount']??[]; $taxable=$_POST['taxable']??[]; $rowKeys=$_POST['row_key']??[]; $rate=$_POST['tax_rate']??[];
            if (!is_array($desc) || !is_array($qty) || !is_array($price) || !is_array($discount) || !is_array($taxable) || !is_array($rowKeys) || !is_array($rate)) throw new \Invoice\InvoiceValidationException('ساختار اقلام سند نامعتبر است.');
            $lines=[]; foreach ($desc as $i=>$d) { if (trim((string)$d)==='' && trim((string)($price[$i]??''))==='') continue; $key=(string)($rowKeys[$i]??$i); $isTaxable=isset($taxable[$key]); $lines[]=['description'=>(string)$d,'quantity'=>(string)($qty[$i]??'1'),'unit_price'=>(string)($price[$i]??'0'),'line_discount'=>(string)($discount[$i]??'0'),'taxable'=>$isTaxable,'tax_rate_bp'=>$isTaxable?\Invoice\Money::parseTaxRateBp((string)($rate[$i]??'10')):0]; }
            $docType=(string)($_POST['type']??'INV'); if($action==='invoice_update'){ $q=$db->prepare('SELECT doc_type FROM invoices WHERE id=?'); $q->execute([(int)($_POST['id']??0)]); $docType=(string)$q->fetchColumn(); } if($docType==='OFF'){ foreach($lines as &$line){$line['taxable']=false;$line['tax_rate_bp']=0;} unset($line); } $globalDiscount=\Invoice\Money::parseAmount($_POST['global_discount']??0); $extraCost=\Invoice\Money::parseAmount($_POST['extra_cost']??0); $notes=trim((string)($_POST['notes']??''))?:null;
            if ($action==='invoice_create') {
                $id=$svc->createDraft((int)($_POST['customer_id']??0),$lines,$globalDiscount,$extraCost,$docType,$notes);
                flash_set('پیش‌نویس با موفقیت ایجاد شد.'); go('app.php?page=invoice&id='.$id);
            }
            $id=(int)($_POST['id']??0); $svc->updateDraft($id,$lines,$globalDiscount,$extraCost,$notes);
            flash_set('پیش‌نویس با موفقیت ویرایش شد.'); go('app.php?page=invoice&id='.$id);
        }
        if ($action==='invoice_delete') { $id=(int)($_POST['id']??0); $svc->deleteDraft($id); flash_set('پیش‌نویس حذف شد.'); go('app.php?page=invoices'); }
        if ($action==='issue') { $id=(int)$_POST['id']; $number=$svc->issue($id); flash_set('سند صادر شد: '.$number); go('app.php?page=invoice&id='.$id); }
        if ($action==='pay') { $id=(int)$_POST['id']; $key=(string)($_POST['idempotency_key']??''); $res=$svc->pay($id,\Invoice\Money::parseAmount($_POST['amount']??0), (string)($_POST['method']??'cash'),trim((string)($_POST['tracking_code']??''))?:null,$key); flash_set('پرداخت ثبت شد. مبلغ تخصیص‌یافته: '.money_fa($res['allocated']).' تومان؛ اعتبار ایجادشده: '.money_fa($res['credit_added']).' تومان.'); go('app.php?page=invoice&id='.$id); }
        if ($action==='apply_credit') { $id=(int)($_POST['id']??0); $svc->applyCredit($id,\Invoice\Money::parseAmount($_POST['amount']??0,'مبلغ اعتبار'),(string)($_POST['idempotency_key']??'')); flash_set('اعتبار مشتری با موفقیت به فاکتور تخصیص یافت.'); go('app.php?page=invoice&id='.$id); }
        if ($action==='cancel') {
            $id=(int)($_POST['id']??0); $reason=trim((string)($_POST['reason']??''));
            $refunds=$_POST['settlement_refund']??[]; $credits=$_POST['settlement_credit']??[]; $methods=$_POST['settlement_method']??[];
            if(!is_array($refunds)||!is_array($credits)||!is_array($methods)) throw new \Invoice\InvoiceValidationException('ساختار تعیین تکلیف پرداخت‌ها نامعتبر است.');
            $settlements=[];
            foreach($refunds as $paymentId=>$refundValue){
                if(!preg_match('/^[1-9][0-9]*$/',(string)$paymentId)) throw new \Invoice\InvoiceValidationException('شناسه پرداخت نامعتبر است.');
                $settlements[(int)$paymentId]=['refund'=>\Invoice\Money::parseAmount($refundValue,'مبلغ بازپرداخت'),'credit'=>\Invoice\Money::parseAmount($credits[$paymentId]??0,'مبلغ اعتبار'),'method'=>(string)($methods[$paymentId]??'bank_transfer')];
            }
            $svc->cancel($id,$reason,$settlements,(string)($_POST['idempotency_key']??'')); flash_set('سند با موفقیت باطل شد و تعیین تکلیف پرداخت‌ها ثبت شد.'); go('app.php?page=invoice&id='.$id);
        }
        if ($action==='convert') { $new=$svc->convertProformaToInvoice((int)$_POST['id']); flash_set('از پیش‌فاکتور، پیش‌نویس فاکتور ایجاد شد.'); go('app.php?page=invoice&id='.$new); }
        throw new RuntimeException('عملیات نامعتبر است.');
    } catch (Throwable $e) { error_log('Invoice UI: '.$e->getMessage()); if(isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower((string)$_SERVER['HTTP_X_REQUESTED_WITH'])==='xmlhttprequest'){http_response_code(400);header('Content-Type: application/json; charset=utf-8');echo json_encode(['ok'=>false,'error'=>$e instanceof \Invoice\InvoiceValidationException?$e->getMessage():'ثبت انجام نشد.'],JSON_UNESCAPED_UNICODE);exit;} flash_set($e instanceof \Invoice\InvoiceValidationException?$e->getMessage():'انجام عملیات با خطا مواجه شد. جزئیات در لاگ سرور ثبت شد.','err'); go((string)($_POST['return']??'app.php')); }
}
    }
}
