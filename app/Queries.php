<?php
declare(strict_types=1);

namespace App;

final class Queries
{
    private const JOB_SELECT = "
        SELECT j.id, j.scr_no, j.title, j.status, j.current_stage_id,
               cs.name AS current_stage_name, j.created_at, j.updated_at
        FROM jobs j
        LEFT JOIN job_stages cs ON cs.id = j.current_stage_id
    ";

    private const STAGE_SELECT = "
        SELECT st.id, st.job_id, st.stage_key, st.name, st.subtitle, st.seq, st.status,
               (SELECT COUNT(*) FROM nodes n WHERE n.stage_id = st.id) AS node_total,
               (SELECT COUNT(*) FROM nodes n WHERE n.stage_id = st.id AND n.status = '完成') AS node_done
        FROM job_stages st
    ";

    /** @return array<string, mixed>|null */
    private static function parseRequires(?string $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }
        $parsed = json_decode($value, true);
        if (!is_array($parsed)) {
            return [];
        }
        return array_values(array_filter($parsed, 'is_string'));
    }

    /** @return array<int, array<string, mixed>> */
    public static function listJobs(): array
    {
        $sql = "
            SELECT j.id, j.scr_no, j.title, j.status, j.updated_at,
                   cs.name AS current_stage_name,
                   (SELECT COUNT(*) FROM job_stages st WHERE st.job_id = j.id) AS stage_total,
                   (SELECT COUNT(*) FROM job_stages st WHERE st.job_id = j.id AND st.status = '完成') AS stage_done
            FROM jobs j
            LEFT JOIN job_stages cs ON cs.id = j.current_stage_id
            ORDER BY j.created_at DESC, j.id DESC
        ";
        $rows = Database::pdo()->query($sql)->fetchAll();
        foreach ($rows as &$row) {
            $row['stage_total'] = (int) $row['stage_total'];
            $row['stage_done'] = (int) $row['stage_done'];
        }
        return $rows;
    }

    /** @return array<string, mixed>|null */
    public static function getJobDetail(int $jobId): ?array
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(self::JOB_SELECT . ' WHERE j.id = ?');
        $stmt->execute([$jobId]);
        $job = $stmt->fetch();
        if ($job === false) {
            return null;
        }

        $stages = $pdo->prepare(self::STAGE_SELECT . ' WHERE st.job_id = ? ORDER BY st.seq');
        $stages->execute([$jobId]);
        $stageRows = array_map(static function (array $row): array {
            $row['node_total'] = (int) $row['node_total'];
            $row['node_done'] = (int) $row['node_done'];
            return $row;
        }, $stages->fetchAll());

        return [
            'job' => $job,
            'stages' => $stageRows,
            'currentStageId' => $job['current_stage_id'] !== null ? (int) $job['current_stage_id'] : null,
        ];
    }

    /** @return array<string, mixed>|null */
    public static function getStageChain(int $stageId): ?array
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(self::STAGE_SELECT . ' WHERE st.id = ?');
        $stmt->execute([$stageId]);
        $stage = $stmt->fetch();
        if ($stage === false) {
            return null;
        }
        $stage['node_total'] = (int) $stage['node_total'];
        $stage['node_done'] = (int) $stage['node_done'];

        $jobStmt = $pdo->prepare(self::JOB_SELECT . ' WHERE j.id = ?');
        $jobStmt->execute([(int) $stage['job_id']]);
        $job = $jobStmt->fetch();

        $nodeStmt = $pdo->prepare(
            'SELECT id, name, description, seq, status, source, confirmed_at, confirm_note
             FROM nodes WHERE stage_id = ? ORDER BY seq'
        );
        $nodeStmt->execute([$stageId]);
        $nodes = $nodeStmt->fetchAll();

        $skillStmt = $pdo->prepare(
            'SELECT ns.node_id, ns.seq AS link_seq, s.id, s.name, s.produces, s.requires_json
             FROM node_skills ns
             JOIN skills s ON s.id = ns.skill_id
             JOIN nodes n ON n.id = ns.node_id
             WHERE n.stage_id = ?
             ORDER BY ns.node_id, ns.seq'
        );
        $skillStmt->execute([$stageId]);

        $skillsByNode = [];
        foreach ($skillStmt->fetchAll() as $row) {
            $skillsByNode[(int) $row['node_id']][] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'produces' => $row['produces'],
                'requires' => self::parseRequires($row['requires_json']),
            ];
        }

        foreach ($nodes as &$node) {
            $node['seq'] = (int) $node['seq'];
            $node['skills'] = $skillsByNode[(int) $node['id']] ?? [];
        }

        return ['stage' => $stage, 'job' => $job, 'nodes' => $nodes];
    }

    /** @return array<string, mixed>|null */
    public static function getNodeDetail(int $nodeId): ?array
    {
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            'SELECT id, stage_id, seq, name, description, status, source, confirmed_at, confirm_note
             FROM nodes WHERE id = ?'
        );
        $stmt->execute([$nodeId]);
        $node = $stmt->fetch();
        if ($node === false) {
            return null;
        }
        $node['seq'] = (int) $node['seq'];

        $stageStmt = $pdo->prepare(self::STAGE_SELECT . ' WHERE st.id = ?');
        $stageStmt->execute([(int) $node['stage_id']]);
        $stage = $stageStmt->fetch();
        $stage['node_total'] = (int) $stage['node_total'];
        $stage['node_done'] = (int) $stage['node_done'];

        $jobStmt = $pdo->prepare(self::JOB_SELECT . ' WHERE j.id = ?');
        $jobStmt->execute([(int) $stage['job_id']]);
        $job = $jobStmt->fetch();

        $skillStmt = $pdo->prepare(
            'SELECT s.id, s.name, s.description, s.prompt, s.produces, s.requires_json, s.output_format,
                    s.template_name, s.template_content, ns.seq AS link_seq,
                    a.content AS artifact_content, a.status AS artifact_status,
                    a.updated_at AS artifact_updated_at
             FROM node_skills ns
             JOIN skills s ON s.id = ns.skill_id
             LEFT JOIN artifacts a ON a.node_id = ns.node_id AND a.skill_id = ns.skill_id
             WHERE ns.node_id = ?
             ORDER BY ns.seq'
        );
        $skillStmt->execute([$nodeId]);

        $skills = [];
        foreach ($skillStmt->fetchAll() as $row) {
            $skills[] = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'description' => $row['description'],
                'prompt' => $row['prompt'],
                'produces' => $row['produces'],
                'requires' => self::parseRequires($row['requires_json']),
                'output_format' => $row['output_format'],
                'template_name' => $row['template_name'],
                'template_content' => $row['template_content'],
                'content' => (string) ($row['artifact_content'] ?? ''),
                'artifact_status' => in_array($row['artifact_status'], ['draft', 'confirmed'], true)
                    ? $row['artifact_status']
                    : null,
                'artifact_updated_at' => $row['artifact_updated_at'],
            ];
        }

        $upstreamStmt = $pdo->prepare(
            'SELECT a.id, a.content, a.status, a.node_id, n.name AS node_name, n.seq AS node_seq,
                    st.id AS stage_id, st.name AS stage_name, st.seq AS stage_seq,
                    s.name AS skill_name, s.produces
             FROM artifacts a
             JOIN nodes n ON n.id = a.node_id
             JOIN job_stages st ON st.id = n.stage_id
             JOIN skills s ON s.id = a.skill_id
             JOIN node_skills ns ON ns.node_id = a.node_id AND ns.skill_id = a.skill_id
             WHERE st.job_id = ?
               AND (st.seq < ? OR (st.seq = ? AND n.seq < ?))
             ORDER BY st.seq, n.seq, ns.seq'
        );
        $upstreamStmt->execute([(int) $stage['job_id'], (int) $stage['seq'], (int) $stage['seq'], $node['seq']]);
        $upstream = $upstreamStmt->fetchAll();

        $requirements = [];
        foreach ($skills as $skill) {
            foreach ($skill['requires'] as $label) {
                $requirements[$label] = $label;
            }
        }
        $providedLabels = [];
        foreach ($upstream as $item) {
            $providedLabels[$item['produces']] = $item['produces'];
        }

        return [
            'node' => $node,
            'stage' => $stage,
            'job' => $job,
            'skills' => $skills,
            'upstream' => $upstream,
            'requirements' => array_values($requirements),
            'providedLabels' => array_values($providedLabels),
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public static function listSkills(): array
    {
        $rows = Database::pdo()
            ->query('SELECT id, name, description, produces, requires_json FROM skills ORDER BY id')
            ->fetchAll();

        return array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'description' => $row['description'],
            'produces' => $row['produces'],
            'requires' => self::parseRequires($row['requires_json']),
        ], $rows);
    }
}
