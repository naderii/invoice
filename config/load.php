<?php
declare(strict_types=1);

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
