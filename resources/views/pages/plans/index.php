<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $plans */
/** @var array<string, string> $statuses */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Kế hoạch đi chơi</h1>
        <p class="page-subtitle">Lên lịch trình, bình chọn, checklist và theo dõi ngân sách chuyến đi</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($plans === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có kế hoạch nào.</span></li>
    <?php else: ?>
        <?php foreach ($plans as $p): ?>
            <li class="flat-list-item">
                <a href="/plans/<?= $view->ea($p['public_id']) ?>" class="flat-list-main" style="color:inherit;flex:1;">
                    <span class="dot dot-green" aria-hidden="true"></span>
                    <div>
                        <div style="font-weight:600;"><?= $view->e($p['title']) ?></div>
                        <div class="form-hint">
                            <?= $view->e($statuses[$p['status'] ?? 'planning'] ?? '') ?>
                            <?php if (!empty($p['start_date'])): ?> · <?= $view->e($p['start_date']) ?><?php endif; ?>
                            · <?= $view->e($p['workspace_name']) ?>
                        </div>
                    </div>
                </a>
                <?php if (!empty($p['budget_amount'])): ?>
                    <span class="form-hint"><?= number_format((float) $p['budget_amount'], 0, ',', '.') ?>₫</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo kế hoạch mới</h2>
<form method="POST" action="/plans" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="plan_title">Tên kế hoạch *</label>
        <input class="form-input" id="plan_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Đi Cát Bà cuối tuần">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="start_date">Ngày bắt đầu</label>
            <input class="form-input" id="start_date" name="start_date" type="date">
        </div>
        <div class="form-group">
            <label class="form-label" for="end_date">Ngày kết thúc</label>
            <input class="form-input" id="end_date" name="end_date" type="date">
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="budget_amount">Ngân sách dự kiến (VND)</label>
        <input class="form-input" id="budget_amount" name="budget_amount" type="number" min="0" step="1000">
    </div>
    <div><button type="submit" class="btn btn-primary">+ Tạo kế hoạch</button></div>
</form>
