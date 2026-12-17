<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $user */
/** @var list<array<string, mixed>> $todayEvents */
/** @var array<string, bool> $eventDatesMap */
/** @var list<array<string, mixed>> $openTasks */
/** @var int $openTasksCount */
/** @var int $doneTasksCount */
/** @var list<array<string, mixed>> $upcomingBirthdays */
/** @var list<array<string, mixed>> $recentPlans */
/** @var list<array<string, mixed>> $recentPlaces */
/** @var list<array<string, mixed>> $onThisDay */

$tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
$now = new DateTimeImmutable('now', new DateTimeZone($tz));
$todayYmd = $now->format('Y-m-d');
$dayOfWeekMap = ['1' => 'Thứ 2', '2' => 'Thứ 3', '3' => 'Thứ 4', '4' => 'Thứ 5', '5' => 'Thứ 6', '6' => 'Thứ 7', '7' => 'Chủ nhật'];
$shortDowMap = ['1' => 'T2', '2' => 'T3', '3' => 'T4', '4' => 'T5', '5' => 'T6', '6' => 'T7', '7' => 'CN'];
$todayDow = $dayOfWeekMap[$now->format('N')] ?? '';
$monthLabel = 'Tháng ' . (int) $now->format('m') . ', ' . $now->format('Y');

$openCount = (int) ($openTasksCount ?? 0);
$doneCount = (int) ($doneTasksCount ?? 0);
$totalTasks = $openCount + $doneCount;
$progressPct = $totalTasks > 0 ? (int) round(($doneCount / $totalTasks) * 100) : 0;
$ringCircumference = 125.6; // 2 * pi * 20
$ringOffset = round($ringCircumference * (1 - $progressPct / 100), 1);

// Tính 7 ngày trong tuần hiện tại (T2 -> CN) cho Mobile Week Strip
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
        'has_event' => !empty($eventDatesMap[$ymd]),
    ];
}

// Tính lưới Mini Monthly Calendar
$firstOfMonth = new DateTimeImmutable($now->format('Y-m-01'), new DateTimeZone($tz));
$daysInMonth = (int) $now->format('t');
$leadingBlanks = (int) $firstOfMonth->format('N') - 1;
$palette = ['#9CAEA9', '#94A3B8', '#A5B8C0', '#B8ADA1', '#C8B4A0'];
?>

<!-- Header gọn gàng chuẩn iOS / Bento -->
<div class="dash-header">
    <div>
        <div class="dash-day-row">
            <h1 class="page-title"><?= $view->e($todayDow) ?></h1>
            <span class="dash-accent-dot" aria-hidden="true"></span>
        </div>
        <p class="page-subtitle"><?= $view->e($wsLabel ?? 'Không gian cá nhân') ?> · <?= $view->e($now->format('d/m/Y')) ?></p>
    </div>
    <div class="dash-header-actions">
        <a href="/places/create" class="btn btn-primary">+ Thêm địa điểm</a>
    </div>
</div>

<!-- Thanh 7 ngày trong tuần trên Mobile (chuẩn ảnh iOS) -->
<div class="week-strip" aria-label="Tuần hiện tại">
    <?php foreach ($weekDays as $wd): ?>
        <a href="/calendar?month=<?= $view->ea($now->format('Y-m')) ?>" class="week-strip-day<?= $wd['is_today'] ? ' is-today' : '' ?>">
            <span class="week-strip-num"><?= $view->e($wd['num']) ?></span>
            <span class="week-strip-dow"><?= $view->e($wd['dow']) ?></span>
            <?php if ($wd['has_event']): ?>
                <span class="week-strip-dot" aria-hidden="true"></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</div>

