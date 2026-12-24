<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Repo
{
    public static function nowIso(): string
    {
        return gmdate('Y-m-d\TH:i:s.000\Z');
    }

    /**
     * 按阶段模板为一笔作业实例化六个阶段及其节点、skill 绑定。
     * 返回第一个阶段的 id（调用方用作 current_stage_id）。
     */
    public static function instantiateStages(PDO $pdo, int $jobId): ?int
    {
        $stages = $pdo->query('SELECT stage_key, name, subtitle, seq FROM stage_templates ORDER BY seq')->fetchAll();
        if ($stages === []) {
            return null;
        }

        $insertStage = $pdo->prepare(
            'INSERT INTO job_stages (job_id, stage_key, name, subtitle, seq, status) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insertNode = $pdo->prepare(
            'INSERT INTO nodes (stage_id, seq, name, description, status, source) VALUES (?, ?, ?, ?, ?, ?)'
        );
        $insertNodeSkill = $pdo->prepare('INSERT INTO node_skills (node_id, skill_id, seq) VALUES (?, ?, ?)');
        $selectTemplateNodes = $pdo->prepare(
            'SELECT id, name, description, seq FROM node_templates WHERE stage_key = ? ORDER BY seq'
        );
        $selectTemplateSkills = $pdo->prepare(
            'SELECT skill_id, seq FROM template_node_skills WHERE template_node_id = ? ORDER BY seq'
        );

        $firstStageId = null;

        foreach ($stages as $stageIndex => $stage) {
            $insertStage->execute([
                $jobId,
                $stage['stage_key'],
                $stage['name'],
                $stage['subtitle'],
                (int) $stage['seq'],
                $stageIndex === 0 ? '进行中' : '未开始',
            ]);
            $stageId = (int) $pdo->lastInsertId();
            if ($firstStageId === null) {
                $firstStageId = $stageId;
            }

            $selectTemplateNodes->execute([$stage['stage_key']]);
            foreach ($selectTemplateNodes->fetchAll() as $nodeIndex => $templateNode) {
                $insertNode->execute([
                    $stageId,
                    (int) $templateNode['seq'],
                    $templateNode['name'],
                    $templateNode['description'],
                    $stageIndex === 0 && $nodeIndex === 0 ? '进行中' : '未开始',
                    'template',
                ]);
                $nodeId = (int) $pdo->lastInsertId();

                $selectTemplateSkills->execute([(int) $templateNode['id']]);
                foreach ($selectTemplateSkills->fetchAll() as $link) {
                    $insertNodeSkill->execute([$nodeId, (int) $link['skill_id'], (int) $link['seq']]);
                }
            }
        }

        return $firstStageId;
    }

    /** 根据阶段 / 节点状态重算作业状态，并刷新 updated_at */
    public static function recomputeJobStatus(PDO $pdo, int $jobId): void
    {
        $stages = $pdo->prepare('SELECT id, status FROM job_stages WHERE job_id = ?');
        $stages->execute([$jobId]);
        $rows = $stages->fetchAll();

        if ($rows === []) {
            $status = '未开始';
        } elseif (array_reduce($rows, static fn (bool $carry, array $row): bool => $carry && $row['status'] === '完成', true)) {
            $status = '已完成';
        } else {
            $pending = $pdo->prepare(
                "SELECT COUNT(*) AS count FROM nodes n
                 JOIN job_stages st ON st.id = n.stage_id
                 WHERE st.job_id = ? AND n.status = '待确认'"
            );
            $pending->execute([$jobId]);
            $status = (int) $pending->fetchColumn() > 0 ? '待确认' : '进行中';
        }

        $update = $pdo->prepare('UPDATE jobs SET status = ?, updated_at = ? WHERE id = ?');
        $update->execute([$status, self::nowIso(), $jobId]);
    }

    /** 阶段处于进行中却没有活跃节点时，把第一个未完成节点置为进行中 */
    public static function ensureActiveNode(PDO $pdo, int $stageId): void
    {
        $stage = $pdo->prepare('SELECT id, status FROM job_stages WHERE id = ?');
        $stage->execute([$stageId]);
        $row = $stage->fetch();
        if ($row === false || $row['status'] !== '进行中') {
            return;
        }

        $active = $pdo->prepare("SELECT COUNT(*) FROM nodes WHERE stage_id = ? AND status IN ('进行中', '待确认')");
        $active->execute([$stageId]);
        if ((int) $active->fetchColumn() > 0) {
            return;
        }

        $next = $pdo->prepare("SELECT id FROM nodes WHERE stage_id = ? AND status != '完成' ORDER BY seq LIMIT 1");
        $next->execute([$stageId]);
        $nextId = $next->fetchColumn();
        if ($nextId !== false) {
            $pdo->prepare("UPDATE nodes SET status = '进行中' WHERE id = ?")->execute([(int) $nextId]);
        }
    }
}
