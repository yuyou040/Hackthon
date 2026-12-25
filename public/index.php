<?php
declare(strict_types=1);

use App\Database;
use App\Queries;
use App\Tasks;
use App\Workflow;

require dirname(__DIR__) . '/app/bootstrap.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = rtrim(current_path(), '/');
if ($path === '') {
    $path = '/';
}

/** 渲染 404 */
function not_found(): void
{
    http_response_code(404);
    render_page('404', ['title' => '页面不存在'], '页面不存在');
    exit;
}

/** 读取整数路由参数 */
function int_param(string $value): int
{
    return (int) $value;
}

/** 执行写操作：捕获异常，失败时带着提示回到 $back */
function handle_action(callable $action, string $back, string $success = ''): void
{
    try {
        $action();
        if ($success !== '') {
            flash_set('success', $success);
        }
        redirect($back);
    } catch (\Throwable $error) {
        flash_set('error', $error->getMessage());
        redirect($back);
    }
}

// ---------------------------------------------------------------- GET

if ($method === 'GET' && $path === '/') {
    render_page('jobs/index', [
        'jobs' => Queries::listJobs(),
        'suggestedScrNo' => Workflow::suggestScrNo(),
    ], '作业列表');
    exit;
}

if ($method === 'GET' && preg_match('#^/theme/(light|dark)$#', $path, $m) === 1) {
    setcookie('atf_theme', $m[1], [
        'expires' => time() + 86400 * 180,
        'path' => '/',
        'samesite' => 'Lax',
    ]);
    $back = $_GET['back'] ?? '/';
    redirect(is_string($back) && str_starts_with($back, '/') ? $back : '/');
}

if ($method === 'GET' && preg_match('#^/jobs/(\d+)$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $detail = Queries::getJobDetail($jobId);
    if ($detail === null) {
        not_found();
    }

    $requested = isset($_GET['stage']) ? (int) $_GET['stage'] : 0;
    $stageIds = array_map(static fn (array $stage): int => (int) $stage['id'], $detail['stages']);
    $fallback = $detail['currentStageId'] ?? ($stageIds[0] ?? null);
    $selectedStageId = in_array($requested, $stageIds, true) ? $requested : $fallback;
    if ($selectedStageId === null) {
        not_found();
    }

    $chain = Queries::getStageChain($selectedStageId);
    if ($chain === null) {
        not_found();
    }

    render_page('jobs/show', [
        'jobId' => $jobId,
        'detail' => $detail,
        'chain' => $chain,
        'selectedStageId' => $selectedStageId,
        'skills' => Queries::listSkills(),
    ], $detail['job']['scr_no']);
    exit;
}

if ($method === 'GET' && preg_match('#^/jobs/(\d+)/nodes/(\d+)$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    $detail = Queries::getNodeDetail($nodeId);
    if ($detail === null || (int) $detail['job']['id'] !== $jobId) {
        not_found();
    }

    render_page('nodes/show', [
        'jobId' => $jobId,
        'detail' => $detail,
        'mockMode' => \App\Ai::isMockMode(),
    ], $detail['node']['name']);
    exit;
}

// ---------------------------------------------------------------- POST

if ($method === 'POST' && $path === '/jobs') {
    $scrNo = trim((string) ($_POST['scr_no'] ?? ''));
    $title = trim((string) ($_POST['title'] ?? ''));

    try {
        $jobId = Workflow::createJob($scrNo, $title);
    } catch (\Throwable $error) {
        flash_set('error', $error->getMessage());
        redirect('/');
    }
    redirect('/jobs/' . $jobId);
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/stages/(\d+)/delete$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $stageId = int_param($m[2]);
    handle_action(
        static fn () => Workflow::deleteStage($stageId),
        '/jobs/' . $jobId,
        '阶段已删除。'
    );
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/stages/(\d+)/nodes$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $stageId = int_param($m[2]);
    $atStart = ($_POST['at_start'] ?? '') === '1';
    $afterNodeId = isset($_POST['after_node_id']) && $_POST['after_node_id'] !== ''
        ? (int) $_POST['after_node_id']
        : null;
    $skillIds = array_map('intval', (array) ($_POST['skill_ids'] ?? []));

    handle_action(
        static fn () => Workflow::addNode(
            $stageId,
            $atStart ? null : $afterNodeId,
            $atStart,
            (string) ($_POST['name'] ?? ''),
            (string) ($_POST['description'] ?? ''),
            $skillIds
        ),
        '/jobs/' . $jobId . '?stage=' . $stageId,
        '节点已创建。'
    );
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/delete$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    $detail = Queries::getNodeDetail($nodeId);
    $stageId = $detail['stage']['id'] ?? null;
    $back = $stageId !== null ? '/jobs/' . $jobId . '?stage=' . $stageId : '/jobs/' . $jobId;

    handle_action(
        static fn () => Workflow::deleteNode($nodeId),
        $back,
        '节点已删除。'
    );
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/skills/(\d+)/(save|run)$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    $skillId = int_param($m[3]);
    $action = $m[4];
    $back = '/jobs/' . $jobId . '/nodes/' . $nodeId;

    if ($action === 'save') {
        handle_action(
            static fn () => Workflow::saveArtifact($nodeId, $skillId, (string) ($_POST['content'] ?? '')),
            $back,
            '已保存草稿。'
        );
    }

    // 「运行 skill」只入队，真正的模型调用交给独立 CLI 进程，页面立刻返回
    $wantsJson = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

    try {
        $taskId = Workflow::enqueueSkill($nodeId, $skillId);
    } catch (\Throwable $error) {
        if ($wantsJson) {
            http_response_code(422);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => $error->getMessage()], JSON_UNESCAPED_UNICODE);
            exit;
        }
        flash_set('error', $error->getMessage());
        redirect($back . '#skill-' . $skillId);
    }

    if ($wantsJson) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => true, 'taskId' => $taskId], JSON_UNESCAPED_UNICODE);
        exit;
    }

    flash_set('success', '已提交后台生成，完成后页面会自动刷新。');
    redirect($back . '#skill-' . $skillId);
}

