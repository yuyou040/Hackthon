<?php
declare(strict_types=1);

/** @var int $jobId */
/** @var array<string, mixed> $detail */
/** @var bool $mockMode */

$node = $detail['node'];
$stage = $detail['stage'];
$job = $detail['job'];
$skills = $detail['skills'];
$upstream = $detail['upstream'];
$readOnly = $stage['status'] === '完成';
$confirmed = $node['status'] === '完成';
$allReady = $skills === [] || array_reduce(
    $skills,
    static fn (bool $carry, array $skill): bool => $carry && trim((string) $skill['content']) !== '',
    true
);
$provided = $detail['providedLabels'];
$missing = array_values(array_filter($detail['requirements'], static fn (string $label): bool => !in_array($label, $provided, true)));
$nodeBase = '/jobs/' . (int) $jobId . '/nodes/' . (int) $node['id'];
$artifactLabel = static fn (?string $status): string => match ($status) {
    'confirmed' => '已确认',
    'draft' => '草稿',
    default => '未生成',
};
$artifactClass = static fn (?string $status): string => match ($status) {
    'confirmed' => 'badge--ok',
    'draft' => 'badge--brand',
    default => 'badge--neutral',
};
?>
<a class="back-link" href="/jobs/<?= (int) $jobId ?>?stage=<?= (int) $stage['id'] ?>">
  ← 返回作业 <?= e($job['scr_no']) ?>
</a>

<div class="card">
  <div class="workspace-head">
    <div class="stack" style="gap:6px;min-width:0">
      <span class="mono muted"><?= e($job['scr_no']) ?></span>
      <span class="node-title"><?= e($node['name']) ?></span>
      <div class="row">
        <span class="badge <?= e(status_modifier($node['status'])) ?>"><?= e($node['status']) ?></span>
        <span class="muted">阶段：<?= e($stage['name']) ?>（<?= e($stage['subtitle']) ?>）· 节点顺序 #<?= (int) $node['seq'] ?></span>
        <?php if ($node['source'] === 'custom'): ?><span class="tag">自定义节点</span><?php endif; ?>
      </div>
    </div>
    <div class="stack" style="gap:2px;max-width:420px">
      <span class="muted">案件名</span>
      <span><?= e($job['title']) ?></span>
      <?php if ($node['description'] !== ''): ?>
        <span class="muted"><?= e($node['description']) ?></span>
      <?php endif; ?>
    </div>
  </div>
</div>

<?php if ($mockMode): ?>
  <div class="message message--warn">
    <strong>Mock 模式</strong>
    未配置 AI_API_KEY，「运行 skill」会生成本地占位产物，编辑 / 保存 / 提交 / 人工通过全流程都能点通。
  </div>
<?php endif; ?>

<?php if ($readOnly): ?>
  <div class="message message--info">该阶段已完成，节点工作区为只读。</div>
<?php endif; ?>

<div class="card">
  <div class="card-title">
    <h2>上游产物</h2>
    <span class="muted"><?= $skills === []
        ? '本节点未绑定 skill，下面列出更早阶段的全部产物供参考'
        : '本节点按 skill 依赖自动吃到的上游产物' ?></span>
  </div>

  <?php if ($detail['requirements'] === []): ?>
    <span class="muted"><?= $skills === [] ? '暂不校验依赖。' : '本节点不需要上游产物。' ?></span>
  <?php else: ?>
    <div class="row">
      <?php foreach ($detail['requirements'] as $label): ?>
        <span class="badge <?= in_array($label, $provided, true) ? 'badge--ok' : 'badge--warn' ?>">
          <?= in_array($label, $provided, true) ? '已就绪：' . e($label) : '缺失：' . e($label) ?>
        </span>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

  <?php if ($missing !== []): ?>
    <div class="message message--warn" style="margin-top:10px;margin-bottom:0">
      <strong>上游产物不完整</strong>
      缺失：<?= e(implode('、', $missing)) ?>。仍可生成初稿，但人工确认前请补齐或确认来源。
    </div>
  <?php endif; ?>

  <div style="margin-top:12px">
    <?php if ($upstream === []): ?>
      <span class="muted">当前还没有任何上游产物（这是本作业的第一个节点）。</span>
    <?php else: ?>
      <?php foreach ($upstream as $item): ?>
        <details class="upstream-item">
          <summary><?= e($item['produces']) ?> · <?= e($item['stage_name']) ?> / <?= e($item['node_name']) ?></summary>
          <pre class="content"><?= e($item['content']) ?></pre>
        </details>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>

