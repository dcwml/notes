<?php

declare(strict_types=1);

// PHP 内置服务器的路由脚本：php -S 0.0.0.0:8000 -t public public/router.php
// 静态文件直接返回，其余全部交给 Slim
if (is_file($_SERVER['DOCUMENT_ROOT'] . $_SERVER['SCRIPT_NAME'])) {
    return false;
}

$_SERVER['SCRIPT_FILENAME'] = __DIR__ . '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require __DIR__ . '/index.php';
