<?php
declare(strict_types=1);
if (!is_file(__DIR__ . '/config/config.local.php') && !is_file(__DIR__ . '/config/config.php') && is_file(__DIR__ . '/install.token')) {
    header('Location: install.php');
    exit;
}
require __DIR__ . '/public/login.php';
