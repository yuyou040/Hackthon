<?php
declare(strict_types=1);

/** 读取环境变量（可用系统环境变量或在项目根 .env.local 里以 KEY=VALUE 覆盖） */
function env_value(string $name, string $default = ''): string
{
    static $fileEnv = null;
    if ($fileEnv === null) {
        $fileEnv = [];
        $path = APP_ROOT . '/.env.local';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                $value = trim($value, " \t\"'");
                if ($value !== '') {
                    $fileEnv[trim($key)] = $value;
                }
            }
        }
    }

    $system = getenv($name);
    if ($system !== false && trim($system) !== '') {
        return trim($system);
    }
    return $fileEnv[$name] ?? $default;
}

/** HTML 转义输出 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

/** 一次性提示消息 */
function flash_set(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/** @return array<int, array{type: string, message: string}> */
function flash_take(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

/** 渲染视图，返回 HTML 字符串 */
function render(string $view, array $data = []): string
{
    extract($data, EXTR_SKIP);
    ob_start();
    require VIEWS_DIR . '/' . $view . '.php';
    return (string) ob_get_clean();
}

/** 渲染整页（套 layout） */
function render_page(string $view, array $data = [], string $title = ''): void
{
    $content = render($view, $data);
    $data['content'] = $content;
    $data['pageTitle'] = $title;
    echo render('layout', $data);
}

function format_timestamp(?string $iso): string
{
    if ($iso === null || $iso === '') {
        return '—';
    }
    $ts = strtotime($iso);
    return $ts === false ? $iso : date('Y-m-d H:i', $ts);
}

function status_modifier(string $status): string
{
    return match ($status) {
        '进行中' => 'status--progress',
        '待确认' => 'status--pending',
        '完成', '已完成' => 'status--done',
        default => 'status--idle',
    };
}

function status_bar_color(string $status): string
{
    return match ($status) {
        '进行中' => 'var(--brand)',
        '待确认' => 'var(--warn)',
        '完成', '已完成' => 'var(--ok)',
        default => 'var(--border-strong)',
    };
}

function is_mock_mode(): bool
{
    return env_value('AI_API_KEY', '') === '';
}

/** 主题：浅色 / 深色，存 cookie */
function current_theme(): string
{
    $theme = $_COOKIE['atf_theme'] ?? 'light';
    return $theme === 'dark' ? 'dark' : 'light';
}

/** 当前请求路径（不含 query） */
function current_path(): string
{
    $uri = $_SERVER['REQUEST_URI'] ?? '/';
    $path = parse_url($uri, PHP_URL_PATH);
    return is_string($path) && $path !== '' ? $path : '/';
}
