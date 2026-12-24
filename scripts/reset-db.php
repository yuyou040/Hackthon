<?php
declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require APP_ROOT . '/app/helpers.php';

$configured = env_value('DATABASE_PATH', '');
$dbPath = $configured !== '' ? $configured : APP_ROOT . '/data/app.db';

$removed = 0;
foreach (['', '-wal', '-shm'] as $suffix) {
    $target = $dbPath . $suffix;
    if (is_file($target)) {
        unlink($target);
        echo "已删除 {$target}\n";
        $removed++;
    }
}

if ($removed === 0) {
    echo "没有找到数据库文件（{$dbPath}），无需删除。\n";
}

echo "数据库已重置。下次打开页面会自动重建表结构并写入种子数据。\n";
