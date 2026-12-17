<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $reminders */
/** @var array<string, string> $recurrenceTypes */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Lời nhắc thông minh</h1>
        <p class="page-subtitle">Tạo lời nhắc lặp lại, hoãn (Snooze) nhanh và nhận email đúng giờ</p>
    </div>
</div>

<div class="filter-chips-row" style="margin-bottom:16px;">
    <a href="/reminders" class="filter-chip<?= empty($bucket) ? ' is-active' : '' ?>">Tất cả</a>
    <a href="/reminders?bucket=upcoming" class="filter-chip<?= ($bucket ?? '') === 'upcoming' ? ' is-active' : '' ?>">Sắp tới</a>
    <a href="/reminders?bucket=overdue" class="filter-chip<?= ($bucket ?? '') === 'overdue' ? ' is-active' : '' ?>">Quá hạn</a>
    <a href="/reminders?bucket=completed" class="filter-chip<?= ($bucket ?? '') === 'completed' ? ' is-active' : '' ?>">Đã xong</a>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($reminders === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có lời nhắc nào.</span></li>
    <?php else: ?>
        <?php foreach ($reminders as $r): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($r['title']) ?></div>
                    <div class="form-hint">
                        <?= $view->e($recurrenceTypes[$r['recurrence_type'] ?? 'once'] ?? '') ?>
                        · Lần tới: <?= $view->e($r['next_trigger_at'] ?? 'Đã xong') ?> UTC
                    </div>
                </div>
                <?php if ($r['status'] !== 'done'): ?>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <form method="POST" action="/reminders/<?= $view->ea($r['public_id']) ?>/snooze">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <input type="hidden" name="minutes" value="30">
                            <button type="submit" class="btn">Hoãn 30p</button>
                        </form>
                        <form method="POST" action="/reminders/<?= $view->ea($r['public_id']) ?>/done">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <button type="submit" class="btn btn-primary">Xong</button>
                        </form>
                    </div>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo lời nhắc mới</h2>
<form method="POST" action="/reminders" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="rem_title">Nội dung nhắc nhở *</label>
        <input class="form-input" id="rem_title" name="title" type="text" required maxlength="200" placeholder="Ví dụ: Gọi điện cho bố mẹ, Đặt vé đi chơi...">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="remind_at">Thời điểm (UTC) *</label>
            <input class="form-input" id="remind_at" name="remind_at" type="datetime-local" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="recurrence_type">Chu kỳ lặp</label>
            <select class="form-select" id="recurrence_type" name="recurrence_type">
                <?php foreach ($recurrenceTypes as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu lời nhắc</button></div>
</form>
