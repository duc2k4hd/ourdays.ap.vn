<?php
/** @var App\Core\View $view */
/** @var array<string, string> $allModules */
/** @var list<string> $enabledModules */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Quản lý Module</h1>
        <p class="page-subtitle">Bật/tắt các module tùy chọn trên giao diện theo nhu cầu cá nhân</p>
    </div>
</div>
<form method="POST" action="/settings/modules" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:10px;">
        <?php foreach ($allModules as $key => $label): ?>
            <label style="display:flex;align-items:center;gap:8px;padding:8px 10px;border:1px solid var(--border-subtle);border-radius:8px;">
                <input type="checkbox" name="modules[]" value="<?= $view->ea($key) ?>"<?= in_array($key, $enabledModules, true) ? ' checked' : '' ?>>
                <span><?= $view->e($label) ?></span>
            </label>
        <?php endforeach; ?>
    </div>
    <div><button type="submit" class="btn btn-primary">Lưu cấu hình module</button></div>
</form>
