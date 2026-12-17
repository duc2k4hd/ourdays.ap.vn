<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $tasks */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Công việc</h1>
        <p class="page-subtitle">Đánh dấu hoàn thành trực tiếp ngay trên danh sách</p>
    </div>
</div>

<div class="filter-chips-row" style="margin-bottom:16px;">
    <a href="/tasks" class="filter-chip<?= empty($currentFilter) ? ' is-active' : '' ?>">Tất cả</a>
    <a href="/tasks?filter=open" class="filter-chip<?= ($currentFilter ?? '') === 'open' ? ' is-active' : '' ?>">Cần làm</a>
    <a href="/tasks?filter=completed" class="filter-chip<?= ($currentFilter ?? '') === 'completed' ? ' is-active' : '' ?>">Đã hoàn thành</a>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($tasks === []): ?>
        <li class="flat-list-item"><span class="form-hint">Không có công việc nào.</span></li>
    <?php else: ?>
        <?php foreach ($tasks as $t): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <form method="POST" action="/tasks/<?= $view->ea($t['public_id']) ?>/toggle">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn btn-icon" aria-label="Đánh dấu hoàn thành">
                            <?= !empty($t['is_completed']) ? '☑' : '☐' ?>
                        </button>
                    </form>
                    <div>
                        <div style="font-weight:500;<?= !empty($t['is_completed']) ? 'text-decoration:line-through;color:var(--text-muted);' : '' ?>">
                            <?= $view->e($t['title']) ?>
                        </div>
                        <div class="form-hint">
                            <?php if (!empty($t['due_date'])): ?>Hạn: <?= $view->e($t['due_date']) ?> · <?php endif; ?>
                            <?= $view->e($t['workspace_name']) ?>
                        </div>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm công việc nhanh</h2>
<form method="POST" action="/tasks" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="task_title">Nội dung công việc *</label>
        <input class="form-input" id="task_title" name="title" type="text" required maxlength="200">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="due_date">Hạn chót</label>
            <input class="form-input" id="due_date" name="due_date" type="date">
        </div>
        <div class="form-group">
            <label class="form-label" for="priority">Mức ưu tiên</label>
            <select class="form-select" id="priority" name="priority">
                <option value="2">Trung bình</option>
                <option value="3">Cao</option>
                <option value="1">Thấp</option>
            </select>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Thêm công việc</button></div>
</form>
