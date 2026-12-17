<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $items */
/** @var array<string, string> $statuses */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Danh sách mong muốn</h1>
        <p class="page-subtitle">Lưu những điều muốn thực hiện và chuyển thẳng thành kế hoạch khi sẵn sàng</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($items === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có mục mong muốn nào.</span></li>
    <?php else: ?>
        <?php foreach ($items as $item): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($item['title']) ?></div>
                    <div class="form-hint"><?= $view->e($statuses[$item['status'] ?? 'not_started'] ?? '') ?></div>
                </div>
                <?php if (empty($item['linked_plan_id'])): ?>
                    <form method="POST" action="/wishlists/<?= $view->ea($item['public_id']) ?>/convert-to-plan">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn">Tạo kế hoạch</button>
                    </form>
                <?php else: ?>
                    <span class="form-hint">Đã lên kế hoạch</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm điều mong muốn</h2>
<form method="POST" action="/wishlists" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="wl_title">Tiêu đề *</label>
        <input class="form-input" id="wl_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Đi săn mây Tà Xùa, Học làm gốm...">
    </div>
    <div class="form-group">
        <label class="form-label" for="wl_cost">Chi phí dự kiến (VND)</label>
        <input class="form-input" id="wl_cost" name="estimated_cost" type="number" min="0" step="1000">
    </div>
    <div><button type="submit" class="btn btn-primary">+ Thêm vào danh sách</button></div>
</form>
