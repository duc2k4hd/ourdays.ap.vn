<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $rules */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Quy tắc Tự động hóa (Automations)</h1>
        <p class="page-subtitle">Cấu hình gửi email tự động theo sự kiện và điều kiện an toàn (không thực thi mã tùy ý)</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($rules === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có quy tắc tự động hóa nào.</span></li>
    <?php else: ?>
        <?php foreach ($rules as $r): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($r['name']) ?></div>
                    <div class="form-hint">Sự kiện: <code><?= $view->e($r['event_type']) ?></code> → Mẫu: <code><?= $view->e($r['template_key']) ?></code> · Thành công: <?= (int) $r['success_count'] ?></div>
                </div>
                <span class="form-hint"><?= !empty($r['is_active']) ? 'Đang bật' : 'Tạm dừng' ?></span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo quy tắc mới</h2>
<form method="POST" action="/automations" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="auto_name">Tên quy tắc *</label>
        <input class="form-input" id="auto_name" name="name" type="text" required maxlength="150" placeholder="Ví dụ: Nhắc sinh nhật trước 7 ngày">
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="auto_mod">Module</label>
            <select class="form-select" id="auto_mod" name="module">
                <option value="birthdays">Birthdays</option>
                <option value="anniversaries">Anniversaries</option>
                <option value="plans">Plans</option>
                <option value="tasks">Tasks</option>
                <option value="reminders">Reminders</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="auto_evt">Loại sự kiện (Event Type)</label>
            <input class="form-input" id="auto_evt" name="event_type" type="text" required value="birthday.upcoming" placeholder="birthday.upcoming">
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="auto_tpl">Mẫu Email</label>
        <select class="form-select" id="auto_tpl" name="template_key">
            <option value="birthday_reminder">birthday_reminder</option>
            <option value="anniversary_milestone">anniversary_milestone</option>
            <option value="smart_reminder">smart_reminder</option>
            <option value="daily_digest">daily_digest</option>
        </select>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Tạo quy tắc</button></div>
</form>
