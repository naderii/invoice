<?php
/** @var array $sms */
$sms = is_array($sms ?? null) ? $sms : [];
$username = (string)($sms['username'] ?? '');
$apiKey = (string)($sms['api_key'] ?? '');
$sender = (string)($sms['sender'] ?? '');
$otpSender = (string)($sms['otp_sender'] ?? '');
$shareMode = (string)($sms['share_mode'] ?? 'pattern');
$patternId = (int)($sms['share_pattern_id'] ?? 0);
$patternArgs = is_array($sms['share_pattern_args'] ?? null)
    ? implode(';', $sms['share_pattern_args'])
    : '{invoice_number};{link}';
$approved = !empty($sms['share_link_approved']);
$maskedKey = InvoiceSmsSettings::maskApiKey($apiKey);
$otpReady = $username !== '' && $apiKey !== '' && $otpSender !== '';
$textReady = $username !== '' && $apiKey !== '' && $sender !== '';
$patternReady = $username !== '' && $apiKey !== '' && $patternId > 0;
?>
<div class="notice">این بخش فقط برای ادمین کل قابل مشاهده است. تنظیمات پیامک در دیتابیس ذخیره می‌شود و بر مقادیر فایل کانفیگ اولویت دارد. کلید API هرگز در لاگ یا رابط به‌صورت کامل نمایش داده نمی‌شود.</div>

<div class="card">
  <div class="sectionhead">
    <h2>تنظیمات پیامک (ملی‌پیامک)</h2>
    <span class="muted">ارسال OTP بازیابی رمز و لینک فاکتور</span>
  </div>

  <div class="kv" style="margin-bottom:16px;gap:8px">
    <span class="tag <?= $otpReady ? 'green' : 'gray' ?>"><?= $otpReady ? 'OTP آماده' : 'OTP ناقص' ?></span>
    <span class="tag <?= $textReady ? 'green' : 'gray' ?>"><?= $textReady ? 'ارسال متنی آماده' : 'ارسال متنی ناقص' ?></span>
    <span class="tag <?= $patternReady ? 'green' : 'gray' ?>"><?= $patternReady ? 'پترن آماده' : 'پترن ناقص' ?></span>
    <span class="tag <?= $approved ? 'green' : 'gray' ?>"><?= $approved ? 'ارسال لینک فعال' : 'ارسال لینک غیرفعال' ?></span>
  </div>

  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="sms_settings_save">
    <input type="hidden" name="return" value="app.php?page=system">

    <div class="section">
      <h3>اتصال به پنل</h3>
      <div class="formgrid">
        <label>نام کاربری پنل ملی‌پیامک
          <input name="username" maxlength="120" value="<?= h($username) ?>" placeholder="مثلاً 912xxxxxxx" autocomplete="off">
        </label>
        <label>کلید API
          <input name="api_key" type="password" maxlength="200" value="<?= h($maskedKey) ?>" placeholder="کلید API پنل (نه رمز ورود)" autocomplete="new-password">
          <small class="muted">برای حفظ کلید فعلی، فیلد را خالی نگذارید و همان مقدار ماسک‌شده را تغییر ندهید؛ برای تعویض، کلید جدید را کامل وارد کنید.</small>
        </label>
        <label>خط ارسال عادی (پیامک متنی)
          <input name="sender" maxlength="20" inputmode="numeric" pattern="[0-9]{4,20}" value="<?= h($sender) ?>" placeholder="مثلاً 5000xxxx">
        </label>
        <label>خط ارسال OTP
          <input name="otp_sender" maxlength="20" inputmode="numeric" pattern="[0-9]{4,20}" value="<?= h($otpSender) ?>" placeholder="خط فعال‌شده برای OTP">
        </label>
      </div>
    </div>

    <div class="section">
      <h3>ارسال لینک فاکتور</h3>
      <div class="formgrid">
        <label>حالت ارسال
          <select name="share_mode">
            <option value="pattern" <?= $shareMode === 'pattern' ? 'selected' : '' ?>>پترن (پیشنهادی)</option>
            <option value="text" <?= $shareMode === 'text' ? 'selected' : '' ?>>متن آزاد</option>
          </select>
        </label>
        <label>شناسه پترن تأییدشده
          <input name="share_pattern_id" type="number" min="0" step="1" value="<?= (int)$patternId ?>" placeholder="bodyId">
        </label>
        <label style="grid-column:1/-1">ترتیب متغیرهای پترن (با ; جدا کنید)
          <input name="share_pattern_args" maxlength="200" value="<?= h($patternArgs) ?>" placeholder="{invoice_number};{link}">
          <small class="muted">باید با ترتیب متغیرهای پترن تأییدشده در پنل ملی‌پیامک یکسان باشد و شامل {link} باشد.</small>
        </label>
        <label class="check" style="grid-column:1/-1">
          <input type="checkbox" name="share_link_approved" value="1" <?= $approved ? 'checked' : '' ?>>
          ارسال لینک فعال است (فقط پس از تأیید رسمی ملی‌پیامک برای پذیرش لینک در متن یا پترن)
        </label>
      </div>
      <p class="muted" style="margin-top:8px">تا قبل از تأیید پشتیبانی ملی‌پیامک، گزینه «ایجاد لینک» همچنان کار می‌کند ولی دکمه «ارسال پیامک لینک» مسدود می‌ماند.</p>
    </div>

    <div class="actions">
      <button class="btn green">ذخیره تنظیمات پیامک</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="sectionhead">
    <h2>تست ارسال پیامک</h2>
    <span class="muted">حداکثر ۵ ارسال موفق در هر ساعت برای هر ادمین</span>
  </div>
  <form method="post" autocomplete="off">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>">
    <input type="hidden" name="action" value="sms_test_send">
    <input type="hidden" name="return" value="app.php?page=system">
    <div class="formgrid">
      <label>شماره موبایل دریافت‌کننده
        <input name="test_mobile" required maxlength="15" inputmode="numeric" pattern="09[0-9]{9}" placeholder="0912xxxxxxx" value="">
      </label>
      <label>نوع تست
        <select name="test_mode">
          <option value="text" <?= $textReady ? '' : 'disabled' ?>>پیام متنی (خط عادی)</option>
          <option value="otp" <?= $otpReady ? '' : 'disabled' ?>>OTP (خط OTP)</option>
        </select>
      </label>
    </div>
    <?php if (!$textReady && !$otpReady): ?>
      <p class="muted" style="margin-top:8px">ابتدا تنظیمات اتصال را ذخیره کنید تا دکمه تست فعال شود.</p>
    <?php else: ?>
      <p class="muted" style="margin-top:8px">تست متنی از خط عادی و تست OTP از خط OTP استفاده می‌کند. هزینه از اعتبار پنل شما کسر می‌شود.</p>
    <?php endif ?>
    <div class="actions">
      <button class="btn" <?= ($textReady || $otpReady) ? '' : 'disabled' ?>>ارسال پیامک آزمایشی</button>
    </div>
  </form>
