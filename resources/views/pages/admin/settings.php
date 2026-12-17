<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $settings */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Cấu hình Hệ thống</h1>
        <p class="page-subtitle">Mọi khóa bí mật được che kín (không hiển thị plaintext) và mọi thay đổi đều ghi audit log</p>
    </div>
</div>

<ul class="flat-list">
    <?php foreach ($settings as $s): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:600;"><?= $view->e($s['setting_key']) ?></div>
                <div class="form-hint"><?= $view->e($s['description'] ?? '') ?></div>
            </div>
            <form method="POST" action="/admin/settings" style="display:flex;gap:8px;align-items:center;">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <input type="hidden" name="setting_key" value="<?= $view->ea($s['setting_key']) ?>">
                <input class="form-input" style="width:180px;" type="<?= !empty($s['is_secret']) ? 'password' : 'text' ?>" name="setting_value" value="<?= !empty($s['is_secret']) ? '' : $view->ea($s['setting_value'] ?? '') ?>" placeholder="<?= !empty($s['is_secret']) ? '••••••••' : '' ?>">
                <button type="submit" class="btn">Lưu</button>
            </form>
        </li>
    <?php endforeach; ?>
</ul>
