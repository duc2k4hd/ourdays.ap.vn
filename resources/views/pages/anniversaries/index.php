<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $anniversaries */
/** @var array<string, string> $categories */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Ngày kỷ niệm</h1>
        <p class="page-subtitle">Đếm ngày đã qua và theo dõi các cột mốc 100, 365, 500, 1.000 ngày</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($anniversaries === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có ngày kỷ niệm nào.</span></li>
    <?php else: ?>
        <?php foreach ($anniversaries as $a): ?>
            <?php $st = $a['stats']; ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot dot-pink" aria-hidden="true"></span>
                    <div>
                        <div style="font-weight:600;"><?= $view->e($a['title']) ?></div>
                        <div class="form-hint">
                            Từ <?= $view->e($a['start_date']) ?>
                            · <?= (int) $st['years'] ?> năm <?= (int) $st['months'] ?> tháng <?= (int) $st['days'] ?> ngày
                            <?php if (!empty($st['next_milestone'])): ?>
                                · Mốc <?= (int) $st['next_milestone']['days'] ?> ngày vào <?= $view->e($st['next_milestone']['date']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <span style="font-weight:600;color:var(--accent-primary);"><?= (int) $st['days_elapsed'] ?> ngày</span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm ngày kỷ niệm</h2>
<form method="POST" action="/anniversaries" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="ann_title">Tên ngày kỷ niệm *</label>
        <input class="form-input" id="ann_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Ngày quen nhau, Ngày tốt nghiệp...">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="start_date">Ngày bắt đầu *</label>
            <input class="form-input" id="start_date" name="start_date" type="date" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="count_mode">Cách đếm ngày</label>
            <select class="form-select" id="count_mode" name="count_mode">
                <option value="one_based">Ngày bắt đầu là ngày thứ 1</option>
                <option value="zero_based">Ngày bắt đầu là ngày thứ 0</option>
            </select>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu ngày kỷ niệm</button></div>
</form>
