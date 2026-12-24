<?php
declare(strict_types=1);

namespace App;

final class Ai
{
    public static function isMockMode(): bool
    {
        return env_value('AI_API_KEY', '') === '';
    }

    public static function modelName(): string
    {
        return env_value('AI_MODEL', 'gpt-4o-mini');
    }

    public static function baseUrl(): string
    {
        return rtrim(env_value('AI_BASE_URL', 'https://api.openai.com/v1'), '/');
    }

    /** 把 {{占位符}} 替换为实际值；找不到的保留原样 */
    public static function substitute(string $text, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{\{\s*([\w.-]+)\s*\}\}/u',
            static fn (array $m): string => array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0],
            $text
        );
    }

    /** mock 模式下把找不到的占位符替换成待填写标记 */
    private static function mockSubstitute(string $text, array $values): string
    {
        $filled = self::substitute($text, $values);
        return (string) preg_replace_callback(
            '/\{\{\s*([\w.-]+)\s*\}\}/u',
            static fn (array $m): string => '〔待填写：' . $m[1] . '〕',
            $filled
        );
    }

    private static function truncate(string $text, int $limit): string
    {
        if (mb_strlen($text) <= $limit) {
            return $text;
        }
        return mb_substr($text, 0, $limit) . "\n\n…（内容过长已截断）";
    }

    /** @param array<int, array<string, mixed>> $upstream */
    private static function upstreamText(array $upstream): string
    {
        if ($upstream === []) {
            return '（本节点没有可用的上游产物）';
        }

        $parts = [];
        foreach ($upstream as $item) {
            $parts[] = '### ' . $item['produces'] . '（' . $item['stage_name'] . ' / ' . $item['node_name'] . "）\n"
                . self::truncate((string) $item['content'], 4000);
        }
        return implode("\n\n", $parts);
    }

    private static function commonValues(array $detail, array $skill): array
    {
        return [
            'scr_no' => $detail['job']['scr_no'],
            'title' => $detail['job']['title'],
            'stage' => $detail['stage']['name'],
            'node' => $detail['node']['name'],
            'skill' => $skill['name'],
            'produces' => $skill['produces'],
            'date' => date('Y-m-d'),
            'upstream' => self::upstreamText($detail['upstream']),
        ];
    }

    private static function buildLivePrompt(array $detail, array $skill): string
    {
        $values = self::commonValues($detail, $skill);
        $lines = [
            '## 作业信息',
            'SCR 番号：' . $detail['job']['scr_no'],
            '案件名：' . $detail['job']['title'],
            '阶段：' . $detail['stage']['name'] . '（' . $detail['stage']['subtitle'] . '）',
            '节点：' . $detail['node']['name'],
            '',
            '## skill 定义',
            '名称：' . $skill['name'],
            '产出物：' . $skill['produces'],
            '需要上游提供：' . ($skill['requires'] !== [] ? implode('、', $skill['requires']) : '无'),
            '输出格式：' . $skill['output_format'],
            '',
            '## 任务要求',
            self::substitute((string) $skill['prompt'], $values),
            '',
            '## 上游产物',
            self::upstreamText($detail['upstream']),
        ];

        if (($skill['template_content'] ?? null) !== null && $skill['template_content'] !== '') {
            $lines[] = '';
            $lines[] = '## 模板文件（' . ($skill['template_name'] ?? '模板') . '）';
            $lines[] = '请沿用模板结构，把无法确定的内容标注「要確認」，不要删除占位章节。';
            $lines[] = '';
            $lines[] = (string) $skill['template_content'];
        }

        $lines[] = '';
        $lines[] = '请输出完整的「' . $skill['produces'] . '」内容。';

        return implode("\n", $lines);
    }

    /**
     * 生成产物内容。
     * @return array{content: string, mode: 'mock'|'live'}
     */
    public static function generateArtifact(array $detail, array $skill): array
    {
        if (self::isMockMode()) {
            return ['content' => self::buildMockArtifact($detail, $skill), 'mode' => 'mock'];
        }

        $payload = [
            'model' => self::modelName(),
            'temperature' => 0.3,
            'messages' => [
                [
                    'role' => 'system',
                    'content' => '你是「AI 任务流程助手」中的 SCR 作业助手。严格按要求的输出格式产出内容；不要编造上游产物中不存在的事实；不确定的地方标注「要確認」。使用 markdown。',
                ],
                ['role' => 'user', 'content' => self::buildLivePrompt($detail, $skill)],
            ],
        ];

        $ch = curl_init(self::baseUrl() . '/chat/completions');
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 20,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . env_value('AI_API_KEY', ''),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        ]);

        $body = curl_exec($ch);
        if ($body === false) {
            $message = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('模型调用失败：' . $message);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($status < 200 || $status >= 300) {
            throw new \RuntimeException('模型调用失败（HTTP ' . $status . '）：' . (self::truncate((string) $body, 300) ?: '无返回内容'));
        }

        $data = json_decode((string) $body, true);
        $content = $data['choices'][0]['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            throw new \RuntimeException('模型返回内容为空');
        }

        return ['content' => $content, 'mode' => 'live'];
    }

    private static function buildMockArtifact(array $detail, array $skill): string
    {
        $values = [
            ...self::commonValues($detail, $skill),
            'customer_name' => '（示例客户）',
            'owner' => '（担当待定）',
            'background' => $detail['job']['title'] . ' 的业务背景整理（mock）。',
            'feature_1' => '按需补充功能需求条目（mock）',
            'module_name' => $detail['job']['title'] . ' 主模块',
        ];

        $template = ($skill['template_content'] ?? null) !== null && $skill['template_content'] !== ''
            ? self::mockSubstitute((string) $skill['template_content'], $values)
            : '# ' . $skill['name'] . "\n\n" . $skill['description'];

        $upstreamLines = $detail['upstream'] !== []
            ? array_map(
                static fn (array $item): string => '- ' . $item['produces'] . '（来自「' . $item['node_name'] . '」）',
                $detail['upstream']
            )
            : ['- 无上游产物，本节点独立产出。'];

        return implode("\n", [
            trim($template),
            '',
            '## 产出说明（mock）',
            '- skill：' . $skill['name'],
            '- SCR 番号：' . $detail['job']['scr_no'],
            '- 阶段 / 节点：' . $detail['stage']['name'] . ' / ' . $detail['node']['name'],
            '- 产出物：' . $skill['produces'],
            '- 生成模式：mock（未配置 AI_API_KEY，内容仅用于流程演示）',
            '',
            '## 上游输入',
            ...$upstreamLines,
            '',
            '## 要点',
            '1. 依据上游产物整理出本节点的初步结论。',
            '2. 标注需要人工确认的差异点与风险。',
            '3. 输出内容可直接编辑，人工通过后流入下游节点。',
            '',
            '## 待确认事项',
            '- 与客户 / 评审方确认后的最终结论请在此补充。',
        ]);
    }
}
