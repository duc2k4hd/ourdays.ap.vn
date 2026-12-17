<?php
/** @var App\Core\View $view */
/** @var array<string, int> $stats */
/** @var list<array<string, mixed>> $failedJobs */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Hàng đợi & Failed Jobs</h1>
        <p class="page-subtitle">Đang chờ: <?= (int) $stats['pending_jobs'] ?> · Thất bại: <?= (int) $stats['failed_jobs'] ?></p>
    </div>
</div>
<ul class="flat-list">
    <?php if ($failedJobs === []): ?>
        <li class="flat-list-item"><span class="form-hint">Không có job thất bại nào.</span></li>
    <?php else: ?>
        <?php foreach ($failedJobs as $j): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:500;"><?= $view->e($j['job_type']) ?></div>
                    <div class="form-hint"><?= $view->e($j['error_message']) ?> · <?= $view->e($j['failed_at']) ?> UTC</div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
