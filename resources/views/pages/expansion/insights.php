<?php
/** @var App\Core\View $view */
/** @var array<string, int> $stats */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Thống kê cá nhân (Insights)</h1>
        <p class="page-subtitle">Dữ liệu thực tế từ hoạt động của bạn (không chấm điểm hay suy diễn cá nhân)</p>
    </div>
</div>
<ul class="flat-list">
    <li class="flat-list-item"><span>Địa điểm đã lưu / Đã ghé</span><strong><?= (int) $stats['places_saved'] ?> / <?= (int) $stats['places_visited'] ?></strong></li>
    <li class="flat-list-item"><span>Kế hoạch đã tạo</span><strong><?= (int) $stats['plans_total'] ?></strong></li>
    <li class="flat-list-item"><span>Kỷ niệm đã lưu</span><strong><?= (int) $stats['memories_saved'] ?></strong></li>
    <li class="flat-list-item"><span>Công việc đã hoàn thành</span><strong><?= (int) $stats['tasks_completed'] ?></strong></li>
    <li class="flat-list-item"><span>Mục tiêu / Cột mốc cuộc sống</span><strong><?= (int) $stats['goals_total'] ?> / <?= (int) $stats['milestones_total'] ?></strong></li>
</ul>
