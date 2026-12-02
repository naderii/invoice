<?php
declare(strict_types=1);

/** Count UTF-8 characters rather than bytes; safe fallback when mbstring is unavailable. */
if (!function_exists('invoice_text_length')) {
    function invoice_text_length(string $value): int
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($value, 'UTF-8');
        }
        $count = preg_match_all('/./us', $value, $matches);
        return $count === false ? strlen($value) : $count;
    }
}

/**
 * Loads private application configuration.
 * Priority: INVOICE_APP_CONFIG, config.local.php, legacy config.php.
 */
function invoice_load_config(string $privateDir): array
{
    static $loaded = [];

    $privateDir = rtrim($privateDir, DIRECTORY_SEPARATOR);
    $override = getenv('INVOICE_APP_CONFIG');

    if (is_string($override) && $override !== '') {
        $configFile = $override;
    } elseif (is_file($privateDir . '/config/config.local.php')) {
        $configFile = $privateDir . '/config/config.local.php';
    } else {
        $configFile = $privateDir . '/config/config.php';
    }

    $real = realpath($configFile);
    if ($real === false || !is_file($real) || !is_readable($real)) {
        throw new RuntimeException('Application configuration is missing or unreadable.');
    }

    if (!array_key_exists($real, $loaded)) {
        $config = require $real;
        if (!is_array($config)) {
            throw new RuntimeException('Application configuration must return an array.');
        }

        foreach (['db_host', 'db_name', 'db_user', 'db_pass'] as $required) {
            if (!array_key_exists($required, $config) || !is_scalar($config[$required])) {
                throw new RuntimeException('Application configuration is incomplete.');
            }
        }

        $loaded[$real] = $config;
    }

    return $loaded[$real];
}
