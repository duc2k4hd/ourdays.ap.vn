<?php
/** @var App\Core\View $view */
/** @var string $month */
/** @var list<array<string, mixed>> $events */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Lịch — Tháng <?= $view->e($month) ?></h1>
        <p class="page-subtitle">Tổng hợp sự kiện cá nhân, sinh nhật và ngày kỷ niệm trong phạm vi quyền của bạn</p>
    </div>
    <a href="/calendar/export.ics" class="btn">Xuất ICS</a>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($events === []): ?>
        <li class="flat-list-item"><span class="form-hint">Không có sự kiện nào trong tháng <?= $view->e($month) ?>.</span></li>
    <?php else: ?>
        <?php foreach ($events as $ev): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot" style="background:<?= $view->ea($ev['color']) ?>;" aria-hidden="true"></span>
                    <div>
                        <div style="font-weight:500;"><?= $view->e($ev['title']) ?></div>
                        <div class="form-hint"><?= $view->e($ev['date']) ?> · <?= $view->e($ev['workspace_name']) ?></div>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm sự kiện mới</h2>
<form method="POST" action="/calendar/events" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="ev_title">Tiêu đề sự kiện *</label>
        <input class="form-input" id="ev_title" name="title" type="text" required maxlength="180">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="ev_start">Ngày bắt đầu *</label>
            <input class="form-input" id="ev_start" name="start_date" type="date" required value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="ev_end">Ngày kết thúc</label>
            <input class="form-input" id="ev_end" name="end_date" type="date">
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Thêm vào lịch</button></div>
</form>