<!-- Lưới Bento Grid 3 cột trên Desktop, xếp gọn trên Mobile -->
<div class="bento-grid">
    <!-- Panel 1: Lịch tháng mini (Desktop) -->
    <section class="bento-card bento-calendar" aria-label="Lịch tháng">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title"><?= $view->e($monthLabel) ?></h2>
                <p class="bento-sub">Lịch trình tổng hợp</p>
            </div>
            <a href="/calendar" class="bento-link">Xem lịch →</a>
        </div>

        <div class="mini-cal-grid">
            <?php foreach (['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'] as $lbl): ?>
                <span class="mini-cal-dow"><?= $lbl ?></span>
            <?php endforeach; ?>
            <?php for ($b = 0; $b < $leadingBlanks; $b++): ?>
                <span class="mini-cal-cell is-empty"></span>
            <?php endfor; ?>
            <?php for ($day = 1; $day <= $daysInMonth; $day++): ?>
                <?php
                $cellYmd = sprintf('%s-%02d', $now->format('Y-m'), $day);
                $isToday = $cellYmd === $todayYmd;
                $hasEv = !empty($eventDatesMap[$cellYmd]);
                ?>
                <span class="mini-cal-cell<?= $isToday ? ' is-today' : '' ?><?= $hasEv ? ' has-event' : '' ?>"><?= $day ?></span>
            <?php endfor; ?>
        </div>
    </section>

    <!-- Panel 2: Hôm nay & Tiến độ công việc -->
    <section class="bento-card bento-today" aria-label="Tóm tắt hôm nay">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Ngày hôm nay</h2>
                <p class="bento-sub">
                    <?= count($todayEvents) ?> sự kiện · <?= $openCount ?> việc cần làm
                    <?php if (!empty($pendingInvitationsCount)): ?>
                        · <a href="/invitations"><?= (int) $pendingInvitationsCount ?> lời mời</a>
                    <?php endif; ?>
                </p>
            </div>
            <div class="progress-ring" title="Tiến độ công việc: <?= $progressPct ?>%">
                <svg viewBox="0 0 48 48" width="48" height="48">
                    <circle class="progress-ring-bg" cx="24" cy="24" r="20"/>
                    <circle class="progress-ring-fill" cx="24" cy="24" r="20"
                            stroke-dasharray="<?= $ringCircumference ?>"
                            stroke-dashoffset="<?= $ringOffset ?>"/>
                </svg>
                <span class="progress-ring-text"><?= $progressPct ?>%</span>
            </div>
        </div>

        <div class="bento-metrics">
            <a href="/tasks" class="metric-box">
                <span class="metric-value"><?= $totalTasks ?></span>
                <span class="metric-label">Tổng việc</span>
            </a>
            <a href="/tasks" class="metric-box">
                <span class="metric-value is-warm"><?= $openCount ?></span>
                <span class="metric-label">Đang làm</span>
            </a>
            <a href="/tasks" class="metric-box">
                <span class="metric-value is-emerald"><?= $doneCount ?></span>
                <span class="metric-label">Hoàn thành</span>
            </a>
        </div>

        <div class="quick-actions-grid" style="margin-bottom:0;margin-top:14px;">
            <a class="quick-action-btn" href="/places/create"><span class="qa-icon qa-blue">+</span><span>Địa điểm</span></a>
            <a class="quick-action-btn" href="/birthdays"><span class="qa-icon qa-pink">+</span><span>Sinh nhật</span></a>
            <a class="quick-action-btn" href="/plans"><span class="qa-icon qa-emerald">+</span><span>Kế hoạch</span></a>
            <a class="quick-action-btn" href="/notes"><span class="qa-icon qa-violet">+</span><span>Ghi chú</span></a>
        </div>
    </section>

    <!-- Panel 3: Công việc sắp tới -->
    <section class="bento-card bento-tasks" aria-label="Công việc cần làm">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Công việc cần làm</h2>
                <p class="bento-sub"><?= $openCount ?> mục đang mở</p>
            </div>
            <a href="/tasks" class="bento-link">Tất cả →</a>
        </div>

        <ul class="dotted-list">
            <?php if ($openTasks === []): ?>
                <li class="dotted-list-empty">
                    <span>Chưa có công việc nào đang mở.</span>
                    <a href="/tasks" class="bento-link">+ Tạo việc</a>
                </li>
            <?php else: ?>
                <?php foreach ($openTasks as $t): ?>
                    <li class="dotted-list-item">
                        <a href="/tasks" class="dotted-list-main">
                            <span class="check-circle" aria-hidden="true"></span>
                            <span class="dotted-list-title"><?= $view->e($t['title']) ?></span>
                        </a>
                        <span class="dotted-list-meta"><?= $view->e($t['due_date'] ?? '') ?></span>
                    </li>
                <?php endforeach; ?>
            <?php endif; ?>
        </ul>
    </section>
</div>

