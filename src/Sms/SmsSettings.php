<?php
declare(strict_types=1);

/**
 * Loads and persists SMS / Melipayamak settings.
 * Database values override file config (config.local.php) when present.
 */
final class InvoiceSmsSettings
{
    private const KEYS = [
        'username',
        'api_key',
        'sender',
        'otp_sender',
        'share_mode',
        'share_pattern_id',
        'share_pattern_args',
        'share_link_approved',
    ];

    /** @return array<string, mixed> */
    public static function load(PDO $db, ?array $fileConfig = null): array
    {
        $file = is_array($fileConfig) ? $fileConfig : (array)((app_config()['sms'] ?? []));
        $defaults = [
            'username' => '',
            'api_key' => '',
            'sender' => '',
            'otp_sender' => '',
            'share_mode' => 'pattern',
            'share_pattern_id' => 0,
            'share_pattern_args' => ['{invoice_number}', '{link}'],
            'share_link_approved' => false,
        ];
        $merged = array_merge($defaults, array_intersect_key($file, $defaults));

        if (!self::tableExists($db)) {
            return self::normalize($merged);
        }

        try {
            $rows = $db->query("SELECT setting_key, setting_value FROM system_settings WHERE setting_key LIKE 'sms.%'")->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable) {
            return self::normalize($merged);
        }

        if ($rows === []) {
            return self::normalize($merged);
        }

        foreach (self::KEYS as $key) {
            $dbKey = 'sms.' . $key;
            if (!array_key_exists($dbKey, $rows)) {
                continue;
            }
            $raw = (string)$rows[$dbKey];
            $merged[$key] = match ($key) {
                'share_pattern_id' => (int)$raw,
                'share_link_approved' => $raw === '1' || $raw === 'true',
                'share_pattern_args' => self::decodeArgs($raw),
                default => $raw,
            };
        }

        return self::normalize($merged);
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> Normalized settings that were saved
     */
    public static function save(PDO $db, array $input, ?string $existingApiKey = null): array
    {
        self::ensureTable($db);

        $username = trim((string)($input['username'] ?? ''));
        $apiKey = trim((string)($input['api_key'] ?? ''));
        // Keep previous key when the form sends a blank or masked value.
        if ($apiKey === '' || preg_match('/^\*+$/', $apiKey) || str_contains($apiKey, '••••')) {
            $apiKey = (string)($existingApiKey ?? '');
        }
        $sender = trim((string)($input['sender'] ?? ''));
        $otpSender = trim((string)($input['otp_sender'] ?? ''));
        $shareMode = (string)($input['share_mode'] ?? 'pattern');
        if (!in_array($shareMode, ['pattern', 'text'], true)) {
            $shareMode = 'pattern';
        }
        $patternId = max(0, (int)($input['share_pattern_id'] ?? 0));
        $argsRaw = trim((string)($input['share_pattern_args'] ?? '{invoice_number};{link}'));
        $args = array_values(array_filter(array_map('trim', explode(';', str_replace([',', '،'], ';', $argsRaw))), static fn($v) => $v !== ''));
        if ($args === []) {
            $args = ['{invoice_number}', '{link}'];
        }
        $approved = !empty($input['share_link_approved']);

        if ($username !== '' && invoice_text_length($username) > 120) {
            throw new \Invoice\InvoiceValidationException('نام کاربری پیامک حداکثر ۱۲۰ نویسه است.');
        }
        if ($apiKey !== '' && invoice_text_length($apiKey) > 200) {
            throw new \Invoice\InvoiceValidationException('کلید API پیامک حداکثر ۲۰۰ نویسه است.');
        }
        foreach (['sender' => $sender, 'otp_sender' => $otpSender] as $label => $value) {
            if ($value !== '' && !preg_match('/^[0-9]{4,20}$/', $value)) {
                throw new \Invoice\InvoiceValidationException('شماره خط ارسال باید فقط رقم و بین ۴ تا ۲۰ رقم باشد.');
            }
        }
        if ($shareMode === 'pattern' && $patternId < 0) {
            throw new \Invoice\InvoiceValidationException('شناسه پترن نامعتبر است.');
        }
        if ($shareMode === 'pattern' && $approved && $patternId < 1) {
            throw new \Invoice\InvoiceValidationException('برای فعال‌سازی ارسال لینک با پترن، شناسه پترن تأییدشده الزامی است.');
        }
        if ($shareMode === 'pattern' && !in_array('{link}', $args, true)) {
            throw new \Invoice\InvoiceValidationException('ترتیب متغیرهای پترن باید شامل {link} باشد.');
        }

        $payload = [
            'username' => $username,
            'api_key' => $apiKey,
            'sender' => $sender,
            'otp_sender' => $otpSender,
            'share_mode' => $shareMode,
            'share_pattern_id' => (string)$patternId,
            'share_pattern_args' => json_encode($args, JSON_UNESCAPED_UNICODE),
            'share_link_approved' => $approved ? '1' : '0',
        ];

        $stmt = $db->prepare(
            'INSERT INTO system_settings(setting_key, setting_value, updated_at)
             VALUES(?, ?, NOW())
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = NOW()'
        );
        foreach ($payload as $key => $value) {
            $stmt->execute(['sms.' . $key, $value]);
        }

        return self::normalize([
            'username' => $username,
            'api_key' => $apiKey,
            'sender' => $sender,
            'otp_sender' => $otpSender,
            'share_mode' => $shareMode,
            'share_pattern_id' => $patternId,
            'share_pattern_args' => $args,
            'share_link_approved' => $approved,
        ]);
    }

    public static function maskApiKey(string $key): string
    {
        $key = trim($key);
        if ($key === '') {
            return '';
        }
        $len = strlen($key);
        if ($len <= 4) {
            return str_repeat('•', $len);
        }
        return str_repeat('•', max(8, $len - 4)) . substr($key, -4);
    }

    private static function tableExists(PDO $db): bool
    {
        static $exists = null;
        if ($exists !== null) {
            return $exists;
        }
        try {
            $db->query('SELECT 1 FROM system_settings LIMIT 1');
            $exists = true;
        } catch (Throwable) {
            $exists = false;
        }
        return $exists;
    }

    private static function ensureTable(PDO $db): void
    {
        $db->exec(
            "CREATE TABLE IF NOT EXISTS system_settings (
                setting_key VARCHAR(80) NOT NULL PRIMARY KEY,
                setting_value TEXT NOT NULL,
                updated_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    /** @return list<string> */
    private static function decodeArgs(string $raw): array
    {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_map('strval', $decoded));
        }
        $parts = array_values(array_filter(array_map('trim', explode(';', $raw)), static fn($v) => $v !== ''));
        return $parts !== [] ? $parts : ['{invoice_number}', '{link}'];
    }

    /** @param array<string, mixed> $data */
    private static function normalize(array $data): array
    {
        $args = $data['share_pattern_args'] ?? ['{invoice_number}', '{link}'];
        if (!is_array($args)) {
            $args = self::decodeArgs((string)$args);
        }
        return [
            'username' => (string)($data['username'] ?? ''),
            'api_key' => (string)($data['api_key'] ?? ''),
            'sender' => (string)($data['sender'] ?? ''),
            'otp_sender' => (string)($data['otp_sender'] ?? ''),
            'share_mode' => in_array(($data['share_mode'] ?? 'pattern'), ['pattern', 'text'], true)
                ? (string)$data['share_mode']
                : 'pattern',
            'share_pattern_id' => (int)($data['share_pattern_id'] ?? 0),
            'share_pattern_args' => array_values(array_map('strval', $args)),
            'share_link_approved' => !empty($data['share_link_approved']),
        ];
    }
}
