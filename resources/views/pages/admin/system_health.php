<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $runs */
/** @var list<array<string, mixed>> $workers */
/** @var list<array<string, mixed>> $alerts */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tình trạng Hệ thống (System Health)</h1>
        <p class="page-subtitle">Theo dõi Scheduler, Queue Workers và Cảnh báo vận hành</p>
    </div>
</div>

<h2 class="section-heading">Worker Heartbeats</h2>
<ul class="flat-list" style="margin-bottom:24px;">
    <?php if ($workers === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa ghi nhận heartbeat từ worker.</span></li>
    <?php else: ?>
        <?php foreach ($workers as $w): ?>
            <li class="flat-list-item">
                <span><strong><?= $view->e($w['worker_name']) ?></strong> · <?= $view->e($w['status']) ?></span>
                <span class="form-hint">Lần cuối: <?= $view->e($w['last_seen_at']) ?> UTC</span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Lịch sử chạy Scheduler gần đây</h2>
<ul class="flat-list">
    <?php if ($runs === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có lượt chạy scheduler nào.</span></li>
    <?php else: ?>
        <?php foreach ($runs as $r): ?>
            <li class="flat-list-item">
                <span><code><?= $view->e($r['command_name']) ?></code> · Xử lý: <?= (int) $r['processed_count'] ?> (<?= (int) $r['duration_ms'] ?>ms)</span>
                <span class="form-hint"><?= $view->e($r['ran_at']) ?> UTC</span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
