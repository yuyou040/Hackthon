<?php
declare(strict_types=1);

namespace App;

use PDO;

final class Seed
{
    private const STAGES = [
        ['key' => 'PN', 'name' => 'PN', 'subtitle' => '事前調査'],
        ['key' => 'FD&CTD', 'name' => 'FD&CTD', 'subtitle' => '設計書作成'],
        ['key' => 'DD&UTD', 'name' => 'DD&UTD', 'subtitle' => '詳細設計・UT設計'],
        ['key' => 'MK', 'name' => 'MK', 'subtitle' => '資料作成'],
        ['key' => 'CT', 'name' => 'CT', 'subtitle' => '結合試験'],
        ['key' => 'UT', 'name' => 'UT', 'subtitle' => '単体試験'],
    ];

    private const SURVEY_TEMPLATE = <<<'MD'
# 調查表（SCR {{scr_no}}）

- 案件名：{{title}}
- 客户名：{{customer_name}}
- 担当：{{owner}}
- 作成日：{{date}}

## 1. 背景与目的
{{background}}

## 2. 功能需求
| No | 需求 | 优先级 | 备注 |
| --- | --- | --- | --- |
| 1 | {{feature_1}} | 中 |  |

## 3. 非功能需求
- 性能：
- 可用性：

## 4. 约束与前提

## 5. 待确认事项
MD;

    private const FD_TEMPLATE = <<<'MD'
# FD 設計書（SCR {{scr_no}}）

- 案件名：{{title}}
- 模块：{{module_name}}
- 作成日：{{date}}

## 1. 概要

## 2. 画面 / 接口一览

## 3. 处理流程

## 4. 异常处理

## 5. 变更履历
| 版 | 日付 | 内容 | 担当 |
| --- | --- | --- | --- |
| 1.0 | {{date}} | 初版 | {{owner}} |
MD;

