<?php
declare(strict_types=1);

/** @var int $jobId */
/** @var array<string, mixed> $detail */
/** @var array<string, mixed> $chain */
/** @var int $selectedStageId */
/** @var array<int, array<string, mixed>> $skills */

$job = $detail['job'];
$stages = $detail['stages'];
$currentStageId = $detail['currentStageId'];
$stageDone = count(array_filter($stages, static fn (array $stage): bool => $stage['status'] === '完成'));
$editable = $chain['stage']['status'] !== '完成';
$stageId = (int) $chain['stage']['id'];
$nodes = $chain['nodes'];
$nodeForm = static fn (array $data): string => render('partials/node-form', $data + [
    'jobId' => $jobId,
    'stageId' => $stageId,
    'skills' => $skills,
]);
?>
<a class="back-link" href="/">← 作业列表</a>

<div class="card">
  <div class="detail-head">
    <div class="stack" style="gap:6px;min-width:0">
      <span class="scr"><?= e($job['scr_no']) ?></span>
      <span style="font-size:15px"><?= e($job['title']) ?></span>
      <div class="row">
        <span class="badge <?= e(status_modifier($job['status'])) ?>"><?= e($job['status']) ?></span>
        <span class="muted">当前阶段：<?= e($job['current_stage_name'] ?? '—') ?></span>
        <span class="muted">创建：<?= e(format_timestamp($job['created_at'])) ?></span>
        <span class="muted">更新：<?= e(format_timestamp($job['updated_at'])) ?></span>
      </div>
    </div>
    <div class="stack" style="gap:6px;min-width:220px">
      <div class="row" style="align-items:baseline">
        <span class="mono" style="font-size:20px;font-weight:600;color:var(--brand)">
          <?= $stageDone ?>/<?= count($stages) ?>
        </span>
        <span class="muted">阶段已完成</span>
      </div>
      <span class="progress-track" style="width:220px">
        <span class="progress-fill"
              style="width:<?= count($stages) > 0 ? round($stageDone / count($stages) * 100) : 0 ?>%"></span>
      </span>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-title">
    <h2>阶段轴</h2>
    <span class="muted">顺序固定，不能插入新阶段；用不上的阶段可以删除，删除后不再显示。</span>
  </div>
  <div class="stage-axis">
    <?php foreach ($stages as $index => $stage): ?>
      <?php if ($index > 0): ?><span class="axis-arrow">→</span><?php endif; ?>
      <div class="stage-chip <?= (int) $stage['id'] === $currentStageId ? 'is-current' : '' ?>
                              <?= (int) $stage['id'] === $selectedStageId ? 'is-selected' : '' ?>">
        <a href="/jobs/<?= (int) $jobId ?>?stage=<?= (int) $stage['id'] ?>">
          <span class="stage-chip__name"><?= e($stage['name']) ?></span><br>
          <span class="stage-chip__sub"><?= e($stage['subtitle']) ?></span>
          <div class="stage-chip__meta">
            <span class="badge <?= e(status_modifier($stage['status'])) ?>"><?= e($stage['status']) ?></span>
            <span class="mono muted"><?= (int) $stage['node_done'] ?>/<?= (int) $stage['node_total'] ?> 节点</span>
          </div>
          <?php if ((int) $stage['id'] === $currentStageId): ?>
            <span class="stage-chip__flag">当前阶段</span>
          <?php endif; ?>
        </a>
        <?php if (count($stages) > 1): ?>
          <form class="stage-chip__delete" method="post"
                action="/jobs/<?= (int) $jobId ?>/stages/<?= (int) $stage['id'] ?>/delete"
                onsubmit="return confirm('删除「<?= e($stage['name']) ?>」会同时删除该阶段下的 <?= (int) $stage['node_total'] ?> 个节点及其产物，且不可恢复。继续？')">
            <button class="button button--ghost button--sm" type="submit" title="删除这个阶段">×</button>
          </form>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</div>

