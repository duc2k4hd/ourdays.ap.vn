<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $workspace */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Cài đặt — <?= $view->e($workspace['name']) ?></h1>
        <p class="page-subtitle">Cập nhật tên, mô tả và màu nhận diện của không gian</p>
    </div>
    <a class="btn" href="/workspaces">Quay lại</a>
</div>

<form method="POST" action="/workspaces/<?= $view->ea($workspace['public_id']) ?>/settings" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-group">
        <label class="form-label" for="ws_name">Tên không gian</label>
        <input class="form-input" id="ws_name" name="name" type="text" required minlength="2" maxlength="120" value="<?= $view->ea($workspace['name']) ?>">
    </div>

    <div class="form-group">
        <label class="form-label" for="ws_desc">Mô tả</label>
        <input class="form-input" id="ws_desc" name="description" type="text" maxlength="500" value="<?= $view->ea($workspace['description'] ?? '') ?>">
    </div>

    <div class="form-group">
        <label class="form-label" for="ws_color">Màu nhận diện</label>
        <input class="form-input" id="ws_color" name="color" type="text" maxlength="16" value="<?= $view->ea($workspace['color'] ?? '#2563EB') ?>">
    </div>

    <div>
        <button type="submit" class="btn btn-primary">Lưu cấu hình</button>
    </div>
</form>