    /** @return array<int, array<string, mixed>> */
    private static function skills(): array
    {
        return [
            [
                'name' => '调查表摘要',
                'description' => '把客户访谈与需求要点整理成标准調查表，不确定项明确标注「要確認」。',
                'produces' => '调查表',
                'requires' => [],
                'templateName' => '調查表模板.md',
                'templateContent' => self::SURVEY_TEMPLATE,
                'prompt' => "你是 SCR 作业的售前调查助手。请基于以下信息生成结构化的調查表。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n上游产物：\n{{upstream}}\n\n要求：\n1. 按模板结构输出「調查表」，涵盖背景、功能需求、非功能需求、约束、待确认事项。\n2. 不确定的信息标注「要確認」，不要编造客户事实。\n3. 输出 markdown。",
            ],
            [
                'name' => '需求确认纪要',
                'description' => '整理与客户确认后的需求结论、分歧点与后续待办。',
                'produces' => '需求确认纪要',
                'requires' => ['调查表'],
                'prompt' => "你是 SCR 作业的需求确认助手。基于上游产物整理需求确认纪要。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n节点：{{node}}（阶段：{{stage}}）\n上游产物：\n{{upstream}}\n\n要求：分「已确认」「待确认」「风险」三节，逐条列出并给出负责人建议，输出 markdown。",
            ],
            [
                'name' => 'FD 设计书起草',
                'description' => '依据調查表与模板起草 FD 設計書初版，覆盖画面、接口与异常处理。',
                'produces' => 'FD 设计书',
                'requires' => ['调查表'],
                'templateName' => 'FD設計書模板.md',
                'templateContent' => self::FD_TEMPLATE,
                'prompt' => "你是 SCR 作业的 FD 设计助手。请依据上游调查表起草 FD 設計書。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n节点：{{node}}\n上游产物：\n{{upstream}}\n\n要求：\n1. 沿用模板章节，补齐画面 / 接口一览、处理流程、异常处理。\n2. 每条设计都要能追溯到调查表里的需求编号。\n3. 输出 markdown，避免空章节。",
            ],
            [
                'name' => 'FD 自检清单',
                'description' => '对刚起草的 FD 做一致性、可测试性、遗漏项自检。',
                'produces' => 'FD 自检清单',
                'requires' => ['FD 设计书'],
                'prompt' => "你是 FD 评审助手。请对 FD 设计书做自检。\n\nSCR 番号：{{scr_no}}\n上游产物：\n{{upstream}}\n\n要求：输出检查项表格（检查点 / 结果 / 说明 / 建议修正），并给出是否可提交评审的结论。",
            ],
            [
                'name' => 'CTD 检查报告',
                'description' => '检查 CTD 与 FD 的一致性，输出差异与修正建议。',
                'produces' => 'CTD 检查报告',
                'requires' => ['FD 设计书'],
                'prompt' => "你是 CTD 检查助手。请核对 CTD 内容与上游 FD 设计书是否一致。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n上游产物：\n{{upstream}}\n\n要求：列出「一致项」「差异项」「缺失项」，差异项给出修正建议与影响范围，输出 markdown。",
            ],
            [
                'name' => 'DD 文件检查报告',
                'description' => '检查 DD 文件完整性、与 FD 的追溯关系，输出问题清单。',
                'produces' => 'DD 检查报告',
                'requires' => ['FD 设计书', 'CTD 检查报告'],
                'prompt' => "你是 DD 检查助手。请检查 DD 文件与上游 FD / CTD 的整合性。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n节点：{{node}}\n上游产物：\n{{upstream}}\n\n要求：输出检查结果表格（检查项 / 结论 / 证据 / 待修正），并汇总阻塞项数量。",
            ],
            [
                'name' => 'Model 报告检查',
                'description' => '核对 Model 报告与 DD 的一致性、命名规范与可维护性。',
                'produces' => 'Model 检查报告',
                'requires' => ['DD 检查报告'],
                'prompt' => "你是 Model 报告检查助手。请依据上游 DD 检查结论复核 Model 报告。\n\nSCR 番号：{{scr_no}}\n上游产物：\n{{upstream}}\n\n要求：列出 Model 与 DD 的对应关系、命名规范问题、可维护性风险，输出 markdown。",
            ],
            [
                'name' => 'MK 资料汇编',
                'description' => '把前期设计与检查结论汇编为 MK 说明资料。',
                'produces' => 'MK 资料',
                'requires' => ['DD 检查报告', 'Model 检查报告'],
                'prompt' => "你是 MK 资料助手。请把上游设计与检查产物汇编成 MK 说明资料。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n上游产物：\n{{upstream}}\n\n要求：包含背景、方案概要、设计要点、检查结论、遗留风险、评审关注点，输出 markdown。",
            ],
            [
                'name' => 'MK 评审记录',
                'description' => '整理 MK 评审意见、决议与行动项。',
                'produces' => 'MK 评审记录',
                'requires' => ['MK 资料'],
                'prompt' => "你是 MK 评审记录助手。请基于上游 MK 资料整理评审记录。\n\nSCR 番号：{{scr_no}}\n上游产物：\n{{upstream}}\n\n要求：输出评审意见列表（意见 / 决议 / 担当 / 期限），并标注阻塞项。",
            ],
            [
                'name' => 'CT 用例设计',
                'description' => '基于 FD 设计书设计 CT 用例，覆盖正常系与异常系。',
                'produces' => 'CT 用例',
                'requires' => ['FD 设计书'],
                'prompt' => "你是 CT 用例设计助手。请依据上游 FD 设计书设计结合测试用例。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n节点：{{node}}\n上游产物：\n{{upstream}}\n\n要求：用例表格包含 ID / 场景 / 前置条件 / 步骤 / 期待结果 / 优先级，覆盖异常系与边界值，输出 markdown。",
            ],
            [
                'name' => 'CT 结果确认',
                'description' => '汇总 CT 执行结果、缺陷与回归结论。',
                'produces' => 'CT 报告',
                'requires' => ['CT 用例'],
                'prompt' => "你是 CT 结果确认助手。请根据上游 CT 用例与执行情况整理结果。\n\nSCR 番号：{{scr_no}}\n上游产物：\n{{upstream}}\n\n要求：输出执行统计、缺陷一览（等级 / 状态 / 影响）、残留风险与是否可进入 UT 的结论。",
            ],
            [
                'name' => 'UT 用例与报告',
                'description' => '依据 DD 检查结论生成 UT 用例与执行报告骨架。',
                'produces' => 'UT 报告',
                'requires' => ['DD 检查报告'],
                'prompt' => "你是 UT 助手。请依据上游 DD 检查结论生成 UT 用例与执行报告。\n\nSCR 番号：{{scr_no}}\n案件名：{{title}}\n节点：{{node}}\n上游产物：\n{{upstream}}\n\n要求：输出用例表格与执行结果模板（用例 / 覆盖率 / 结果 / 备注），并列出未覆盖点，输出 markdown。",
            ],
            [
                'name' => 'UT 报告审阅',
                'description' => '审阅 UT 报告完整性与覆盖率，给出可否交付的结论。',
                'produces' => 'UT 审阅记录',
                'requires' => ['UT 报告'],
                'prompt' => "你是 UT 审阅助手。请审阅上游 UT 报告。\n\nSCR 番号：{{scr_no}}\n上游产物：\n{{upstream}}\n\n要求：输出审阅结论（通过 / 有条件通过 / 驳回）、覆盖率评价、遗留问题与交付建议。",
            ],
        ];
    }

