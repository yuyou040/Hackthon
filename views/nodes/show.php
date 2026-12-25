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
    <span class="muted">本节点按 skill 依赖自动吃到的上游产物</span>
  </div>

  <?php if ($detail['requirements'] === []): ?>
    <span class="muted">本节点不需要上游产物。</span>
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
      <?php $skillAction = $nodeBase . '/skills/' . (int) $skill['id']; ?>
      <div class="skill-card" id="skill-<?= (int) $skill['id'] ?>">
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

        <form method="post" action="<?= e($skillAction) ?>/save"
              data-run-url="<?= e($skillAction) ?>/run"
              data-run-status="<?= e($skillAction) ?>/run-status"
              data-skill-id="<?= (int) $skill['id'] ?>">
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
      <li><span>1</span>运行 skill，生成 <?= count($skills) ?> 份产物</li>
      <li><span>2</span>在左侧编辑并保存草稿</li>
      <li><span>3</span>提交人工确认（节点变为待确认）</li>
      <li><span>4</span>人工通过后产物锁定，流程推进到下一节点</li>
    </ol>

    <div class="message message--<?= $allReady ? 'success' : 'warn' ?>" style="margin:0">
      <?= $allReady
          ? '产物已就绪（' . count($skills) . ' 个 skill）'
          : '还有 skill 产物为空，暂不能提交或通过' ?>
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

<?php if (!$readOnly && $skills !== []): ?>
  <div class="run-overlay" id="run-overlay" hidden>
    <div class="run-overlay__box">
      <span class="spinner" aria-hidden="true"></span>
      <div class="stack" style="gap:2px">
        <strong>正在生成：<span data-run-label>产物</span></strong>
        <span class="muted" data-run-note>已提交后台生成，正在等模型返回…</span>
      </div>
    </div>
  </div>
<?php endif; ?>

<script>
  (function () {
    var overlay = document.getElementById('run-overlay');
    var label = overlay && overlay.querySelector('[data-run-label]');
    var note = overlay && overlay.querySelector('[data-run-note]');
    var box = overlay && overlay.querySelector('.run-overlay__box');
    var timer = null;

    function showOverlay(title, message) {
      if (!overlay) {
        return;
      }
      if (label) { label.textContent = title; }
      if (note) { note.textContent = message; }
      if (box) { box.classList.remove('run-overlay__box--error'); }
      overlay.hidden = false;
    }

    function stopPolling() {
      if (timer) {
        clearInterval(timer);
        timer = null;
      }
    }

    function fail(message) {
      stopPolling();
      if (!overlay) {
        window.alert(message);
        return;
      }
      if (label) { label.textContent = '生成失败'; }
      if (note) { note.textContent = message; }
      if (box) { box.classList.add('run-overlay__box--error'); }
    }

    document.addEventListener('input', function (event) {
      var target = event.target;
      if (!(target instanceof HTMLTextAreaElement) || target.name !== 'content') {
        return;
      }
      var card = target.closest('.skill-card');
      var counter = card && card.querySelector('.skill-card__count');
      if (counter) {
        counter.textContent = target.value.length + ' 字';
      }
    });

    function startPolling(form) {
      var statusUrl = form.getAttribute('data-run-status');
      var skillId = form.getAttribute('data-skill-id');
      var tries = 0;

      timer = setInterval(function () {
        tries += 1;
        if (tries > 240) {
          fail('等太久还没结果，刷新页面看实际状态，或再点一次重试。');
          return;
        }

        fetch(statusUrl, { credentials: 'same-origin' })
          .then(function (response) { return response.json(); })
          .then(function (state) {
            if (state.status === 'done') {
              stopPolling();
              if (note) { note.textContent = '已完成（' + state.chars + ' 字），正在刷新…'; }
              var hash = '#skill-' + skillId;
              if (window.location.hash !== hash) { window.location.hash = hash; }
              window.location.reload();
            } else if (state.status === 'failed') {
              fail(state.error || '模型没有返回内容。');
            }
          })
          .catch(function () { /* 单次轮询失败不打断，下一轮再试 */ });
      }, 1200);
    }

    // 点「运行 skill」只提交一个排队请求，页面立刻回来，然后轮询后台进度
    document.addEventListener('submit', function (event) {
      var form = event.target;
      var submitter = event.submitter;
      if (!(form instanceof HTMLFormElement) || !submitter) {
        return;
      }

      var runUrl = form.getAttribute('data-run-url');
      if (!runUrl || submitter.formAction !== new URL(runUrl, window.location.href).href) {
        return;
      }
      event.preventDefault();
      stopPolling();

      Array.prototype.forEach.call(form.querySelectorAll('button'), function (button) {
        button.disabled = true;
      });
      submitter.textContent = '排队中…';

      var card = form.closest('.skill-card');
      var name = card && card.querySelector('.skill-card__name');
      showOverlay(name ? name.textContent.trim() : '产物', '已提交后台生成，正在等模型返回…');

      fetch(runUrl, {
        method: 'POST',
        headers: { 'X-Requested-With': 'fetch' },
        credentials: 'same-origin'
      }).then(function (response) {
        return response.json();
      }).then(function (data) {
        if (!data.ok) {
          throw new Error(data.error || '提交失败');
        }
        startPolling(form);
      }).catch(function (error) {
        fail(error.message || '提交失败');
      });
    });
  })();
</script>