<!-- Hàng dưới Bento: Sắp tới (Sinh nhật & Kế hoạch) + Địa điểm mới lưu -->
<div class="bento-grid-2">
    <section class="bento-card" aria-label="Sự kiện và sinh nhật sắp tới">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Sắp tới</h2>
                <p class="bento-sub">Sinh nhật, kế hoạch &amp; ngày đặc biệt</p>
            </div>
            <a href="/upcoming" class="bento-link">Xem thêm →</a>
        </div>

        <ul class="dotted-list">
            <?php $hasUpcoming = false; ?>
            <?php foreach ($todayEvents as $ev): $hasUpcoming = true; ?>
                <li class="dotted-list-item">
                    <a href="/calendar" class="dotted-list-main">
                        <span class="agenda-badge" style="background:<?= $view->ea($ev['color'] ?? '#2563EB') ?>1a;color:<?= $view->ea($ev['color'] ?? '#2563EB') ?>;">●</span>
                        <span class="dotted-list-title"><?= $view->e($ev['title']) ?></span>
                    </a>
                    <span class="dotted-list-meta">Hôm nay</span>
                </li>
            <?php endforeach; ?>

            <?php foreach ($upcomingBirthdays as $b): $hasUpcoming = true; ?>
                <li class="dotted-list-item">
                    <a href="/birthdays" class="dotted-list-main">
                        <span class="agenda-badge agenda-pink">★</span>
                        <span class="dotted-list-title">Sinh nhật <?= $view->e($b['person_name']) ?></span>
                    </a>
                    <span class="dotted-list-meta"><?= (int) $b['days_until'] === 0 ? 'Hôm nay' : 'Còn ' . (int) $b['days_until'] . ' ngày' ?></span>
                </li>
            <?php endforeach; ?>

            <?php foreach ($recentPlans as $pl): $hasUpcoming = true; ?>
                <li class="dotted-list-item">
                    <a href="/plans/<?= $view->ea($pl['public_id']) ?>" class="dotted-list-main">
                        <span class="agenda-badge agenda-emerald">◆</span>
                        <span class="dotted-list-title"><?= $view->e($pl['title']) ?></span>
                    </a>
                    <span class="dotted-list-meta"><?= $view->e($pl['start_date'] ?? 'Kế hoạch') ?></span>
                </li>
            <?php endforeach; ?>

            <?php foreach ($onThisDay as $mem): $hasUpcoming = true; ?>
                <li class="dotted-list-item">
                    <a href="/memories" class="dotted-list-main">
                        <span class="agenda-badge agenda-warm">♥</span>
                        <span class="dotted-list-title">Ngày này năm xưa: <?= $view->e($mem['title']) ?></span>
                    </a>
                    <span class="dotted-list-meta"><?= $view->e($mem['memory_date']) ?></span>
                </li>
            <?php endforeach; ?>

            <?php if (!$hasUpcoming): ?>
                <li class="dotted-list-empty">
                    <span>Chưa có sự kiện, sinh nhật hay kế hoạch sắp tới.</span>
                    <a href="/birthdays" class="bento-link">+ Thêm mới</a>
                </li>
            <?php endif; ?>
        </ul>
    </section>

    <section class="bento-card" aria-label="Địa điểm mới lưu">
        <div class="bento-card-head">
            <div>
                <h2 class="bento-title">Địa điểm mới lưu</h2>
                <p class="bento-sub">Những nơi bạn vừa đánh dấu</p>
            </div>
            <a href="/places" class="bento-link">Tất cả →</a>
        </div>

        <?php if ($recentPlaces === []): ?>
            <div class="dotted-list-empty" style="padding:18px 0;">
                <span>Chưa có địa điểm nào được lưu trong không gian này.</span>
                <a href="/places/create" class="btn btn-primary">+ Thêm địa điểm</a>
            </div>
        <?php else: ?>
            <ul class="places-list">
                <?php foreach ($recentPlaces as $idx => $p): ?>
                    <?php $bgColor = $palette[$idx % count($palette)]; ?>
                    <li class="place-row">
                        <a href="/places/<?= $view->ea($p['public_id']) ?>" class="place-row-link">
                            <span class="place-thumb" style="background:<?= $view->ea($bgColor) ?>;">
                                <?php if (!empty($p['cover_media_public_id'])): ?>
                                    <img src="/media/<?= $view->ea($p['cover_media_public_id']) ?>?size=thumb" alt="<?= $view->ea($p['name']) ?>" loading="lazy">
                                <?php else: ?>
                                    <svg class="place-thumb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                <?php endif; ?>
                            </span>
                            <span class="place-info">
                                <span class="place-name"><?= $view->e($p['name']) ?></span>
                                <span class="place-meta"><?= $view->e($p['area_name'] ?? $p['province_name'] ?? $p['workspace_name']) ?></span>
                            </span>
                        </a>
                        <a href="/places/<?= $view->ea($p['public_id']) ?>" class="bento-link">Xem</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
