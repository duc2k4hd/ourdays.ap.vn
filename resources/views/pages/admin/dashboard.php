<?php
/** @var App\Core\View $view */
/** @var array<string, int> $stats */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tổng quan Hệ thống</h1>
        <p class="page-subtitle">Số liệu thực tế truy vấn trực tiếp từ cơ sở dữ liệu</p>
    </div>
</div>

<ul class="flat-list">
    <li class="flat-list-item"><span>Tổng người dùng</span><strong><?= (int) $stats['total_users'] ?> (Hoạt động: <?= (int) $stats['active_users'] ?> · Bị khóa: <?= (int) $stats['locked_users'] ?>)</strong></li>
    <li class="flat-list-item"><span>Tổng không gian làm việc</span><strong><?= (int) $stats['total_workspaces'] ?></strong></li>
    <li class="flat-list-item"><span>Tổng địa điểm / Kế hoạch / Sự kiện</span><strong><?= (int) $stats['total_places'] ?> / <?= (int) $stats['total_plans'] ?> / <?= (int) $stats['total_events'] ?></strong></li>
    <li class="flat-list-item"><span>Tệp Media riêng tư & Dung lượng</span><strong><?= (int) $stats['total_media_files'] ?> tệp (<?= number_format(((int) $stats['total_media_bytes']) / 1024, 1) ?> KB)</strong></li>
    <li class="flat-list-item"><span>Notification Jobs chờ / Failed Jobs</span><strong><?= (int) $stats['pending_jobs'] ?> / <?= (int) $stats['failed_jobs'] ?></strong></li>
    <li class="flat-list-item"><span>Cảnh báo bảo mật</span><strong><?= (int) $stats['security_alerts'] ?></strong></li>
</ul>
