<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Seed
{
    /** 五个阶段，顺序即流程顺序 */
    private const STAGES = [
        ['key' => 'PN', 'name' => 'PN', 'subtitle' => '事前調査'],
        ['key' => 'FD', 'name' => 'FD', 'subtitle' => '基本設計'],
        ['key' => 'DD', 'name' => 'DD', 'subtitle' => '詳細設計'],
        ['key' => 'CT', 'name' => 'CT', 'subtitle' => '結合試験'],
        ['key' => 'UT', 'name' => 'UT', 'subtitle' => '単体試験'],
    ];

    /** 公共追加节点：每个阶段末尾都挂这三个 */
    private const COMMON_NODES = [
        ['name' => 'QA', 'description' => '本阶段质量检查。', 'skills' => ['QA']],
        ['name' => 'L7 提交文本', 'description' => '整理提交给 L7 的文本。', 'skills' => ['L7 提交文本']],
        ['name' => '提票文本', 'description' => '整理本阶段问题的提票文本。', 'skills' => ['提票文本']],
    ];

    /** @return array<int, array<string, mixed>> */
    private static function skills(): array
    {
        return [
            [
                'name' => '模型报告 check',
                'description' => '读取模型工具导出的 HTML 报告，筛出 error 内容及对应 ID 与报错信息，列成表格。',
                'produces' => '模型报告检查表',
                'requires' => [],
                'prompt' => "你是 PN 阶段的静态检查助手。上游会提供一份 HTML 格式的模型报告（建模工具导出）。\n\n要求：\n1. 从报告里筛出所有 error 级别的问题。\n2. 每条输出：ID、报错信息、所在对象（模型/包/对象名）、严重度。\n3. 用 markdown 表格汇总，按 ID 排序。\n4. 报告里没有 error 时明确写「未发现 error」。\n5. 不要编造报告里不存在的 ID 或报错信息；读不到或格式缺失的部分标注「要確認」。",
            ],
            [
                'name' => 'DD 素材 check',
                'description' => '比对两份 DD 素材，做差分确认，找出哪些数据不一样。',
                'produces' => 'DD 素材差分报告',
                'requires' => [],
                'prompt' => "你是 PN 阶段的差分确认助手。上游会提供两份 DD 素材（旧版 / 新版）。\n\n要求：\n1. 逐项比对两份素材，找出差异：新增、删除、变更。\n2. 输出 markdown 表格：项目 / 旧值 / 新值 / 差异类型 / 影响范围。\n3. 差异类型统一用「追加」「削除」「变更」三种写法。\n4. 只列真实存在的差异，无法判断归属的标注「要確認」。\n5. 最后汇总差异条数。",
            ],
            [
                'name' => 'interface 报告做成',
                'description' => '依据 deladd 文件，对 new root 标记的内容做新规做成。',
                'produces' => 'interface 报告',
                'requires' => [],
                'prompt' => "你是 PN 阶段的 interface 报告做成助手。上游会提供 deladd 文件（差分追加文件）。\n\n要求：\n1. 只挑出标记为 new root 的内容。\n2. 对每条 new root 做新规做成：接口名 / 调用方向 / 输入项目 / 输出项目 / 备注。\n3. 输出 markdown 表格。\n4. 不是 new root 的内容不要混进来；无法确定的字段标注「要確認」。",
            ],
            [
                'name' => 'PN 报告书做成',
                'description' => '汇总模型报告、DD 差分、interface 做成结果，做成 PN 报告书。',
                'produces' => 'PN 报告书',
                'requires' => ['模型报告检查表', 'DD 素材差分报告', 'interface 报告'],
                'prompt' => "你是 PN 阶段的报告书做成助手。请汇总本阶段的上游产物，做成 PN 报告书。\n\n要求：\n1. 章节固定为：作业概要 / 模型报告检查结论 / DD 素材差分结论 / interface 新增内容 / 遗留问题与风险 / 下一步。\n2. 每个结论要能追溯到具体上游产物。\n3. 遗留问题列成表格：问题 / 影响 / 担当 / 期限。\n4. 输出 markdown。",
            ],
            [
                'name' => 'IF 式样书',
                'description' => '依据 PN 结论做成接口式样书。',
                'produces' => 'IF 式样书',
                'requires' => ['PN 报告书'],
                'prompt' => "你是 FD 阶段的 IF 式样书助手。请依据上游 PN 报告书与 interface 报告，做成 IF 式样书。\n\n要求：\n1. 每个接口用二级标题单独一节：接口 ID / 名称 / 调用方向 / 输入项目 / 输出项目 / 错误处理。\n2. 项目字段写清类型、长度、必须或任意。\n3. 接口 ID 与 PN 报告书里的编号对应。\n4. 输出 markdown。",
            ],
            [
                'name' => '机能设计书',
                'description' => '依据 IF 式样书做成机能设计书。',
                'produces' => '机能设计书',
                'requires' => ['IF 式样书'],
                'prompt' => "你是 FD 阶段的机能设计书助手。请依据上游 IF 式样书做成机能设计书。\n\n要求：\n1. 按机能划分章节：机能概要 / 处理流程 / 画面与接口 / 异常处理 / 数据更新。\n2. 处理流程用编号步骤，标出判断分支与异常路径。\n3. 每条设计追溯到 IF 式样书的接口 ID。\n4. 输出 markdown。",
            ],
            [
                'name' => 'CTD case 检查',
                'description' => '检查 CTD case 与机能设计书的一致性。',
                'produces' => 'CTD case 检查报告',
                'requires' => ['机能设计书'],
                'prompt' => "你是 CTD case 检查助手。请检查 CTD case 与上游机能设计书是否一致。\n\n要求：\n1. 输出表格：case ID / 检查点 / 结论（一致 / 差异 / 缺失）/ 说明。\n2. 汇总差异项与缺失项各多少条。\n3. 给出是否可进入详细设计的结论。\n4. 输出 markdown。",
            ],
            [
                'name' => '详细设计书',
                'description' => '依据机能设计书做成详细设计书。',
                'produces' => '详细设计书',
                'requires' => ['机能设计书'],
                'prompt' => "你是 DD 阶段的详细设计书助手。请依据上游机能设计书做成详细设计书。\n\n要求：\n1. 按模块划分：模块概要 / 类与方法 / 数据库访问 / 事务与排他 / 异常处理。\n2. 方法级要写清入参、出参、处理要点。\n3. 与机能设计书的机能编号对应。\n4. 输出 markdown。",
            ],
            [
                'name' => 'UTD',
                'description' => '依据详细设计书做成单体测试设计书。',
                'produces' => 'UTD',
                'requires' => ['详细设计书'],
                'prompt' => "你是 DD 阶段的 UTD（单体测试设计书）助手。请依据上游详细设计书做成 UTD。\n\n要求：\n1. 用例表格：用例 ID / 对象方法 / 前置条件 / 输入 / 期待结果 / 覆盖类型。\n2. 每个方法至少覆盖正常系与异常系，关键方法补边界值。\n3. 覆盖类型统一用「正常」「异常」「边界」。\n4. 输出 markdown。",
            ],
            [
                'name' => 'CT log check',
                'description' => '检查 CT 执行 log，统计成败并列出失败项。',
                'produces' => 'CT log 检查结果',
                'requires' => [],
                'prompt' => "你是 CT 阶段的 log 检查助手。请检查上游提供的 CT 执行 log。\n\n要求：\n1. 统计用例总数、成功数、失败数。\n2. 失败项列表格：case ID / 失败现象 / 错误码 / 复现步骤。\n3. 初步区分环境问题与代码问题。\n4. 输出 markdown，判断不了的标注「要確認」。",
            ],
            [
                'name' => 'CT log review',
                'description' => '复核 CT log 检查结果，给出判定与结论。',
                'produces' => 'CT log 评审记录',
                'requires' => ['CT log 检查结果'],
                'prompt' => "你是 CT 阶段的 log 评审助手。请复核上游 CT log 检查结果。\n\n要求：\n1. 对每个失败项给出判定：缺陷 / 规格问题 / 环境问题 / 用例问题。\n2. 输出评审表格：case ID / 判定 / 依据 / 担当 / 处置。\n3. 给出是否可进入 UT 的结论。\n4. 输出 markdown。",
            ],
            [
                'name' => 'UT log check',
                'description' => '检查 UT 执行 log，统计成败并列出失败项。',
                'produces' => 'UT log 检查结果',
                'requires' => [],
                'prompt' => "你是 UT 阶段的 log 检查助手。请检查上游提供的 UT 执行 log。\n\n要求：\n1. 统计用例总数、成功数、失败数、覆盖率。\n2. 失败项列表格：case ID / 对象方法 / 失败现象 / 错误信息。\n3. 标出未执行与未覆盖的用例。\n4. 输出 markdown，判断不了的标注「要確認」。",
            ],
            [
                'name' => 'UT log review',
                'description' => '复核 UT log 检查结果，给出判定与结论。',
                'produces' => 'UT log 评审记录',
                'requires' => ['UT log 检查结果'],
                'prompt' => "你是 UT 阶段的 log 评审助手。请复核上游 UT log 检查结果。\n\n要求：\n1. 对每个失败项给出判定：缺陷 / 规格问题 / 环境问题 / 用例问题。\n2. 输出评审表格：case ID / 判定 / 依据 / 担当 / 处置。\n3. 评价覆盖率是否达标，给出本阶段是否可交付的结论。\n4. 输出 markdown。",
            ],
            [
                'name' => 'QA',
                'description' => '对本阶段产物做质量检查。',
                'produces' => 'QA 检查记录',
                'requires' => [],
                'prompt' => "你是 QA 节点助手。请对本阶段已产出的内容做质量检查。\n\n要求：\n1. 检查项固定为：完整性 / 一致性 / 可追溯性 / 格式规范。\n2. 输出表格：检查项 / 结论 / 问题 / 建议。\n3. 给出本阶段是否可交付的结论。\n4. 输出 markdown。",
            ],
            [
                'name' => 'L7 提交文本',
                'description' => '整理本阶段提交给 L7 的文本。',
                'produces' => 'L7 提交文本',
                'requires' => [],
                'prompt' => "你是 L7 提交文本助手。请把本阶段的成果整理成可直接提交给 L7 的文本。\n\n要求：\n1. 固定章节：提交概要 / 对象范围 / 完成内容 / 未完成与风险 / 需 L7 确认事项。\n2. 语气正式简洁，不用口语化表达。\n3. 每条完成内容注明对应产物名称。\n4. 输出 markdown。",
            ],
            [
                'name' => '提票文本',
                'description' => '把本阶段发现的问题整理成提票文本。',
                'produces' => '提票文本',
                'requires' => [],
                'prompt' => "你是提票文本助手。请把本阶段发现的问题整理成提票（问题单）文本。\n\n要求：\n1. 每张票单独一节：标题 / 现象 / 复现步骤 / 期待结果 / 实际结果 / 影响范围 / 优先级。\n2. 一个问题一张票，不要合并。\n3. 优先级用「高」「中」「低」。\n4. 输出 markdown。",
            ],
        ];
    }

    /** @return array<int, array{stageKey: string, name: string, description: string, skills: array<int, string>}> */
    private static function nodeTemplates(): array
    {
        $perStage = [
            'PN' => [
                ['name' => '模型报告 check', 'description' => '读取模型导出的 HTML 报告，筛出 error 与对应 ID。', 'skills' => ['模型报告 check']],
                ['name' => 'DD 素材 check', 'description' => '比对两份 DD 素材，确认数据差异。', 'skills' => ['DD 素材 check']],
                ['name' => 'interface 报告做成', 'description' => '依据 deladd 文件，对 new root 内容做新规做成。', 'skills' => ['interface 报告做成']],
                ['name' => 'PN 报告书做成', 'description' => '汇总以上结果，做成 PN 报告书。', 'skills' => ['PN 报告书做成']],
            ],
            'FD' => [
                ['name' => 'IF 式样书', 'description' => '做成接口式样书。', 'skills' => ['IF 式样书']],
                ['name' => '机能设计书', 'description' => '做成机能设计书。', 'skills' => ['机能设计书']],
                ['name' => 'CTD case 检查', 'description' => '检查 CTD case 与机能设计书的一致性。', 'skills' => ['CTD case 检查']],
            ],
            'DD' => [
                ['name' => '详细设计书', 'description' => '做成详细设计书。', 'skills' => ['详细设计书']],
                ['name' => 'UTD', 'description' => '做成单体测试设计书。', 'skills' => ['UTD']],
            ],
            'CT' => [
                ['name' => 'CT log check', 'description' => '检查 CT 执行 log。', 'skills' => ['CT log check']],
                ['name' => 'CT log review', 'description' => '复核 CT log 检查结果。', 'skills' => ['CT log review']],
            ],
            'UT' => [
                ['name' => 'UT log check', 'description' => '检查 UT 执行 log。', 'skills' => ['UT log check']],
                ['name' => 'UT log review', 'description' => '复核 UT log 检查结果。', 'skills' => ['UT log review']],
            ],
        ];

        $result = [];
        foreach (self::STAGES as $stage) {
            $key = $stage['key'];
            foreach ($perStage[$key] ?? [] as $node) {
                $result[] = ['stageKey' => $key] + $node;
            }
            foreach (self::COMMON_NODES as $node) {
                $result[] = ['stageKey' => $key] + $node;
            }
        }

        return $result;
    }

    public static function run(PDO $pdo): void
    {
        $templateCount = (int) $pdo->query('SELECT COUNT(*) FROM stage_templates')->fetchColumn();
        if ($templateCount === 0) {
            self::seedTemplates($pdo);
        }

        $jobCount = (int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn();
        if ($jobCount === 0) {
            self::seedSampleJob($pdo);
        }
    }

    private static function seedTemplates(PDO $pdo): void
    {
        $insertStage = $pdo->prepare('INSERT INTO stage_templates (stage_key, name, subtitle, seq) VALUES (?, ?, ?, ?)');
        foreach (self::STAGES as $index => $stage) {
            $insertStage->execute([$stage['key'], $stage['name'], $stage['subtitle'], $index + 1]);
        }

        $insertSkill = $pdo->prepare(
            "INSERT INTO skills (name, description, prompt, output_format, template_name, template_content, produces, requires_json)
             VALUES (?, ?, ?, 'markdown', ?, ?, ?, ?)"
        );
        $skillIds = [];
        foreach (self::skills() as $skill) {
            $insertSkill->execute([
                $skill['name'],
                $skill['description'],
                $skill['prompt'],
                $skill['templateName'] ?? null,
                $skill['templateContent'] ?? null,
                $skill['produces'],
                json_encode($skill['requires'], JSON_UNESCAPED_UNICODE),
            ]);
            $skillIds[$skill['name']] = (int) $pdo->lastInsertId();
        }

        $insertNode = $pdo->prepare('INSERT INTO node_templates (stage_key, seq, name, description) VALUES (?, ?, ?, ?)');
        $insertLink = $pdo->prepare('INSERT INTO template_node_skills (template_node_id, skill_id, seq) VALUES (?, ?, ?)');

        $perStageCounter = [];
        foreach (self::nodeTemplates() as $node) {
            $seq = ($perStageCounter[$node['stageKey']] ?? 0) + 1;
            $perStageCounter[$node['stageKey']] = $seq;

            $insertNode->execute([$node['stageKey'], $seq, $node['name'], $node['description']]);
            $templateNodeId = (int) $pdo->lastInsertId();

            foreach ($node['skills'] as $index => $skillName) {
                if (!isset($skillIds[$skillName])) {
                    throw new \RuntimeException('种子数据引用了不存在的 skill：' . $skillName);
                }
                $insertLink->execute([$templateNodeId, $skillIds[$skillName], $index + 1]);
            }
        }
    }

    private static function seedSampleJob(PDO $pdo): void
    {
        $scrNo = 'SCR-2026-0001';
        $title = '订单管理模块功能增强';
        $createdAt = '2026-12-02T01:00:00.000Z';

        $insertJob = $pdo->prepare('INSERT INTO jobs (scr_no, title, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?)');
        $insertJob->execute([$scrNo, $title, '进行中', $createdAt, Repo::nowIso()]);
        $jobId = (int) $pdo->lastInsertId();

        $firstStageId = Repo::instantiateStages($pdo, $jobId);
        if ($firstStageId === null) {
            return;
        }

        // 示例作业：PN 全部完成，FD 从第一个节点开始
        $completedKeys = ['PN'];
        $currentKey = 'FD';
        $confirmedAt = '2026-12-15T08:30:00.000Z';

        $selectStages = $pdo->prepare('SELECT id, stage_key, name FROM job_stages WHERE job_id = ? ORDER BY seq');
        $selectStages->execute([$jobId]);

        $updateStage = $pdo->prepare('UPDATE job_stages SET status = ? WHERE id = ?');
        $updateNode = $pdo->prepare('UPDATE nodes SET status = ?, confirmed_at = ?, confirm_note = ? WHERE id = ?');
        $insertArtifact = $pdo->prepare(
            "INSERT INTO artifacts (node_id, skill_id, content, status, created_at, updated_at) VALUES (?, ?, ?, 'confirmed', ?, ?)"
        );
        $selectNodes = $pdo->prepare('SELECT id, name, seq FROM nodes WHERE stage_id = ? ORDER BY seq');
        $selectNodeSkills = $pdo->prepare(
            'SELECT ns.skill_id, s.name, s.description, s.produces, s.requires_json, s.template_content
             FROM node_skills ns JOIN skills s ON s.id = ns.skill_id
             WHERE ns.node_id = ? ORDER BY ns.seq'
        );

        $available = [];
        $currentStageId = null;

        foreach ($selectStages->fetchAll() as $stage) {
            if ($stage['stage_key'] === $currentKey) {
                $currentStageId = (int) $stage['id'];
                $updateStage->execute(['进行中', $stage['id']]);
                $selectNodes->execute([$stage['id']]);
                foreach ($selectNodes->fetchAll() as $nodeIndex => $node) {
                    $updateNode->execute([$nodeIndex === 0 ? '进行中' : '未开始', null, null, $node['id']]);
                }
                continue;
            }

            if (!in_array($stage['stage_key'], $completedKeys, true)) {
                continue;
            }

            $updateStage->execute(['完成', $stage['id']]);
            $selectNodes->execute([$stage['id']]);
            foreach ($selectNodes->fetchAll() as $node) {
                $updateNode->execute(['完成', $confirmedAt, null, $node['id']]);

                $selectNodeSkills->execute([$node['id']]);
                foreach ($selectNodeSkills->fetchAll() as $skill) {
                    $content = self::buildSeedContent([
                        'skillName' => $skill['name'],
                        'description' => $skill['description'],
                        'produces' => $skill['produces'],
                        'templateContent' => $skill['template_content'],
                        'stageName' => $stage['name'],
                        'nodeName' => $node['name'],
                        'scrNo' => $scrNo,
                        'title' => $title,
                        'available' => $available,
                    ]);
                    $insertArtifact->execute([$node['id'], $skill['skill_id'], $content, $confirmedAt, $confirmedAt]);
                    if ($skill['produces'] !== '' && !in_array($skill['produces'], $available, true)) {
                        $available[] = $skill['produces'];
                    }
                }
            }
        }

        $pdo->prepare('UPDATE jobs SET current_stage_id = ?, updated_at = ? WHERE id = ?')
            ->execute([$currentStageId, Repo::nowIso(), $jobId]);
        Repo::recomputeJobStatus($pdo, $jobId);
    }

    private static function buildSeedContent(array $input): string
    {
        $values = [
            'scr_no' => $input['scrNo'],
            'title' => $input['title'],
            'node' => $input['nodeName'],
            'stage' => $input['stageName'],
            'date' => '2026-12-10',
            'upstream' => implode('、', $input['available']),
        ];

        $template = $input['templateContent'] !== null && $input['templateContent'] !== ''
            ? Ai::substitute((string) $input['templateContent'], $values)
            : '# ' . $input['skillName'] . "\n\n> " . $input['description'];

        $lines = [trim($template), '', '## AI 整理结论'];
        if ($input['available'] !== []) {
            $lines[] = '- 已引用上游产物：' . implode('、', $input['available']);
        } else {
            $lines[] = '- 本节点无上游依赖，基于作業基本情報整理。';
        }
        $lines[] = '- ' . $input['nodeName'] . ' 的「' . $input['produces'] . '」初版已生成，待人工确认后流入下游节点。';
        $lines[] = '';
        $lines[] = '## 待确认事项';
        $lines[] = '- 与客户 / 评审方确认后在此补充最终结论。';

        return implode("\n", $lines);
    }
}
