<?php
declare(strict_types=1);

/** @var string $content */
/** @var string $pageTitle */

$theme = current_theme();
$mockMode = is_mock_mode();
$back = e($_SERVER['REQUEST_URI'] ?? '/');
$flashes = flash_take();
?>
<!DOCTYPE html>
<html lang="zh-CN" data-theme="<?= e($theme) ?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle !== '' ? $pageTitle . ' · AI 任务流程助手' : 'AI 任务流程助手') ?></title>
  <link rel="stylesheet" href="/assets/tokens.css">
  <link rel="stylesheet" href="/assets/app.css">
</head>
<body>
  <header class="app-header">
    <a class="brand" href="/">
      <strong>AI 任务流程助手</strong>
      <span>SCR 作业编排 · PHP + SQLite</span>
    </a>
    <div class="header-spacer"></div>
    <div class="header-right">
      <span class="badge <?= $mockMode ? 'badge--warn' : 'badge--ok' ?>">
        <?= $mockMode ? 'Mock 模式（未配置 AI_API_KEY）' : '模型已接入' ?>
      </span>
      <a class="button button--sm button--ghost"
         href="/theme/<?= $theme === 'dark' ? 'light' : 'dark' ?>?back=<?= $back ?>">
        <?= $theme === 'dark' ? '浅色模式' : '深色模式' ?>
      </a>
    </div>
  </header>

  <main class="main">
    <?php foreach ($flashes as $flash): ?>
      <div class="message message--<?= e($flash['type'] === 'success' ? 'success' : 'error') ?>">
        <?= e($flash['message']) ?>
      </div>
    <?php endforeach; ?>

    <?= $content ?>
  </main>

  <p class="footer-note">一个 SCR 番号即一个作业容器 · 五阶段固定 · 节点链可增删 · 人工确认后推进</p>

  <script>
    // 只做对话框的开合：焦点陷阱、Esc 关闭、遮罩都由原生 <dialog> 负责
    document.addEventListener('click', function (event) {
      var opener = event.target.closest('[data-dialog-open]');
      if (opener) {
        var target = document.getElementById(opener.getAttribute('data-dialog-open'));
        if (target) { target.showModal(); }
        return;
      }
      var closer = event.target.closest('[data-dialog-close]');
      if (closer) {
        var host = closer.closest('dialog');
        if (host) { host.close(); }
        return;
      }
      // 点遮罩关闭：命中 dialog 自身而不是内部内容
      if (event.target instanceof HTMLDialogElement) { event.target.close(); }
    });
  </script>
</body>
</html>
