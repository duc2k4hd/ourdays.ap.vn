<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $user */
/** @var list<array<string, mixed>> $todayEvents */
/** @var list<array<string, mixed>> $openTasks */
/** @var list<array<string, mixed>> $upcomingBirthdays */
/** @var list<array<string, mixed>> $recentPlans */
/** @var list<array<string, mixed>> $recentPlaces */
/** @var list<array<string, mixed>> $onThisDay */
$tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
$formattedDate = (new DateTimeImmutable('now', new DateTimeZone($tz)))->format('d/m/Y');
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tổng quan</h1>
        <p class="page-subtitle"><?= $view->e($wsLabel ?? 'Không gian cá nhân') ?> · <?= $view->e($formattedDate) ?></p>
    </div>
</div>

<!-- Hộp Hôm nay theo đúng wireframe -->
<section class="summary-banner" aria-label="Tóm tắt hôm nay">
    <p class="summary-banner-title">Hôm nay</p>
    <p class="summary-banner-meta">
        <?= count($todayEvents) ?> sự kiện · <?= (int) ($openTasksCount ?? 0) ?> công việc cần làm
        <?php if (!empty($pendingInvitationsCount)): ?>
            · <a href="/invitations"><?= (int) $pendingInvitationsCount ?> lời mời chờ</a>
        <?php endif; ?>
    </p>
</section>

<!-- Thao tác nhanh 2x2 trên Mobile, hàng ngang trên Desktop theo wireframe -->
<h2 class="section-heading">Thao tác nhanh</h2>
<div class="quick-actions-grid">
    <a class="quick-action-btn" href="/places/create">+ Địa điểm</a>
    <a class="quick-action-btn" href="/birthdays">+ Sinh nhật</a>
    <a class="quick-action-btn" href="/plans">+ Kế hoạch</a>
    <a class="quick-action-btn" href="/notes">+ Ghi chú</a>
</div>

<?php if ($onThisDay !== []): ?>
    <h2 class="section-heading">Ngày này năm xưa</h2>
    <ul class="flat-list" style="margin-bottom:24px;">
        <?php foreach ($onThisDay as $mem): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot dot-pink" aria-hidden="true"></span>
                    <span><?= $view->e($mem['title']) ?></span>
                </div>
                <span class="form-hint"><?= $view->e($mem['memory_date']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<!-- Sắp tới theo wireframe với chấm tròn màu -->
<h2 class="section-heading">Sắp tới</h2>
<ul class="flat-list" style="margin-bottom:24px;">
    <?php $hasUpcoming = false; ?>
    <?php foreach ($upcomingBirthdays as $b): $hasUpcoming = true; ?>
        <li class="flat-list-item">
            <a href="/birthdays" class="flat-list-main" style="color:inherit;">
                <span class="dot dot-blue" aria-hidden="true"></span>
                <span>Sinh nhật <?= $view->e($b['person_name']) ?></span>
            </a>
            <span class="form-hint"><?= (int) $b['days_until'] === 0 ? 'Hôm nay' : 'Còn ' . (int) $b['days_until'] . ' ngày' ?></span>
        </li>
    <?php endforeach; ?>

    <?php foreach ($recentPlans as $pl): $hasUpcoming = true; ?>
        <li class="flat-list-item">
            <a href="/plans/<?= $view->ea($pl['public_id']) ?>" class="flat-list-main" style="color:inherit;">
                <span class="dot dot-green" aria-hidden="true"></span>
                <span><?= $view->e($pl['title']) ?></span>
            </a>
            <span class="form-hint"><?= $view->e($pl['start_date'] ?? 'Kế hoạch') ?></span>
        </li>
    <?php endforeach; ?>

    <?php foreach ($openTasks as $t): $hasUpcoming = true; ?>
        <li class="flat-list-item">
            <a href="/tasks" class="flat-list-main" style="color:inherit;">
                <span class="dot dot-slate" aria-hidden="true"></span>
                <span><?= $view->e($t['title']) ?></span>
            </a>
            <span class="form-hint"><?= $view->e($t['due_date'] ?? 'Công việc') ?></span>
        </li>
    <?php endforeach; ?>

    <?php if (!$hasUpcoming): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có sinh nhật, kế hoạch hay công việc sắp tới.</span></li>
    <?php endif; ?>
</ul>

<?php if ($recentPlaces !== []): ?>
    <h2 class="section-heading">Địa điểm mới lưu</h2>
    <ul class="flat-list">
        <?php foreach ($recentPlaces as $p): ?>
            <li class="flat-list-item">
                <a href="/places/<?= $view->ea($p['public_id']) ?>" style="font-weight:500;color:inherit;"><?= $view->e($p['name']) ?></a>
                <span class="form-hint"><?= $view->e($p['province_name'] ?? $p['workspace_name']) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