</div>

<div class="card">
  <div class="sectionhead"><h3>راهنمای سریع</h3></div>
  <ol class="muted" style="padding-right:1.2rem;line-height:1.9">
    <li>در پنل ملی‌پیامک، API Key بگیرید (نه رمز ورود).</li>
    <li>نام کاربری، API Key و شماره خط‌ها را اینجا ذخیره کنید؛ سپس «تست ارسال» را بزنید.</li>
    <li>پترن: در پنل ملی‌پیامک از منوی <strong>ابزار ویژه → وبسرویس خدماتی</strong> یک الگو بسازید. پس از تأیید، ستون <strong>کد متن (BodyId)</strong> همان شناسه پترن است.</li>
    <li>نمونه متن پترن: <code>مشتری گرامی، فاکتور شماره {0} آماده است. لینک مشاهده: {1}</code> — در تنظیمات ترتیب متغیرها را مطابق همان ترتیب بنویسید، مثلاً <code>{invoice_number};{link}</code>.</li>
    <li>برای بازیابی رمز، شماره موبایل کاربر در «کاربران و نقش‌ها» باید دقیقاً همان ۱۱ رقم با ۰۹ باشد.</li>
    <li>ارسال پیامکی لینک فاکتور فقط وقتی کار می‌کند که گزینه «ارسال لینک فعال است» را اینجا روشن کرده باشید و دکمه سبز «ارسال لینک با پیامک» را بزنید (دکمه «ایجاد لینک» فقط لینک می‌سازد و پیامک نمی‌فرستد).</li>
  </ol>
</div>
