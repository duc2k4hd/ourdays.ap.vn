<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $plan */
/** @var array<string, mixed> $details */
/** @var array<string, string> $statuses */
/** @var array<string, string> $rsvpStatuses */
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($plan['title']) ?></h1>
        <p class="page-subtitle">
            <?= $view->e($statuses[$plan['status'] ?? 'planning'] ?? '') ?>
            <?php if (!empty($plan['start_date'])): ?> · <?= $view->e($plan['start_date']) ?><?php endif; ?>
            <?php if (!empty($plan['budget_amount'])): ?> · Ngân sách: <?= number_format((float) $plan['budget_amount'], 0, ',', '.') ?>₫<?php endif; ?>
        </p>
    </div>
    <form method="POST" action="/plans/<?= $view->ea($plan['public_id']) ?>/rsvp" style="display:flex;gap:8px;">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <select name="rsvp_status" class="filter-chip-select" aria-label="Phản hồi tham gia">
            <?php foreach ($rsvpStatuses as $code => $label): ?>
                <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn">Xác nhận</button>
    </form>
</div>

<h2 class="section-heading">Lịch trình (<?= count($details['itinerary']) ?> mốc)</h2>
<ul class="flat-list" style="margin-bottom:24px;">
    <?php if ($details['itinerary'] === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có mốc lịch trình nào.</span></li>
    <?php else: ?>
        <?php foreach ($details['itinerary'] as $item): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;">Ngày <?= (int) $item['day_number'] ?>: <?= $view->e($item['title']) ?></div>
                    <div class="form-hint">
                        <?php if (!empty($item['start_time'])): ?><?= $view->e(substr((string) $item['start_time'], 0, 5)) ?> · <?php endif; ?>
                        <?= $view->e($item['notes'] ?? '') ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<?php if (!empty($canUpdate)): ?>
    <h2 class="section-heading">Thêm mốc lịch trình</h2>
    <form method="POST" action="/plans/<?= $view->ea($plan['public_id']) ?>/itinerary" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <div class="form-row-2">
            <div class="form-group">
                <label class="form-label" for="it_day">Ngày thứ *</label>
                <input class="form-input" id="it_day" name="day_number" type="number" min="1" value="1" required>
            </div>
            <div class="form-group">
                <label class="form-label" for="it_time">Giờ bắt đầu</label>
                <input class="form-input" id="it_time" name="start_time" type="time">
            </div>
        </div>
        <div class="form-group">
            <label class="form-label" for="it_title">Hoạt động / Địa điểm *</label>
            <input class="form-input" id="it_title" name="title" type="text" required maxlength="180">
        </div>
        <div class="form-group">
            <label class="form-label" for="it_notes">Ghi chú</label>
            <input class="form-input" id="it_notes" name="notes" type="text" maxlength="500">
        </div>
        <div><button type="submit" class="btn btn-primary">+ Thêm vào lịch trình</button></div>
    </form>
<?php endif; ?>
