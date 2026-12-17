<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $plans */
/** @var list<array<string, mixed>> $workspaceMembers */
/** @var array<string, string> $planTypes */
/** @var array<string, string> $statuses */
use App\Modules\Plan\PlanService;
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Kế hoạch đi chơi</h1>
        <p class="page-subtitle">Lên lịch đi chơi riêng hoặc theo nhóm (trong ngày, nhiều ngày, 1 tuần, 1 tháng) với email nhắc tự động qua Cron</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($plans === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có kế hoạch nào.</span></li>
    <?php else: ?>
        <?php foreach ($plans as $p): ?>
            <?php
            $pType = (string) ($p['plan_type'] ?? 'solo');
            $typeLabel = $planTypes[$pType] ?? 'Đi chơi riêng';
            $durLabel = PlanService::durationLabel($p);
            ?>
            <li class="flat-list-item">
                <a href="/plans/<?= $view->ea($p['public_id']) ?>" class="flat-list-main" style="color:inherit;flex:1;">
                    <span class="dot <?= $pType === 'group' ? 'dot-blue' : 'dot-green' ?>" aria-hidden="true"></span>
                    <div>
                        <div style="font-weight:600;"><?= $view->e($p['title']) ?></div>
                        <div class="form-hint">
                            <?= $view->e($typeLabel) ?>
                            · <?= $view->e($durLabel) ?>
                            · <?= $view->e($statuses[$p['status'] ?? 'planning'] ?? '') ?>
                            <?php if (!empty($p['start_date'])): ?>
                                · <?= $view->e($p['start_date']) ?><?php if (!empty($p['end_date']) && $p['end_date'] !== $p['start_date']): ?> → <?= $view->e($p['end_date']) ?><?php endif; ?>
                            <?php endif; ?>
                            <?php if (!empty($p['start_time'])): ?> (<?= $view->e(substr((string) $p['start_time'], 0, 5)) ?>)<?php endif; ?>
                            · <?= $view->e($p['workspace_name']) ?>
                        </div>
                    </div>
                </a>
                <?php if (!empty($p['budget_amount'])): ?>
                    <span class="form-hint"><?= number_format((float) $p['budget_amount'], 0, ',', '.') ?>₫</span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo kế hoạch đi chơi mới</h2>
<form method="POST" action="/plans" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="plan_title">Tên kế hoạch *</label>
            <input class="form-input" id="plan_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Đi Đà Lạt 1 tuần, Xuyên Việt 1 tháng, Cafe cuối tuần...">
        </div>
        <div class="form-group">
            <label class="form-label" for="plan_type">Loại kế hoạch *</label>
            <select class="form-select" id="plan_type" name="plan_type">
                <?php foreach ($planTypes as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="start_date">Ngày bắt đầu *</label>
            <input class="form-input" id="start_date" name="start_date" type="date" required value="<?= date('Y-m-d') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="end_date">Ngày kết thúc (bỏ trống nếu đi trong ngày; có thể kéo dài 1 tuần, 1 tháng...)</label>
            <input class="form-input" id="end_date" name="end_date" type="date">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="start_time">Giờ khởi hành / bắt đầu</label>
            <input class="form-input" id="start_time" name="start_time" type="time" value="08:00">
        </div>
        <div class="form-group">
            <label class="form-label" for="budget_amount">Ngân sách dự kiến (VND)</label>
            <input class="form-input" id="budget_amount" name="budget_amount" type="number" min="0" step="1000" placeholder="2000000">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="remind_before_days">Email nhắc trước ngày đi chơi (qua Cron)</label>
            <select class="form-select" id="remind_before_days" name="remind_before_days">
                <option value="1" selected>Nhắc trước 1 ngày</option>
                <option value="2">Nhắc trước 2 ngày</option>
                <option value="3">Nhắc trước 3 ngày</option>
                <option value="7">Nhắc trước 7 ngày (1 tuần)</option>
                <option value="0">Không nhắc trước</option>
            </select>
        </div>
        <div class="form-group" style="display:flex;align-items:flex-end;">
            <label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:8px 0;">
                <input type="checkbox" name="remind_at_start" value="1" checked>
                <span>Gửi email thông báo đúng giờ đi chơi &amp; từng mốc lịch trình</span>
            </label>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="transport_notes">Điểm tập trung / Phương tiện</label>
        <input class="form-input" id="transport_notes" name="transport_notes" type="text" maxlength="255" placeholder="Ví dụ: Tập trung tại nhà lúc 07:30, đi ô tô...">
    </div>

    <div class="form-group">
        <label class="form-label" for="plan_description">Mô tả ngắn</label>
        <textarea class="form-input" id="plan_description" name="description" rows="2" maxlength="2000" placeholder="Ghi chú chung cho chuyến đi..."></textarea>
    </div>

    <?php if (!empty($workspaceMembers) && count($workspaceMembers) > 1): ?>
        <div class="form-group">
            <label class="form-label">Thành viên tham gia (áp dụng khi chọn "Đi chơi cả nhóm" — sẽ tự động nhận email nhắc lịch)</label>
            <div style="display:flex;flex-wrap:wrap;gap:12px;padding:10px 12px;border:1px solid var(--border);border-radius:8px;">
                <?php foreach ($workspaceMembers as $wm): ?>
                    <label style="display:flex;align-items:center;gap:6px;cursor:pointer;">
                        <input type="checkbox" name="member_user_ids[]" value="<?= (int) $wm['user_id'] ?>">
                        <span><?= $view->e($wm['display_name']) ?> <span class="form-hint">(<?= $view->e($wm['email']) ?>)</span></span>
                    </label>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>

    <div><button type="submit" class="btn btn-primary">+ Tạo kế hoạch</button></div>
</form>
