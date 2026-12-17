<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $templates */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Mẫu Email (Email Templates)</h1>
        <p class="page-subtitle">Quản lý mẫu email có allowlist biến động, thoát mã XSS và plain-text fallback</p>
    </div>
    <a class="btn" href="/admin/settings/email">← Cấu hình SMTP</a>
</div>

<ul class="flat-list">
    <?php foreach ($templates as $t): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:600;"><?= $view->e($t['name']) ?> <span class="form-hint">· <code><?= $view->e($t['template_key']) ?></code> · v<?= (int) $t['version'] ?></span></div>
                <div class="form-hint">Tiêu đề: <?= $view->e($t['subject']) ?></div>
            </div>
            <span class="form-hint"><?= !empty($t['is_active']) ? 'Đang bật' : 'Đã tắt' ?></span>
        </li>
    <?php endforeach; ?>
</ul>
