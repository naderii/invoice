<?php
declare(strict_types=1);
if (isset($_GET['r'])) {
    require __DIR__ . '/public/index.php';
    exit;
}
header('Location: app.php');
exit;
