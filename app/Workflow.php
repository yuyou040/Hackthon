<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Workflow
{
    private static function loadNodeStage(int $nodeId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT n.id AS node_id, n.name AS node_name, n.status AS node_status, n.seq AS node_seq,
                    st.id AS stage_id, st.name AS stage_name, st.seq AS stage_seq,
                    st.status AS stage_status, st.job_id
             FROM nodes n JOIN job_stages st ON st.id = n.stage_id
             WHERE n.id = ?'
        );
        $stmt->execute([$nodeId]);
        $row = $stmt->fetch();
        if ($row === false) {
            throw new \RuntimeException('节点不存在');
        }
        $row['node_seq'] = (int) $row['node_seq'];
        $row['stage_seq'] = (int) $row['stage_seq'];
        return $row;
    }

    private static function assertStageEditable(string $stageStatus): void
    {
        if ($stageStatus === '完成') {
            throw new \RuntimeException('已完成的阶段为只读，不能再增删节点');
        }
    }

    private static function assertNodeArtifactsReady(int $nodeId): void
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) AS count
             FROM node_skills ns
             LEFT JOIN artifacts a ON a.node_id = ns.node_id AND a.skill_id = ns.skill_id
             WHERE ns.node_id = ? AND (a.id IS NULL OR TRIM(a.content) = '')"
        );
        $stmt->execute([$nodeId]);
        if ((int) $stmt->fetchColumn() > 0) {
            throw new \RuntimeException('还有 skill 未生成产物，不能提交或确认');
        }
    }

    public static function suggestScrNo(): string
    {
        $pdo = Database::pdo();
        $prefix = 'SCR-' . date('Y') . '-';
        $stmt = $pdo->prepare('SELECT scr_no FROM jobs WHERE scr_no LIKE ? ORDER BY scr_no DESC LIMIT 1');
        $stmt->execute([$prefix . '%']);
        $last = (string) ($stmt->fetchColumn() ?: '');
        $last = $last !== '' ? substr($last, strlen($prefix)) : '';
        $next = (int) $last + 1;
        return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    public static function createJob(?string $scrNo, string $title): int
    {
        $title = trim($title);
        if ($title === '') {
            throw new \RuntimeException('请填写案件名');
        }

        $scrNo = trim((string) $scrNo);
        if ($scrNo === '') {
            $scrNo = self::suggestScrNo();
        }
        if (preg_match('/^SCR-\d{4}-\d{4}$/', $scrNo) !== 1) {
            throw new \RuntimeException('SCR 番号格式应为 SCR-YYYY-NNNN，例如 SCR-2026-0012');
        }

        $pdo = Database::pdo();
        $duplicate = $pdo->prepare('SELECT id FROM jobs WHERE scr_no = ?');
        $duplicate->execute([$scrNo]);
        if ($duplicate->fetchColumn() !== false) {
            throw new \RuntimeException('番号 ' . $scrNo . ' 已存在');
        }

        return Database::transaction(static function (PDO $pdo) use ($scrNo, $title): int {
            $now = Repo::nowIso();
            $insert = $pdo->prepare(
                'INSERT INTO jobs (scr_no, title, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([$scrNo, $title, '进行中', $now, $now]);
            $jobId = (int) $pdo->lastInsertId();

            $firstStageId = Repo::instantiateStages($pdo, $jobId);
            $pdo->prepare('UPDATE jobs SET current_stage_id = ? WHERE id = ?')->execute([$firstStageId, $jobId]);
            Repo::recomputeJobStatus($pdo, $jobId);

            return $jobId;
        });
    }

    public static function deleteStage(int $stageId): void
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT st.id, st.job_id, st.seq, j.current_stage_id
             FROM job_stages st JOIN jobs j ON j.id = st.job_id
             WHERE st.id = ?'
        );
        $stmt->execute([$stageId]);
        $stage = $stmt->fetch();
        if ($stage === false) {
            throw new \RuntimeException('阶段不存在');
        }

        $count = $pdo->prepare('SELECT COUNT(*) FROM job_stages WHERE job_id = ?');
        $count->execute([(int) $stage['job_id']]);
        if ((int) $count->fetchColumn() <= 1) {
            throw new \RuntimeException('至少需要保留一个阶段');
        }

        Database::transaction(static function (PDO $pdo) use ($stage, $stageId): void {
            $jobId = (int) $stage['job_id'];
            $seq = (int) $stage['seq'];

            $pdo->prepare('DELETE FROM job_stages WHERE id = ?')->execute([$stageId]);

            if ((int) $stage['current_stage_id'] === $stageId) {
                $after = $pdo->prepare('SELECT id, status FROM job_stages WHERE job_id = ? AND seq > ? ORDER BY seq LIMIT 1');
                $after->execute([$jobId, $seq]);
                $next = $after->fetch();

                if ($next === false) {
                    $before = $pdo->prepare('SELECT id, status FROM job_stages WHERE job_id = ? AND seq < ? ORDER BY seq DESC LIMIT 1');
                    $before->execute([$jobId, $seq]);
                    $next = $before->fetch();
                }

                $nextId = $next === false ? null : (int) $next['id'];
                $pdo->prepare('UPDATE jobs SET current_stage_id = ? WHERE id = ?')->execute([$nextId, $jobId]);

                if ($next !== false && $next['status'] === '未开始') {
                    $pdo->prepare("UPDATE job_stages SET status = '进行中' WHERE id = ?")->execute([$nextId]);
                    $firstNode = $pdo->prepare('SELECT id FROM nodes WHERE stage_id = ? ORDER BY seq LIMIT 1');
                    $firstNode->execute([$nextId]);
                    $firstNodeId = $firstNode->fetchColumn();
                    if ($firstNodeId !== false) {
                        $pdo->prepare("UPDATE nodes SET status = '进行中' WHERE id = ?")->execute([(int) $firstNodeId]);
                    }
                }
            }

            Repo::recomputeJobStatus($pdo, $jobId);
        });
    }

    /** @param array<int, int> $skillIds */
    public static function addNode(
        int $stageId,
        ?int $afterNodeId,
        bool $atStart,
        string $name,
        string $description,
        array $skillIds
    ): int {
        $pdo = Database::pdo();

        $stageStmt = $pdo->prepare('SELECT id, status, job_id FROM job_stages WHERE id = ?');
        $stageStmt->execute([$stageId]);
        $stage = $stageStmt->fetch();
        if ($stage === false) {
            throw new \RuntimeException('阶段不存在');
        }
        self::assertStageEditable($stage['status']);

        $name = trim($name);
        if ($name === '') {
            throw new \RuntimeException('请填写节点名称');
        }

        return Database::transaction(static function (PDO $pdo) use ($stage, $stageId, $afterNodeId, $atStart, $name, $description, $skillIds): int {
            if ($atStart) {
                $seq = 1;
                $pdo->prepare('UPDATE nodes SET seq = seq + 1 WHERE stage_id = ?')->execute([$stageId]);
            } elseif ($afterNodeId !== null) {
                $after = $pdo->prepare('SELECT seq FROM nodes WHERE id = ? AND stage_id = ?');
                $after->execute([$afterNodeId, $stageId]);
                $afterSeq = $after->fetchColumn();
                if ($afterSeq === false) {
                    throw new \RuntimeException('插入位置无效');
                }
                $seq = (int) $afterSeq + 1;
                $pdo->prepare('UPDATE nodes SET seq = seq + 1 WHERE stage_id = ? AND seq >= ?')->execute([$stageId, $seq]);
            } else {
                $max = $pdo->prepare('SELECT MAX(seq) FROM nodes WHERE stage_id = ?');
                $max->execute([$stageId]);
                $seq = (int) ($max->fetchColumn() ?: 0) + 1;
            }

            $insert = $pdo->prepare(
                "INSERT INTO nodes (stage_id, seq, name, description, status, source)
                 VALUES (?, ?, ?, ?, '未开始', 'custom')"
            );
            $insert->execute([$stageId, $seq, $name, trim($description)]);
            $nodeId = (int) $pdo->lastInsertId();

            $insertLink = $pdo->prepare('INSERT OR IGNORE INTO node_skills (node_id, skill_id, seq) VALUES (?, ?, ?)');
            $exists = $pdo->prepare('SELECT id FROM skills WHERE id = ?');
            foreach (array_values($skillIds) as $index => $skillId) {
                $exists->execute([(int) $skillId]);
                if ($exists->fetchColumn() === false) {
                    throw new \RuntimeException('选择的 skill 不存在');
                }
                $insertLink->execute([$nodeId, (int) $skillId, $index + 1]);
            }

            Repo::recomputeJobStatus($pdo, (int) $stage['job_id']);
            return $nodeId;
        });
    }

    public static function deleteNode(int $nodeId): void
    {
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);

        Database::transaction(static function (PDO $pdo) use ($row, $nodeId): void {
            $pdo->prepare('DELETE FROM nodes WHERE id = ?')->execute([$nodeId]);
            $pdo->prepare('UPDATE nodes SET seq = seq - 1 WHERE stage_id = ? AND seq > ?')
                ->execute([(int) $row['stage_id'], $row['node_seq']]);
            Repo::ensureActiveNode($pdo, (int) $row['stage_id']);
            Repo::recomputeJobStatus($pdo, (int) $row['job_id']);
        });
    }

    public static function saveArtifact(int $nodeId, int $skillId, string $content): void
    {
        $pdo = Database::pdo();
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);

        $bound = $pdo->prepare('SELECT 1 FROM node_skills WHERE node_id = ? AND skill_id = ?');
        $bound->execute([$nodeId, $skillId]);
        if ($bound->fetchColumn() === false) {
            throw new \RuntimeException('该 skill 未绑定到此节点');
        }

        $now = Repo::nowIso();
        $pdo->prepare(
            "INSERT INTO artifacts (node_id, skill_id, content, status, created_at, updated_at)
             VALUES (?, ?, ?, 'draft', ?, ?)
             ON CONFLICT (node_id, skill_id) DO UPDATE SET
               content = excluded.content,
               updated_at = excluded.updated_at,
               status = CASE WHEN artifacts.status = 'confirmed' THEN 'confirmed' ELSE 'draft' END"
        )->execute([$nodeId, $skillId, $content, $now, $now]);

        if ($row['node_status'] === '未开始') {
            $pdo->prepare("UPDATE nodes SET status = '进行中' WHERE id = ?")->execute([$nodeId]);
        }
        Repo::recomputeJobStatus($pdo, (int) $row['job_id']);
    }

    /** @return array{content: string, mode: 'mock'|'live'} */
    public static function runSkill(int $nodeId, int $skillId): array
    {
        $pdo = Database::pdo();
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);

        $bound = $pdo->prepare('SELECT 1 FROM node_skills WHERE node_id = ? AND skill_id = ?');
        $bound->execute([$nodeId, $skillId]);
        if ($bound->fetchColumn() === false) {
            throw new \RuntimeException('该 skill 未绑定到此节点');
        }

        $detail = Queries::getNodeDetail($nodeId);
        if ($detail === null) {
            throw new \RuntimeException('节点不存在');
        }

        $skill = null;
        foreach ($detail['skills'] as $candidate) {
            if ($candidate['id'] === $skillId) {
                $skill = $candidate;
                break;
            }
        }
        if ($skill === null) {
            throw new \RuntimeException('该 skill 未绑定到此节点');
        }

        $generated = Ai::generateArtifact($detail, $skill);
        self::saveArtifact($nodeId, $skillId, $generated['content']);
        return $generated;
    }

    /** 入队一个后台生成任务，返回任务 id；页面立刻就能返回 */
    public static function enqueueSkill(int $nodeId, int $skillId): int
    {
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);

        $bound = Database::pdo()->prepare('SELECT 1 FROM node_skills WHERE node_id = ? AND skill_id = ?');
        $bound->execute([$nodeId, $skillId]);
        if ($bound->fetchColumn() === false) {
            throw new \RuntimeException('该 skill 未绑定到此节点');
        }

        return Tasks::enqueue($nodeId, $skillId);
    }

    /** CLI 侧执行后台任务：领任务 → 生成 → 落库 → 回写状态 */
    public static function runTask(int $taskId): void
    {
        $task = Tasks::find($taskId);
        if ($task === null || $task['status'] !== Tasks::PENDING) {
            return;
        }
        if (Tasks::claim($taskId) === null) {
            return;
        }

        try {
            $generated = self::runSkill((int) $task['node_id'], (int) $task['skill_id']);
            Tasks::finish($taskId, mb_strlen($generated['content']));
        } catch (\Throwable $error) {
            Tasks::fail($taskId, $error->getMessage());
        }
    }

    public static function submitNode(int $nodeId): void
    {
        $pdo = Database::pdo();
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);
        if ($row['node_status'] === '完成') {
            throw new \RuntimeException('该节点已完成，无需再提交');
        }
        self::assertNodeArtifactsReady($nodeId);

        $pdo->prepare("UPDATE nodes SET status = '待确认', confirm_note = NULL WHERE id = ?")->execute([$nodeId]);
        Repo::recomputeJobStatus($pdo, (int) $row['job_id']);
    }

    /** @return array{nextNodeId: int|null} */
    public static function approveNode(int $nodeId, ?string $note): array
    {
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);
        if ($row['node_status'] === '完成') {
            throw new \RuntimeException('该节点已完成');
        }
        self::assertNodeArtifactsReady($nodeId);

        return Database::transaction(static function (PDO $pdo) use ($row, $nodeId, $note): array {
            $now = Repo::nowIso();
            $pdo->prepare("UPDATE nodes SET status = '完成', confirmed_at = ?, confirm_note = ? WHERE id = ?")
                ->execute([$now, trim((string) $note) !== '' ? trim((string) $note) : null, $nodeId]);
            $pdo->prepare("UPDATE artifacts SET status = 'confirmed', updated_at = ? WHERE node_id = ?")
                ->execute([$now, $nodeId]);

            $nextNodeId = null;
            $nextNode = $pdo->prepare('SELECT id, status FROM nodes WHERE stage_id = ? AND seq > ? ORDER BY seq LIMIT 1');
            $nextNode->execute([(int) $row['stage_id'], $row['node_seq']]);
            $next = $nextNode->fetch();

            if ($next !== false) {
                if ($next['status'] === '未开始') {
                    $pdo->prepare("UPDATE nodes SET status = '进行中' WHERE id = ?")->execute([(int) $next['id']]);
                }
                $nextNodeId = (int) $next['id'];
            } else {
                $pdo->prepare("UPDATE job_stages SET status = '完成' WHERE id = ?")->execute([(int) $row['stage_id']]);

                $after = $pdo->prepare('SELECT id, status FROM job_stages WHERE job_id = ? AND seq > ? ORDER BY seq LIMIT 1');
                $after->execute([(int) $row['job_id'], $row['stage_seq']]);
                $nextStage = $after->fetch();

                if ($nextStage === false) {
                    $other = $pdo->prepare('SELECT id, status FROM job_stages WHERE job_id = ? AND status != ? ORDER BY seq LIMIT 1');
                    $other->execute([(int) $row['job_id'], '完成']);
                    $nextStage = $other->fetch();
                }

                if ($nextStage !== false) {
                    $stageId = (int) $nextStage['id'];
                    if ($nextStage['status'] === '未开始') {
                        $pdo->prepare("UPDATE job_stages SET status = '进行中' WHERE id = ?")->execute([$stageId]);
                    }
                    $pdo->prepare('UPDATE jobs SET current_stage_id = ? WHERE id = ?')
                        ->execute([$stageId, (int) $row['job_id']]);

                    $firstNode = $pdo->prepare("SELECT id FROM nodes WHERE stage_id = ? AND status != '完成' ORDER BY seq LIMIT 1");
                    $firstNode->execute([$stageId]);
                    $firstNodeId = $firstNode->fetchColumn();
                    if ($firstNodeId !== false) {
                        $pdo->prepare("UPDATE nodes SET status = '进行中' WHERE id = ?")->execute([(int) $firstNodeId]);
                        $nextNodeId = (int) $firstNodeId;
                    }
                }
            }

            Repo::recomputeJobStatus($pdo, (int) $row['job_id']);
            return ['nextNodeId' => $nextNodeId];
        });
    }

    public static function rejectNode(int $nodeId, string $note): void
    {
        $pdo = Database::pdo();
        $row = self::loadNodeStage($nodeId);
        self::assertStageEditable($row['stage_status']);
        if ($row['node_status'] === '完成') {
            throw new \RuntimeException('已完成的节点不能驳回');
        }

        $text = trim($note) !== '' ? trim($note) : '人工驳回，请修改后重新提交';
        $pdo->prepare("UPDATE nodes SET status = '进行中', confirm_note = ? WHERE id = ?")
            ->execute([$text, $nodeId]);
        Repo::recomputeJobStatus($pdo, (int) $row['job_id']);
    }
}
