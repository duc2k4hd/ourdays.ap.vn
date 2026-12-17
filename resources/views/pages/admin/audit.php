<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $logs */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Nhật ký Kiểm toán (Audit Logs)</h1>
        <p class="page-subtitle">Chỉ đọc — ghi nhận mọi thao tác phân quyền, quản trị và thay đổi dữ liệu quan trọng</p>
    </div>
</div>
<ul class="flat-list">
    <?php foreach ($logs as $l): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:500;"><?= $view->e($l['action']) ?> · <?= $view->e($l['result']) ?></div>
                <div class="form-hint">Người thực hiện: <?= $view->e($l['actor_name'] ?? 'Hệ thống') ?> · IP: <?= $view->e($l['ip_address'] ?? '-') ?> · <?= $view->e($l['created_at']) ?> UTC</div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
