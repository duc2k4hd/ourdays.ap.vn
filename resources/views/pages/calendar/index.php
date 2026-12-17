<?php
/** @var App\Core\View $view */
/** @var string $month */
/** @var list<array<string, mixed>> $events */
$now = new DateTimeImmutable('now');
$todayYmd = $now->format('Y-m-d');
$dayOfWeekMap = ['1' => 'Thứ 2', '2' => 'Thứ 3', '3' => 'Thứ 4', '4' => 'Thứ 5', '5' => 'Thứ 6', '6' => 'Thứ 7', '7' => 'Chủ nhật'];
$shortDowMap = ['1' => 'T2', '2' => 'T3', '3' => 'T4', '4' => 'T5', '5' => 'T6', '6' => 'T7', '7' => 'CN'];
$todayDow = $dayOfWeekMap[$now->format('N')] ?? '';

$eventDates = [];
foreach ($events as $ev) {
    $d = (string) ($ev['date'] ?? '');
    if ($d !== '') {
        $eventDates[$d] = true;
    }
}

$mondayOffset = (int) $now->format('N') - 1;
$weekStart = $now->modify("-{$mondayOffset} days");
$weekDays = [];
for ($i = 0; $i < 7; $i++) {
    $d = $weekStart->modify("+{$i} days");
    $ymd = $d->format('Y-m-d');
    $weekDays[] = [
        'num' => $d->format('j'),
        'dow' => $shortDowMap[$d->format('N')] ?? '',
        'ymd' => $ymd,
        'is_today' => $ymd === $todayYmd,
        'has_event' => !empty($eventDates[$ymd]),
    ];
}
?>

<div class="dash-header">
    <div>
        <div class="dash-day-row">
            <h1 class="page-title"><?= $view->e($todayDow) ?></h1>
            <span class="dash-accent-dot" aria-hidden="true"></span>
        </div>
        <p class="page-subtitle">Tháng <?= $view->e($month) ?> · Lịch cá nhân và không gian chung</p>
    </div>
    <div class="dash-header-actions">
        <a href="/calendar/export.ics" class="btn">Xuất ICS</a>
    </div>
</div>

<!-- Thanh 7 ngày chuẩn iOS Agenda -->
<div class="week-strip week-strip-always" aria-label="Tuần hiện tại">
    <?php foreach ($weekDays as $wd): ?>
        <div class="week-strip-day<?= $wd['is_today'] ? ' is-today' : '' ?>">
            <span class="week-strip-num"><?= $view->e($wd['num']) ?></span>
            <span class="week-strip-dow"><?= $view->e($wd['dow']) ?></span>
            <?php if ($wd['has_event']): ?>
                <span class="week-strip-dot" aria-hidden="true"></span>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
</div>

<div class="bento-grid-2">
    <section class="bento-card" aria-label="Danh sách sự kiện trong tháng">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Lịch trình tháng <?= $view->e($month) ?></h2>
                <p class="bento-sub"><?= count($events) ?> sự kiện được tổng hợp</p>
            </div>
        </div>

        <ul class="dotted-list">
            <?php if ($events === []): ?>
                <li class="dotted-list-empty">
                    <span>Không có sự kiện nào trong tháng <?= $view->e($month) ?>.</span>
                </li>
            <?php else: ?>
                <?php foreach ($events as $ev): ?>
                    <?php $color = (string) ($ev['color'] ?? '#2563EB'); ?>
                    <li class="dotted-list-item">
                        <div class="dotted-list-main">
                            <span class="agenda-badge" style="background:<?= $view->ea($color) ?>1a;color:<?= $view->ea($color) ?>;">●</span>
                            <div>
                                <div class="dotted-list-title"><?= $view->e($ev['title']) ?></div>
                                <div class="form-hint"><?= $view->e($ev['workspace_name'] ?? '') ?></div>
                            </div>
                        </div>
                        <span class="dotted-list-meta"><?= $view->e($ev['date']) ?></span>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </section>

    <section class="bento-card" aria-label="Thêm sự kiện mới">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Thêm sự kiện mới</h2>
                <p class="bento-sub">Tạo lịch hẹn hoặc sự kiện cá nhân</p>
            </div>
        </div>
        <form method="POST" action="/calendar/events" class="form-stack">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <div class="form-group">
                <label class="form-label" for="ev_title">Tiêu đề sự kiện *</label>
                <input class="form-input" id="ev_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Gặp mặt cuối tuần...">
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
    </section>
</div>
