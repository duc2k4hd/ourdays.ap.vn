<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $birthdays */
/** @var array<string, string> $groups */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Sinh nhật</h1>
        <p class="page-subtitle">Theo dõi sinh nhật Dương lịch & Âm lịch Việt Nam, tự động nhắc trước</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($birthdays === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có sinh nhật nào được lưu.</span></li>
    <?php else: ?>
        <?php foreach ($birthdays as $b): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot dot-blue" aria-hidden="true"></span>
                    <div>
                        <div style="font-weight:600;"><?= $view->e($b['person_name']) ?></div>
                        <div class="form-hint">
                            <?= (int) $b['birth_day'] ?>/<?= (int) $b['birth_month'] ?><?= !empty($b['birth_year']) ? '/' . (int) $b['birth_year'] : '' ?>
                            (<?= $b['calendar_type'] === 'lunar' ? 'Âm lịch' : 'Dương lịch' ?>)
                            · Tiếp theo: <?= $view->e($b['next_date']) ?>
                            <?php if ($b['turning_age'] !== null): ?> · Tròn <?= (int) $b['turning_age'] ?> tuổi<?php endif; ?>
                        </div>
                    </div>
                </div>
                <span style="font-weight:600;color:var(--accent-primary);">
                    <?= (int) $b['days_until'] === 0 ? 'Hôm nay!' : 'Còn ' . (int) $b['days_until'] . ' ngày' ?>
                </span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm sinh nhật</h2>
<form method="POST" action="/birthdays" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="person_name">Tên người thân / bạn bè *</label>
        <input class="form-input" id="person_name" name="person_name" type="text" required maxlength="150">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="birth_day">Ngày *</label>
            <input class="form-input" id="birth_day" name="birth_day" type="number" min="1" max="31" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="birth_month">Tháng *</label>
            <input class="form-input" id="birth_month" name="birth_month" type="number" min="1" max="12" required>
        </div>
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="birth_year">Năm sinh (để trống nếu không biết)</label>
            <input class="form-input" id="birth_year" name="birth_year" type="number" min="1900" max="2100">
        </div>
        <div class="form-group">
            <label class="form-label" for="calendar_type">Loại lịch</label>
            <select class="form-select" id="calendar_type" name="calendar_type">
                <option value="solar">Dương lịch</option>
                <option value="lunar">Âm lịch Việt Nam</option>
            </select>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu sinh nhật</button></div>
</form>
