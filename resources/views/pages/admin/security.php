<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $logs */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Nhật ký Bảo mật</h1>
        <p class="page-subtitle">Theo dõi các nỗ lực truy cập trái phép, vượt quyền và cảnh báo bảo mật</p>
    </div>
</div>
<ul class="flat-list">
    <?php foreach ($logs as $l): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:500;">[<?= $view->e($l['severity']) ?>] <?= $view->e($l['event_type']) ?></div>
                <div class="form-hint">IP: <?= $view->e($l['ip_address'] ?? '-') ?> · Request: <?= $view->e($l['request_id'] ?? '-') ?> · <?= $view->e($l['created_at']) ?> UTC</div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