<div class="card">
  <div class="card-title" style="align-items:center">
    <div class="row">
      <span class="mono" style="font-size:16px;font-weight:600"><?= e($chain['stage']['name']) ?></span>
      <span class="muted"><?= e($chain['stage']['subtitle']) ?></span>
      <span class="badge <?= e(status_modifier($chain['stage']['status'])) ?>"><?= e($chain['stage']['status']) ?></span>
      <?php if ((int) $chain['stage']['id'] !== $currentStageId): ?>
        <span class="muted">正在查看非当前阶段（以阶段状态为准）</span>
      <?php endif; ?>
    </div>
    <span class="muted">
      <?= (int) $chain['stage']['node_done'] ?>/<?= (int) $chain['stage']['node_total'] ?> 节点完成 · 节点改动只影响本作业
    </span>
  </div>

  <?php if ($nodes === []): ?>
    <div class="empty">
      这个阶段还没有节点。
      <?php if ($editable): ?>
        <div style="margin-top:12px">
          <?= $nodeForm(['afterNodeId' => null, 'atStart' => true, 'label' => '追加第一个节点', 'open' => true]) ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php foreach ($nodes as $index => $node): ?>
    <?php if ($index > 0): ?>
      <div class="connector"><span></span></div>
    <?php endif; ?>

    <?php if ($editable): ?>
      <div class="insert-bar">
        <?= $nodeForm($index === 0
            ? ['afterNodeId' => null, 'atStart' => true, 'label' => '在开头插入节点', 'open' => false]
            : ['afterNodeId' => (int) $nodes[$index - 1]['id'], 'atStart' => false,
               'label' => '在「' . $nodes[$index - 1]['name'] . '」后插入', 'open' => false]) ?>
      </div>
    <?php endif; ?>

    <?php $nodeHref = '/jobs/' . (int) $jobId . '/nodes/' . (int) $node['id']; ?>
    <div class="node-card">
      <span class="node-card__index <?= $node['status'] === '进行中' ? 'is-active' : '' ?>"><?= (int) $node['seq'] ?></span>
      <div class="node-card__main">
        <div class="node-card__title">
          <span class="node-card__name"><a href="<?= e($nodeHref) ?>"><?= e($node['name']) ?></a></span>
          <span class="badge <?= e(status_modifier($node['status'])) ?>"><?= e($node['status']) ?></span>
          <?php if ($node['source'] === 'custom'): ?>
            <span class="tag">自定义</span>
          <?php endif; ?>
        </div>
        <?php if ($node['description'] !== ''): ?>
          <div class="node-card__desc"><?= e($node['description']) ?></div>
        <?php endif; ?>
        <?php if ($node['skills'] !== []): ?>
          <div class="node-card__tags">
            <?php foreach ($node['skills'] as $skillIndex => $skill): ?>
              <span class="tag tag--brand">
                <?= $skillIndex + 1 ?>. <?= e($skill['name']) ?> → <?= e($skill['produces']) ?>
              </span>
            <?php endforeach; ?>
          </div>
        <?php else: ?>
          <span class="muted mono">未绑定 skill（仅人工确认）</span>
        <?php endif; ?>
        <div class="node-card__footer">
          <a class="button button--ghost button--sm" href="<?= e($nodeHref) ?>">打开工作区 →</a>
          <?php if ($node['confirmed_at'] !== null): ?>
            <span class="muted">已验证 <?= e(format_timestamp($node['confirmed_at'])) ?></span>
          <?php endif; ?>
          <?php if ($node['confirm_note'] !== null): ?>
            <span class="muted">确认备注：<?= e($node['confirm_note']) ?></span>
          <?php endif; ?>
        </div>
      </div>
      <?php if ($editable): ?>
        <div class="node-card__actions">
          <form method="post" action="<?= e($nodeHref) ?>/delete"
                onsubmit="return confirm('删除「<?= e($node['name']) ?>」会同时移除它绑定的 skill 与已生成的产物，且不可恢复。继续？')">
            <button class="button button--ghost button--sm" type="submit" title="删除节点">×</button>
          </form>
        </div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if ($editable): ?>
    <div class="insert-bar" style="margin-top:12px">
      <?= $nodeForm(['afterNodeId' => null, 'atStart' => false, 'label' => '追加节点到本阶段末尾', 'open' => false]) ?>
    </div>
  <?php elseif ($nodes !== []): ?>
    <div class="message message--info" style="margin-top:12px">
      该阶段已完成，节点链只读；如需调整请在后续阶段处理。
    </div>
  <?php endif; ?>
</div>