// 前端轮询：读最近一次后台任务的状态；已完成时顺手把产物正文带回去，页面不用刷新
if ($method === 'GET' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/skills/(\d+)/run-status$#', $path, $m) === 1) {
    Tasks::reap();
    $nodeId = int_param($m[2]);
    $skillId = int_param($m[3]);
    $latest = Tasks::latest($nodeId, $skillId);

    header('Content-Type: application/json; charset=utf-8');
    if ($latest === null) {
        echo json_encode(['status' => 'none'], JSON_UNESCAPED_UNICODE);
        exit;
    }

    $payload = [
        'status' => $latest['status'],
        'taskId' => (int) $latest['id'],
        'chars' => (int) $latest['chars'],
        'error' => $latest['error'],
    ];

    if ($latest['status'] === Tasks::DONE) {
        $stmt = Database::pdo()->prepare(
            'SELECT content, status, updated_at FROM artifacts WHERE node_id = ? AND skill_id = ?'
        );
        $stmt->execute([$nodeId, $skillId]);
        $artifact = $stmt->fetch();
        if ($artifact !== false) {
            $payload['content'] = (string) $artifact['content'];
            $payload['artifactStatus'] = (string) $artifact['status'];
            $payload['updatedAt'] = format_timestamp((string) $artifact['updated_at']);
        }
    }

    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/submit$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    handle_action(
        static fn () => Workflow::submitNode($nodeId),
        '/jobs/' . $jobId . '/nodes/' . $nodeId,
        '已提交人工确认。'
    );
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/approve$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    $note = (string) ($_POST['note'] ?? '');

    try {
        $result = Workflow::approveNode($nodeId, $note);
        flash_set('success', '节点已通过人工确认。');
        $nextNodeId = $result['nextNodeId'];
        redirect($nextNodeId !== null ? '/jobs/' . $jobId . '/nodes/' . $nextNodeId : '/jobs/' . $jobId);
    } catch (\Throwable $error) {
        flash_set('error', $error->getMessage());
        redirect('/jobs/' . $jobId . '/nodes/' . $nodeId);
    }
}

if ($method === 'POST' && preg_match('#^/jobs/(\d+)/nodes/(\d+)/reject$#', $path, $m) === 1) {
    $jobId = int_param($m[1]);
    $nodeId = int_param($m[2]);
    handle_action(
        static fn () => Workflow::rejectNode($nodeId, (string) ($_POST['note'] ?? '')),
        '/jobs/' . $jobId . '/nodes/' . $nodeId,
        '已驳回，节点回到进行中。'
    );
}

not_found();
