<?php
declare(strict_types=1);

/** @var array<int, array<string, mixed>> $jobs */
/** @var string $suggestedScrNo */
?>
<div class="page-head">
  <div>
    <h1>作业列表</h1>
    <p>一个 SCR 番号即一个作业容器，贯穿 PN → FD&amp;CTD → DD&amp;UTD → MK → CT → UT。</p>
  </div>
  <button class="button button--primary" type="button" data-dialog-open="new-job">新建作业</button>
</div>

<dialog class="dialog" id="new-job" aria-labelledby="new-job-title">
  <form class="dialog__form" method="post" action="/jobs">
    <div class="dialog__body">
      <h2 class="dialog__title" id="new-job-title">新建 SCR 作业</h2>
      <p class="dialog__hint">
        新建后会自动实例化 PN → FD&amp;CTD → DD&amp;UTD → MK → CT → UT 六个阶段，
        每个阶段按模板预置节点与 skill；用不上的阶段可以后续删除。
      </p>
      <label class="field">
        SCR 番号
        <input type="text" name="scr_no" placeholder="<?= e($suggestedScrNo) ?>" autocomplete="off">
        <span class="hint">留空自动生成：<?= e($suggestedScrNo) ?></span>
      </label>
      <label class="field">
        案件名 <span class="hint">必填</span>
        <input type="text" name="title" placeholder="例如：订单管理模块功能增强"
               autocomplete="off" required autofocus>
      </label>
    </div>
    <div class="dialog__actions">
      <button class="button" type="button" data-dialog-close>取消</button>
      <button class="button button--primary" type="submit">创建作业</button>
    </div>
  </form>
</dialog>

<div class="card" style="padding:0;overflow:hidden">
  <?php if ($jobs === []): ?>
    <div class="empty" style="border:0;border-radius:0">
      <p>还没有 SCR 作业，先新建一个开始编排。</p>
      <button class="button button--primary" type="button" data-dialog-open="new-job">新建作业</button>
    </div>
  <?php else: ?>
    <div class="table-scroll">
    <table class="jobs">
      <thead>
        <tr>
          <th aria-label="状态色条"></th>
          <th>SCR 番号</th>
          <th>案件名</th>
          <th>当前阶段</th>
          <th>阶段进度</th>
          <th>状态</th>
          <th>更新日時</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($jobs as $job): ?>
          <?php $href = '/jobs/' . (int) $job['id']; ?>
          <tr data-href="<?= e($href) ?>" onclick="window.location.href=this.dataset.href" tabindex="0"
              onkeydown="if(event.key==='Enter'||event.key===' '){event.preventDefault();window.location.href=this.dataset.href}">
            <td><span class="bar" style="background:<?= e(status_bar_color($job['status'])) ?>"></span></td>
            <td><span class="mono" style="font-weight:600"><?= e($job['scr_no']) ?></span></td>
            <td><?= e($job['title']) ?></td>
            <td><?= e($job['current_stage_name'] ?? '—') ?></td>
            <td>
              <div class="progress">
                <span class="progress-track">
                  <span class="progress-fill"
                        style="width:<?= (int) $job['stage_total'] > 0
                            ? round((int) $job['stage_done'] / (int) $job['stage_total'] * 100)
                            : 0 ?>%"></span>
                </span>
                <span class="mono"><?= (int) $job['stage_done'] ?>/<?= (int) $job['stage_total'] ?></span>
              </div>
            </td>
            <td><span class="badge <?= e(status_modifier($job['status'])) ?>"><?= e($job['status']) ?></span></td>
            <td><span class="muted"><?= e(format_timestamp($job['updated_at'])) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    </div>
  <?php endif; ?>
</div>
