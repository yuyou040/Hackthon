<?php
declare(strict_types=1);

// PHP 内置服务器的路由脚本：静态文件直接交给服务器，其余走前端控制器。
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if (is_string($path) && $path !== '/' && is_file(__DIR__ . $path)) {
    return false;
}

require __DIR__ . '/index.php';
