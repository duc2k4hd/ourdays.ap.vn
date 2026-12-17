<?php
/** @var App\Core\View $view */
/** @var array<string, int> $stats */
/** @var list<array<string, mixed>> $jobs */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Hàng đợi & Giám sát Email</h1>
        <p class="page-subtitle">
            Tổng: <?= (int) $stats['total'] ?> · Chờ: <?= (int) $stats['pending'] ?> · SMTP chấp nhận: <?= (int) $stats['accepted'] ?>
            · Retry: <?= (int) $stats['retrying'] ?> · Hủy: <?= (int) $stats['cancelled'] ?> · Lỗi/DLQ: <?= (int) $stats['failed'] ?>
        </p>
    </div>
    <a class="btn" href="/admin/settings/email">← Cấu hình SMTP</a>
</div>

<ul class="flat-list">
    <?php if ($jobs === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có email job nào trong hàng đợi.</span></li>
    <?php else: ?>
        <?php foreach ($jobs as $j): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:500;"><?= $view->e($j['template_key']) ?> → <?= $view->e($j['recipient_email']) ?></div>
                    <div class="form-hint">
                        Trạng thái: <strong><?= $view->e($j['status']) ?></strong> · Thử: <?= (int) $j['attempts'] ?>/<?= (int) $j['max_attempts'] ?>
                        <?php if (!empty($j['error_message'])): ?> · <?= $view->e($j['error_message']) ?><?php endif; ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