    /** @return array<int, array{stageKey: string, name: string, description: string, skills: array<int, string>}> */
    private static function nodeTemplates(): array
    {
        return [
            ['stageKey' => 'PN', 'name' => '調查表作成', 'description' => '根据客户访谈整理标准調查表。', 'skills' => ['调查表摘要']],
            ['stageKey' => 'PN', 'name' => '需求確認', 'description' => '与客户确认需求范围并留下纪要。', 'skills' => ['需求确认纪要']],
            ['stageKey' => 'FD&CTD', 'name' => 'FD 設計書作成', 'description' => '起草 FD 設計書并完成自检。', 'skills' => ['FD 设计书起草', 'FD 自检清单']],
            ['stageKey' => 'FD&CTD', 'name' => 'CTD 檢查', 'description' => '核对 CTD 与 FD 的一致性。', 'skills' => ['CTD 检查报告']],
            ['stageKey' => 'DD&UTD', 'name' => 'DD 文件检查', 'description' => '检查 DD 文件的完整性与追溯关系。', 'skills' => ['DD 文件检查报告']],
            ['stageKey' => 'DD&UTD', 'name' => 'Model 报告检查', 'description' => '复核 Model 报告与 DD 的一致性。', 'skills' => ['Model 报告检查']],
            ['stageKey' => 'MK', 'name' => 'MK 資料作成', 'description' => '汇编 MK 说明资料。', 'skills' => ['MK 资料汇编']],
            ['stageKey' => 'MK', 'name' => 'MK 評審', 'description' => '组织 MK 评审并记录决议。', 'skills' => ['MK 评审记录']],
            ['stageKey' => 'CT', 'name' => 'CT 実施', 'description' => '设计并执行结合测试。', 'skills' => ['CT 用例设计']],
            ['stageKey' => 'CT', 'name' => 'CT 結果確認', 'description' => '确认 CT 结果与残留风险。', 'skills' => ['CT 结果确认']],
            ['stageKey' => 'UT', 'name' => 'UT 実施', 'description' => '设计并执行单体测试。', 'skills' => ['UT 用例与报告']],
            ['stageKey' => 'UT', 'name' => 'UT 報告', 'description' => '审阅 UT 报告并给出交付结论。', 'skills' => ['UT 报告审阅']],
        ];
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

        $completedKeys = ['PN', 'FD&CTD', 'DD&UTD', 'MK'];
        $currentKey = 'CT';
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
