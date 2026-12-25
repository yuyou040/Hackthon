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

    /** openai = 走 /chat/completions；ollama = 走原生 /api/chat（可关 thinking） */
    public static function provider(): string
    {
        return strtolower(env_value('AI_PROVIDER', 'openai'));
    }

    public static function maxTokens(): int
    {
        $value = (int) env_value('AI_MAX_TOKENS', '2048');
        return $value > 0 ? $value : 2048;
    }

    /** Ollama 原生接口根地址，容错去掉误写的 /v1 后缀 */
    private static function ollamaBase(): string
    {
        $base = rtrim(env_value('AI_BASE_URL', 'http://127.0.0.1:11434'), '/');
        return (string) preg_replace('#/v1$#', '', $base);
    }

    /** 输出字数上限；0 表示不限制（保持原版行为） */
    private static function maxChars(): int
    {
        return max(0, (int) env_value('AI_MAX_CHARS', '0'));
    }

    /** 模型驻留时长，避免 5 分钟卸载后每次冷启动重载 */
    private static function keepAlive(): string
    {
        $value = trim(env_value('AI_KEEP_ALIVE', '30m'));
        return $value !== '' ? $value : '30m';
    }

    /** 上下文窗口；小于 prompt 时 Ollama 会静默截断输入 */
    private static function contextSize(): int
    {
        $value = (int) env_value('AI_NUM_CTX', '8192');
        return $value >= 2048 ? $value : 8192;
    }

    private static function timeout(): int
    {
        $value = (int) env_value('AI_TIMEOUT', '300');
        return $value >= 30 ? $value : 300;
    }

    private const SYSTEM_PROMPT = '你是「AI 任务流程助手」中的 SCR 作业助手。严格按要求的输出格式产出内容；不要编造上游产物中不存在的事实；不确定的地方标注「要確認」。使用 markdown。';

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

        $content = self::provider() === 'ollama'
            ? self::generateViaOllama($detail, $skill)
            : self::generateViaOpenAi($detail, $skill);

        return ['content' => $content, 'mode' => 'live'];
    }

    /**
     * 发一个 JSON POST，返回 HTTP 状态码和响应体。
     * @return array{status: int, body: string}
     */
    private static function postJson(string $url, array $payload, int $connectTimeout, int $timeout): array
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => $connectTimeout,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . env_value('AI_API_KEY', 'ollama'),
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
        // PHP 的 curl 不读 Windows 系统证书库，项目内带一份 CA 包
        $caFile = APP_ROOT . '/certs/cacert.pem';
        if (is_file($caFile)) {
            $options[CURLOPT_CAINFO] = $caFile;
        }
        curl_setopt_array($ch, $options);

        $body = curl_exec($ch);
        if ($body === false) {
            $message = curl_error($ch);
            curl_close($ch);
            throw new \RuntimeException('模型调用失败：' . $message);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return ['status' => $status, 'body' => (string) $body];
    }

    /** OpenAI 兼容接口：POST {base}/chat/completions */
    private static function generateViaOpenAi(array $detail, array $skill): string
    {
        $payload = [
            'model' => self::modelName(),
            'temperature' => 0.3,
            'max_tokens' => self::maxTokens(),
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => self::buildLivePrompt($detail, $skill)],
            ],
        ];

        // 推理类模型（ERNIE 5.5、qwen3）会先花 token 写思维链，正文才在 content。
        // 思维链绝不能当正文落库——那等于把思考过程当成交付物。所以 content 为空时
        // 宁可放宽一次预算重试，也不取 reasoning / reasoning_content。
        $budgets = [self::maxTokens()];
        if (self::maxTokens() < 8192) {
            $budgets[] = 8192;
        }

        $reasoningLen = 0;
        foreach ($budgets as $index => $budget) {
            $payload['max_tokens'] = $budget;
            $res = self::postJson(self::baseUrl() . '/chat/completions', $payload, 20, self::timeout());
            if ($res['status'] < 200 || $res['status'] >= 300) {
                throw new \RuntimeException(
                    '模型调用失败（HTTP ' . $res['status'] . '）：' . (self::truncate($res['body'], 300) ?: '无返回内容')
                );
            }

            $data = json_decode($res['body'], true);
            $message = $data['choices'][0]['message'] ?? [];
            $content = $message['content'] ?? null;
            if (is_string($content) && trim($content) !== '') {
                return trim($content);
            }

            $reasoning = $message['reasoning'] ?? ($message['reasoning_content'] ?? '');
            $reasoningLen = is_string($reasoning) ? mb_strlen(trim($reasoning)) : 0;
        }

        throw new \RuntimeException(
            ($reasoningLen > 0
                ? '模型只写了 ' . $reasoningLen . ' 字的思考过程，正文被思考预算挤空'
                : '模型返回内容为空')
            . '：已依次试过 max_tokens=' . implode('/', $budgets) . ' 仍没拿到正文。'
            . '请调大 AI_MAX_TOKENS，或改用 AI_PROVIDER=ollama（那条路径会显式关掉 thinking）。'
        );
    }

    /** Ollama 原生接口：POST {base}/api/chat，显式 think=false 避免正文被思考挤空 */
    private static function generateViaOllama(array $detail, array $skill): string
    {
        $userPrompt = self::buildLivePrompt($detail, $skill);
        $numPredict = self::maxTokens();
        $maxChars = self::maxChars();
        if ($maxChars > 0) {
            $userPrompt .= "\n\n请把输出总长度控制在 " . $maxChars . " 字以内，优先保留关键结论和表格主要行，不要为凑长度扩写。";
            $numPredict = min($numPredict, max(512, (int) round($maxChars * 0.8)));
        }

        $payload = [
            'model' => self::modelName(),
            'stream' => false,
            'think' => false,
            'keep_alive' => self::keepAlive(),
            'options' => [
                'temperature' => 0.3,
                'num_predict' => $numPredict,
                'num_ctx' => self::contextSize(),
            ],
            'messages' => [
                ['role' => 'system', 'content' => self::SYSTEM_PROMPT],
                ['role' => 'user', 'content' => $userPrompt],
            ],
        ];

        $res = self::postJson(self::ollamaBase() . '/api/chat', $payload, 10, self::timeout());
        if ($res['status'] < 200 || $res['status'] >= 300) {
            throw new \RuntimeException(
                '模型调用失败（HTTP ' . $res['status'] . '）：' . (self::truncate($res['body'], 300) ?: '无返回内容')
            );
        }

        $data = json_decode($res['body'], true);
        $content = $data['message']['content'] ?? null;
        if (!is_string($content) || trim($content) === '') {
            $thinking = (string) ($data['message']['thinking'] ?? '');
            throw new \RuntimeException(
                '模型返回内容为空' . ($thinking !== ''
                    ? '（思考链 ' . mb_strlen($thinking) . ' 字，正文为空，说明该模型未接受 think=false 或 num_predict 太小）'
                    : '')
            );
        }

        return $content;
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
