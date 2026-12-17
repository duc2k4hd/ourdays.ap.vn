<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, mixed>> $tasks */
/** @var list<array<string, mixed>> $overdueReminders */
/** @var list<array<string, mixed>> $upcomingReminders */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Hôm nay (Today Center)</h1>
        <p class="page-subtitle">Ngày <?= $view->e($todayYmd ?? date('Y-m-d')) ?> · Tập trung mọi sự kiện, công việc và lời nhắc trong ngày</p>
    </div>
    <a class="btn btn-primary" href="/reminders">+ Tạo lời nhắc</a>
</div>

<h2 class="section-heading">Sự kiện & Sinh nhật hôm nay (<?= count($events) ?>)</h2>
<ul class="flat-list" style="margin-bottom:24px;">
    <?php if ($events === []): ?>
        <li class="flat-list-item"><span class="form-hint">Không có sự kiện nào trong hôm nay.</span></li>
    <?php else: ?>
        <?php foreach ($events as $ev): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot" style="background:<?= $view->ea($ev['color']) ?>;"></span>
                    <span><?= $view->e($ev['title']) ?></span>
                </div>
                <span class="form-hint"><?= $view->e($ev['workspace_name']) ?></span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<?php if ($overdueReminders !== []): ?>
    <h2 class="section-heading">Lời nhắc quá hạn (<?= count($overdueReminders) ?>)</h2>
    <ul class="flat-list" style="margin-bottom:24px;">
        <?php foreach ($overdueReminders as $r): ?>
            <li class="flat-list-item">
                <span style="font-weight:500;color:var(--status-danger);"><?= $view->e($r['title']) ?></span>
                <span class="form-hint"><?= $view->e($r['next_trigger_at']) ?> UTC</span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<h2 class="section-heading">Công việc đang mở (<?= count($tasks) ?>)</h2>
<ul class="flat-list">
    <?php if ($tasks === []): ?>
        <li class="flat-list-item"><span class="form-hint">Tuyệt vời, không còn công việc tồn đọng!</span></li>
    <?php else: ?>
        <?php foreach (array_slice($tasks, 0, 10) as $t): ?>
            <li class="flat-list-item">
                <a href="/tasks" style="color:inherit;font-weight:500;"><?= $view->e($t['title']) ?></a>
                <span class="form-hint"><?= $view->e($t['due_date'] ?? '') ?></span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
