<?php
declare(strict_types=1);

namespace App;

/**
 * 后台生成任务。
 *
 * 点「运行 skill」时只往 ai_tasks 里插一行 pending，然后拉起一个独立的 PHP CLI
 * 进程去调模型。这样 php -S 这个单进程服务器不会在等模型的几十秒里被冻住，
 * 页面可以马上回来、前端轮询进度。
 */
final class Tasks
{
    public const PENDING = 'pending';
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    /** 入队并拉起后台进程；同一节点 + skill 已有未完成任务时直接复用 */
    public static function enqueue(int $nodeId, int $skillId): int
    {
        $pdo = Database::pdo();

        $running = $pdo->prepare(
            "SELECT id FROM ai_tasks
             WHERE node_id = ? AND skill_id = ? AND status IN ('pending', 'running')
             ORDER BY id DESC LIMIT 1"
        );
        $running->execute([$nodeId, $skillId]);
        $existing = $running->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }

        $now = Repo::nowIso();
        $pdo->prepare(
            'INSERT INTO ai_tasks (node_id, skill_id, status, chars, error, created_at, updated_at)
             VALUES (?, ?, ?, 0, NULL, ?, ?)'
        )->execute([$nodeId, $skillId, self::PENDING, $now, $now]);

        $taskId = (int) $pdo->lastInsertId();
        self::spawn($taskId);

        return $taskId;
    }

    public static function find(int $taskId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM ai_tasks WHERE id = ?');
        $stmt->execute([$taskId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    public static function latest(int $nodeId, int $skillId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM ai_tasks WHERE node_id = ? AND skill_id = ? ORDER BY id DESC LIMIT 1'
        );
        $stmt->execute([$nodeId, $skillId]);
        $row = $stmt->fetch();

        return $row === false ? null : $row;
    }

    /** CLI 进程领任务：只有 pending 能被领走，避免同一任务被执行两次 */
    public static function claim(int $taskId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'UPDATE ai_tasks SET status = ?, updated_at = ? WHERE id = ? AND status = ?'
        );
        $stmt->execute([self::RUNNING, Repo::nowIso(), $taskId, self::PENDING]);
        if ($stmt->rowCount() === 0) {
            return null;
        }

        return self::find($taskId);
    }

    public static function finish(int $taskId, int $chars): void
    {
        Database::pdo()->prepare(
            'UPDATE ai_tasks SET status = ?, chars = ?, error = NULL, updated_at = ? WHERE id = ?'
        )->execute([self::DONE, $chars, Repo::nowIso(), $taskId]);
    }

    public static function fail(int $taskId, string $error): void
    {
        Database::pdo()->prepare(
            'UPDATE ai_tasks SET status = ?, error = ?, updated_at = ? WHERE id = ?'
        )->execute([self::FAILED, mb_substr($error, 0, 900), Repo::nowIso(), $taskId]);
    }

    /** 子进程如果被系统杀掉，running 会永远挂着，轮询时顺手判超时 */
    public static function reap(int $timeoutSeconds = 600): void
    {
        $stmt = Database::pdo()->prepare('SELECT id, updated_at FROM ai_tasks WHERE status = ?');
        $stmt->execute([self::RUNNING]);
        $now = time();
        foreach ($stmt->fetchAll() as $row) {
            $updated = strtotime((string) $row['updated_at']);
            if ($updated !== false && $now - $updated > $timeoutSeconds) {
                self::fail((int) $row['id'], '后台进程超时未回写，已标记失败，可以重试。');
            }
        }
    }

    /** 拉起独立 CLI 进程：数组形式不经过 shell，避开 Windows 的引号地狱 */
    private static function spawn(int $taskId): void
    {
        $command = [PHP_BINARY];

        $ini = php_ini_loaded_file();
        if (is_string($ini) && $ini !== '') {
            $command[] = '-c';
            $command[] = $ini;
        }
        $command[] = APP_ROOT . '/scripts/run-task.php';
        $command[] = (string) $taskId;

        $null = PHP_OS_FAMILY === 'Windows' ? 'nul' : '/dev/null';
        $log = DATA_DIR . '/tasks.log';
        $descriptors = [
            0 => ['file', $null, 'r'],
            1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a'],
        ];

        $process = @proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            self::fail($taskId, '无法启动后台进程，请检查 php.exe 路径和 data 目录的写权限。');
        }
        // 故意不 proc_close：避免 web 请求卡在等子进程上
    }
}
