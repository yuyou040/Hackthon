<?php
declare(strict_types=1);

/**
 * 后台生成任务的 CLI 入口。
 * 由 app/Tasks::spawn() 以独立进程拉起，参数是 ai_tasks.id。
 *
 *   php -c php.ini scripts/run-task.php 12
 */

require dirname(__DIR__) . '/app/bootstrap.php';

$taskId = (int) ($argv[1] ?? 0);
if ($taskId <= 0) {
    fwrite(STDERR, "usage: php run-task.php <taskId>\n");
    exit(1);
}

App\Workflow::runTask($taskId);