<div class="workspace">
  <div class="stack" style="gap:12px">
    <?php if ($skills === []): ?>
      <div class="empty">该节点没有绑定 skill，可直接在右侧提交人工确认。</div>
    <?php endif; ?>

    <?php foreach ($skills as $index => $skill): ?>
      <?php
        $skillAction = $nodeBase . '/skills/' . (int) $skill['id'];
        $task = \App\Tasks::latest((int) $node['id'], (int) $skill['id']);
        $busy = !$readOnly && $task !== null && in_array($task['status'], ['pending', 'running'], true);
      ?>
      <div class="skill-card" id="skill-<?= (int) $skill['id'] ?>"
           data-skill-card data-produces="<?= e($skill['produces']) ?>">
        <div class="skill-card__head">
          <span class="skill-card__index">SKILL <?= $index + 1 ?></span>
          <span class="skill-card__name"><?= e($skill['name']) ?></span>
          <span class="badge <?= e($artifactClass($skill['artifact_status'])) ?>">
            <?= e($artifactLabel($skill['artifact_status'])) ?>
          </span>
        </div>
        <span class="muted"><?= e($skill['description']) ?></span>
        <div class="skill-card__meta">
          <span class="tag tag--brand">产出：<?= e($skill['produces']) ?></span>
          <?php if ($skill['requires'] !== []): ?>
            <span class="tag">需要：<?= e(implode('、', $skill['requires'])) ?></span>
          <?php else: ?>
            <span class="tag">无上游依赖</span>
          <?php endif; ?>
          <?php if ($skill['template_name'] !== null): ?>
            <span class="tag">模板：<?= e($skill['template_name']) ?></span>
          <?php endif; ?>
          <?php if ($skill['artifact_updated_at'] !== null): ?>
            <span class="muted">更新：<?= e(format_timestamp($skill['artifact_updated_at'])) ?></span>
          <?php endif; ?>
        </div>

        <?php if (trim((string) $skill['content']) === '' && !$readOnly): ?>
          <p class="skill-card__hint">点下面的「运行 skill」，模型生成的内容会直接写进这个框；也可以自己写。</p>
        <?php endif; ?>

        <div class="gen-panel" data-gen-panel <?= $busy ? '' : 'hidden' ?>>
          <div class="gen-panel__row">
            <span class="gen-panel__title"><?= e($skill['produces']) ?> 正在生成中…</span>
            <span class="gen-panel__percent" data-gen-percent>0%</span>
          </div>
          <div class="gen-panel__track"><span class="gen-panel__fill" data-gen-fill></span></div>
          <span class="gen-panel__stage" data-gen-stage>正在读取上游产物…</span>
        </div>

        <div class="result-card" data-result-card hidden>
          <div class="result-card__head">
            <span class="result-card__mark">✓</span>
            <div class="stack" style="gap:2px">
              <strong data-result-title><?= e($skill['produces']) ?> 已生成</strong>
              <span class="muted" data-result-meta></span>
            </div>
          </div>
          <p class="result-card__body">
            产物已写入下面的编辑框（<?= e($skill['produces']) ?>）。请确认内容无误后再保存草稿或提交人工确认。
          </p>
          <div class="row">
            <button type="button" class="button button--primary button--sm" data-result-open>查看并编辑</button>
            <button type="button" class="button button--sm" data-result-redo>重新生成</button>
          </div>
        </div>

        <form method="post" action="<?= e($skillAction) ?>/save"
              data-skill-form
              data-run-url="<?= e($skillAction) ?>/run"
              data-run-status="<?= e($skillAction) ?>/run-status"
              data-skill-id="<?= (int) $skill['id'] ?>"
              <?= $busy ? 'hidden' : '' ?>>
          <textarea name="content" rows="14" <?= $readOnly ? 'readonly' : '' ?>
                    placeholder="点击「运行 skill」生成初版，或直接在这里编写 / 修改产物。"><?= e($skill['content']) ?></textarea>
          <div class="skill-card__toolbar" style="margin-top:10px">
            <button class="button button--primary button--sm" type="submit"
                    formaction="<?= e($skillAction) ?>/run"
                    <?= $readOnly ? 'disabled' : '' ?>>运行 skill</button>
            <button class="button button--sm" type="submit" <?= $readOnly ? 'disabled' : '' ?>>保存草稿</button>
            <span class="skill-card__count"><?= mb_strlen((string) $skill['content']) ?> 字</span>
          </div>
        </form>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="confirm-panel">
    <div class="row">
      <h2>人工确认</h2>
      <span class="badge <?= e(status_modifier($node['status'])) ?>"><?= e($node['status']) ?></span>
    </div>

    <ol class="steps">
      <?php if ($skills === []): ?>
        <li><span>1</span>本节点还没绑定 skill，不需要运行</li>
        <li><span>2</span>规范准备好后，在作业页追加节点并勾上对应 skill</li>
        <li><span>3</span>提交人工确认（节点变为待确认）</li>
        <li><span>4</span>人工通过后流程推进到下一节点</li>
      <?php else: ?>
        <li><span>1</span>运行 skill，生成 <?= count($skills) ?> 份产物</li>
        <li><span>2</span>在左侧编辑并保存草稿</li>
        <li><span>3</span>提交人工确认（节点变为待确认）</li>
        <li><span>4</span>人工通过后产物锁定，流程推进到下一节点</li>
      <?php endif; ?>
    </ol>

    <div class="message message--<?= $allReady ? 'success' : 'warn' ?>" style="margin:0">
      <?php if ($skills === []): ?>
        该节点还没有绑定 skill，可直接人工通过；等真实规范准备好再挂上。
      <?php else: ?>
        <?= $allReady
            ? '产物已就绪（' . count($skills) . ' 个 skill）'
            : '还有 skill 产物为空，暂不能提交或通过' ?>
      <?php endif; ?>
    </div>

    <form method="post" action="<?= e($nodeBase) ?>/submit">
      <button class="button" type="submit" style="width:100%"
        <?= ($readOnly || $confirmed || !$allReady || $node['status'] === '待确认') ? 'disabled' : '' ?>>
        提交人工确认
      </button>
    </form>

    <form method="post" action="<?= e($nodeBase) ?>/approve" class="stack" style="gap:8px">
      <textarea name="note" rows="2" placeholder="确认备注（可选）"
                style="font-family:inherit;font-size:13px" <?= $readOnly ? 'readonly' : '' ?>></textarea>
      <button class="button button--primary" type="submit" style="width:100%"
        <?= ($readOnly || $confirmed || !$allReady) ? 'disabled' : '' ?>>
        人工通过并推进
      </button>
    </form>

    <form method="post" action="<?= e($nodeBase) ?>/reject" class="stack" style="gap:8px">
      <textarea name="note" rows="2" placeholder="驳回原因（可选，默认记录：人工驳回，请修改后重新提交）"
                style="font-family:inherit;font-size:13px"
                <?= ($readOnly || $node['status'] !== '待确认') ? 'readonly' : '' ?>></textarea>
      <button class="button button--danger" type="submit" style="width:100%"
        <?= ($readOnly || $confirmed || $node['status'] !== '待确认') ? 'disabled' : '' ?>>
        驳回修改
      </button>
    </form>

    <?php if ($node['confirmed_at'] !== null): ?>
      <span class="hint">
        已于 <?= e(format_timestamp($node['confirmed_at'])) ?> 人工通过<?= $node['confirm_note'] !== null ? '（备注：' . e($node['confirm_note']) . '）' : '' ?>
      </span>
    <?php elseif ($node['confirm_note'] !== null): ?>
      <span class="hint">最近确认备注：<?= e($node['confirm_note']) ?></span>
    <?php endif; ?>

    <span class="hint">
      确认门禁：产物未通过人工确认前，下游节点不会启动；阶段内最后一个节点通过后，本阶段自动完成并推进到下一阶段。
    </span>
  </div>
