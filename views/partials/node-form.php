<?php
declare(strict_types=1);

/**
 * 节点新增表单（插入 / 追加共用）
 * @var int $jobId
 * @var int $stageId
 * @var array<int, array<string, mixed>> $skills
 * @var int|null $afterNodeId
 * @var bool $atStart
 * @var string $label
 * @var bool $open
 */
?>
<details class="add-node" <?= $open ? 'open' : '' ?>>
  <summary>＋ <?= e($label) ?></summary>
  <form class="add-node-form" method="post" action="/jobs/<?= (int) $jobId ?>/stages/<?= (int) $stageId ?>/nodes">
    <input type="hidden" name="after_node_id" value="<?= $afterNodeId !== null ? (int) $afterNodeId : '' ?>">
    <input type="hidden" name="at_start" value="<?= $atStart ? '1' : '0' ?>">
    <label class="field">
      节点名称 <span class="hint">必填</span>
      <input type="text" name="name" required placeholder="例如：客户追加需求确认" autocomplete="off">
    </label>
    <label class="field">
      节点说明
      <textarea name="description" rows="2" placeholder="这个节点要产出什么、需要谁确认"
                style="font-family:inherit;font-size:13px"></textarea>
    </label>
    <div>
      <div class="muted" style="margin-bottom:6px">绑定 skill（按顺序执行，可多选）</div>
      <div class="skill-picker">
        <?php foreach ($skills as $skill): ?>
          <label>
            <input type="checkbox" name="skill_ids[]" value="<?= (int) $skill['id'] ?>">
            <span>
              <?= e($skill['name']) ?>
              <span class="muted">
                · 产出「<?= e($skill['produces']) ?>」
                <?= $skill['requires'] !== [] ? ' · 需要 ' . e(implode('、', $skill['requires'])) : ' · 无上游依赖' ?>
              </span>
            </span>
          </label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="row">
      <button class="button button--primary button--sm" type="submit">保存节点</button>
      <span class="muted">只影响这一份作业，不回写阶段模板。</span>
    </div>
  </form>
</details>
