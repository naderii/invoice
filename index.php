<?php
declare(strict_types=1);
if (isset($_GET['r'])) {
    require __DIR__ . '/public/index.php';
    exit;
}
if (!is_file(__DIR__ . '/config/config.local.php') && !is_file(__DIR__ . '/config/config.php') && is_file(__DIR__ . '/install.token')) {
    header('Location: install.php');
    exit;
}
header('Location: app.php');
exit;