</div>

<?php /* 等待态和结果都放在卡片内部，不再用模态遮罩 */ ?>

<script>
  (function () {
    var TICK = 150;
    var STAGES = [
      [0, '正在读取上游产物…'],
      [16, '正在梳理依赖与模板…'],
      [34, '正在调用模型生成正文…'],
      [58, '正在整理章节结构…'],
      [74, '正在校对格式与术语…'],
      [84, '还在生成，马上就好…']
    ];

    function stageText(progress) {
      var text = STAGES[0][1];
      STAGES.forEach(function (pair) {
        if (progress >= pair[0]) { text = pair[1]; }
      });
      return text;
    }

    // 生成完成后，右侧门禁（提交 / 通过按钮）要跟着解除禁用
    function refreshGate() {
      var panel = document.querySelector('.confirm-panel');
      if (!panel) { return; }

      var texts = document.querySelectorAll('[data-skill-form] textarea[name="content"]');
      if (!texts.length) { return; }

      var ready = true;
      Array.prototype.forEach.call(texts, function (item) {
        if (!item.value.trim()) { ready = false; }
      });

      var statusBadge = panel.querySelector('.badge');
      var nodeStatus = statusBadge ? statusBadge.textContent.trim() : '';

      var message = panel.querySelector('.message');
      if (message) {
        message.className = 'message message--' + (ready ? 'success' : 'warn');
        message.textContent = ready
          ? '产物已就绪（' + texts.length + ' 个 skill）'
          : '还有 skill 产物为空，暂不能提交或通过';
      }

      Array.prototype.forEach.call(panel.querySelectorAll('button[type="submit"]'), function (button) {
        var text = button.textContent;
        if (text.indexOf('提交人工确认') >= 0) {
          button.disabled = !ready || nodeStatus === '待确认' || nodeStatus === '完成';
        } else if (text.indexOf('人工通过') >= 0) {
          button.disabled = !ready || nodeStatus === '完成';
        }
      });
    }

    function initCard(card) {
      var form = card.querySelector('[data-skill-form]');
      if (!form) { return; }

      var panel = card.querySelector('[data-gen-panel]');
      var result = card.querySelector('[data-result-card]');
      var fill = card.querySelector('[data-gen-fill]');
      var percent = card.querySelector('[data-gen-percent]');
      var stageEl = card.querySelector('[data-gen-stage]');
      var runUrl = form.getAttribute('data-run-url');
      var statusUrl = form.getAttribute('data-run-status');
      var produces = card.getAttribute('data-produces') || '产物';

      var progress = 0;
      var animTimer = null;
      var pollTimer = null;
      var startedAt = 0;

      function paint() {
        fill.style.width = progress.toFixed(1) + '%';
        percent.textContent = Math.round(progress) + '%';
        stageEl.textContent = stageText(progress);
      }

      function stopProgress() {
        if (animTimer) { clearInterval(animTimer); animTimer = null; }
      }

      function stopPolling() {
        if (pollTimer) { clearInterval(pollTimer); pollTimer = null; }
      }

      // 假进度：先快后慢、封顶 84%，真结果回来才补到 100，
      // 这样不会出现「一直 0% 干等」也不会「一瞬间跳完」
      function startProgress() {
        progress = 0;
        startedAt = Date.now();
        paint();
        stopProgress();
        animTimer = setInterval(function () {
          // 先快后慢、封顶 84%：大约 3 秒 ~14%、15 秒 ~50%、30 秒 ~75%，
          // 真结果回来才补到 100%，避免「干等半天」或「一瞬间跳完」
          progress += (85 - progress) * 0.008 + 0.04;
          if (progress > 84) { progress = 84 + Math.random(); }
          paint();
        }, TICK);
      }

      function beginRun() {
        stopPolling();
        result.hidden = true;
        form.hidden = true;
        panel.hidden = false;
        panel.classList.remove('gen-panel--error');
        startProgress();
        poll();
      }

      function enterDone(state) {
        stopProgress();
        stopPolling();
        progress = 100;
        fill.style.width = '100%';
        percent.textContent = '100%';
        stageEl.textContent = '已完成';

        var textarea = form.querySelector('textarea[name="content"]');
        if (textarea && typeof state.content === 'string') {
          textarea.value = state.content;
        }
        var counter = card.querySelector('.skill-card__count');
        if (counter && textarea) {
          counter.textContent = textarea.value.length + ' 字';
        }

        var badge = card.querySelector('.skill-card__head .badge');
        if (badge) {
          badge.className = 'badge badge--brand';
          badge.textContent = '草稿';
        }

        window.setTimeout(function () {
          panel.hidden = true;
          showResult(state);
        }, 420);

        refreshGate();
      }

      function showResult(state) {
        var seconds = Math.max(1, Math.round((Date.now() - startedAt) / 1000));
        var title = result.querySelector('[data-result-title]');
        var meta = result.querySelector('[data-result-meta]');
        if (title) { title.textContent = produces + ' 已生成'; }
        if (meta) { meta.textContent = state.chars + ' 字 · 用时约 ' + seconds + ' 秒'; }
        result.hidden = false;
        if (result.scrollIntoView) {
          result.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
        }
      }

      function enterError(message) {
        stopProgress();
        stopPolling();
        panel.hidden = false;
        panel.classList.add('gen-panel--error');
        percent.textContent = '失败';
        stageEl.textContent = message;
        form.hidden = false;
        Array.prototype.forEach.call(form.querySelectorAll('button'), function (button) {
          button.disabled = false;
        });
        var runButton = form.querySelector('button[formaction$="/run"]');
        if (runButton) { runButton.textContent = '运行 skill'; }
      }

      function poll() {
        var tries = 0;
        stopPolling();
        pollTimer = setInterval(function () {
          tries += 1;
          if (tries > 400) {
            enterError('等太久还没结果，刷新页面看看实际状态。');
            return;
          }
          fetch(statusUrl, { credentials: 'same-origin' })
            .then(function (response) { return response.json(); })
            .then(function (state) {
              if (state.status === 'done') {
                enterDone(state);
              } else if (state.status === 'failed') {
                enterError(state.error || '模型没有返回内容。');
              } else if (state.status === 'none') {
                enterError('没找到这次生成任务，重新点一次试试。');
              }
            })
            .catch(function () { /* 单次轮询失败不打断，下一轮再试 */ });
        }, 1200);
      }

      function submitRun() {
        fetch(runUrl, {
          method: 'POST',
          headers: { 'X-Requested-With': 'fetch' },
          credentials: 'same-origin'
        }).then(function (response) {
          return response.json();
        }).then(function (data) {
          if (!data.ok) { throw new Error(data.error || '提交失败'); }
        }).catch(function (error) {
          enterError(error.message || '提交失败');
        });
      }

      form.addEventListener('submit', function (event) {
        var submitter = event.submitter;
        if (!submitter) { return; }
        if (submitter.formAction !== new URL(runUrl, window.location.href).href) { return; }

        event.preventDefault();
        Array.prototype.forEach.call(form.querySelectorAll('button'), function (button) {
          button.disabled = true;
        });
        beginRun();
        submitRun();
      });

      var openButton = result.querySelector('[data-result-open]');
      if (openButton) {
        openButton.addEventListener('click', function () {
          result.hidden = true;
          form.hidden = false;
          Array.prototype.forEach.call(form.querySelectorAll('button'), function (button) {
            button.disabled = false;
          });
          var runButton = form.querySelector('button[formaction$="/run"]');
          if (runButton) { runButton.textContent = '运行 skill'; }
          var textarea = form.querySelector('textarea[name="content"]');
          if (textarea) { textarea.focus(); }
        });
      }

      var redoButton = result.querySelector('[data-result-redo]');
      if (redoButton) {
        redoButton.addEventListener('click', function () {
          beginRun();
          submitRun();
        });
      }

      // 刷新页面时后台还在跑：直接续上进度
      if (!panel.hidden) {
        startProgress();
        poll();
      }
    }

    document.addEventListener('input', function (event) {
      var target = event.target;
      if (!(target instanceof HTMLTextAreaElement) || target.name !== 'content') { return; }
      var card = target.closest('.skill-card');
      var counter = card && card.querySelector('.skill-card__count');
      if (counter) { counter.textContent = target.value.length + ' 字'; }
    });

    Array.prototype.forEach.call(document.querySelectorAll('[data-skill-card]'), initCard);
  })();
</script>
