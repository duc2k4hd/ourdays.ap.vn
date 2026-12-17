<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $collections */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Bộ sưu tập</h1>
        <p class="page-subtitle">Gom nhóm địa điểm, kỷ niệm, ghi chú mà không sao chép dữ liệu hay vượt quyền tài nguyên con</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($collections === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có bộ sưu tập nào.</span></li>
    <?php else: ?>
        <?php foreach ($collections as $c): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($c['name']) ?></div>
                    <div class="form-hint"><?= (int) ($c['visible_item_count'] ?? 0) ?> mục bạn có quyền xem · <?= $view->e($c['workspace_name']) ?></div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo bộ sưu tập mới</h2>
<form method="POST" action="/collections" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="col_name">Tên bộ sưu tập *</label>
        <input class="form-input" id="col_name" name="name" type="text" required maxlength="150" placeholder="Ví dụ: Quán cà phê muốn thử ở Hải Phòng">
    </div>
    <div class="form-group">
        <label class="form-label" for="col_desc">Mô tả</label>
        <input class="form-input" id="col_desc" name="description" type="text" maxlength="500">
    </div>
    <div><button type="submit" class="btn btn-primary">+ Tạo bộ sưu tập</button></div>
</form>
