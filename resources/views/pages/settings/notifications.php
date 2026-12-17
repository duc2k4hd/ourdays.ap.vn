<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $pref */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Cài đặt Thông báo & Email</h1>
        <p class="page-subtitle">Tùy chỉnh email nhắc nhở, Daily/Weekly Digest và giờ yên tĩnh (Quiet Hours)</p>
    </div>
</div>

<nav class="tabs" aria-label="Mục cài đặt">
    <a class="tab-link" href="/settings/profile">Hồ sơ</a>
    <a class="tab-link" href="/settings/security">Bảo mật & Phiên</a>
    <a class="tab-link" href="/settings/appearance">Giao diện</a>
    <a class="tab-link is-active" href="/settings/notifications">Thông báo & Email</a>
    <a class="tab-link" href="/settings/data">Dữ liệu</a>
</nav>

<form method="POST" action="/settings/notifications" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="email_enabled" value="1"<?= !empty($pref['email_enabled']) ? ' checked' : '' ?>>
        <strong>Nhận thông báo qua Email</strong>
    </label>

    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="cat_reminder" value="1" checked>
        <span>Nhắc nhở sinh nhật, ngày kỷ niệm, sự kiện & lời nhắc thông minh</span>
    </label>

    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="daily_digest_enabled" value="1"<?= !empty($pref['daily_digest_enabled']) ? ' checked' : '' ?>>
        <span>Nhận Daily Digest hằng ngày (chỉ gửi khi có nội dung hữu ích)</span>
    </label>

    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="weekly_digest_enabled" value="1"<?= !empty($pref['weekly_digest_enabled']) ? ' checked' : '' ?>>
        <span>Nhận Weekly Digest sáng thứ Hai</span>
    </label>

    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="weekend_planner_enabled" value="1"<?= !empty($pref['weekend_planner_enabled']) ? ' checked' : '' ?>>
        <span>Nhận Weekend Planner tối thứ Sáu</span>
    </label>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="daily_digest_time">Giờ nhận Daily Digest</label>
            <input class="form-input" id="daily_digest_time" name="daily_digest_time" type="time" value="<?= $view->ea($pref['daily_digest_time'] ?? '07:00') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="quiet_hours_start">Giờ yên tĩnh (bắt đầu)</label>
            <input class="form-input" id="quiet_hours_start" name="quiet_hours_start" type="time" value="<?= $view->ea($pref['quiet_hours_start'] ?? '') ?>">
        </div>
    </div>

    <div><button type="submit" class="btn btn-primary">Lưu cấu hình thông báo</button></div>
</form>
