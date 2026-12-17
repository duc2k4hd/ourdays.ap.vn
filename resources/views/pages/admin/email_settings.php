<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $settings */
/** @var array<string, int> $stats */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Cấu hình Email & SMTP</h1>
        <p class="page-subtitle">Quản lý SMTP tập trung (mật khẩu mã hóa AES-256-GCM, không hiển thị plaintext)</p>
    </div>
    <div style="display:flex;gap:8px;">
        <a class="btn" href="/admin/email/templates">Mẫu Email</a>
        <a class="btn" href="/admin/email/queue">Hàng đợi (<?= (int) ($stats['pending'] ?? 0) ?>)</a>
    </div>
</div>

<form method="POST" action="/admin/settings/email" class="form-stack" style="margin-bottom:28px;">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <label style="display:flex;align-items:center;gap:10px;">
        <input type="checkbox" name="is_enabled" value="1"<?= !empty($settings['is_enabled']) ? ' checked' : '' ?>>
        <strong>Kích hoạt hệ thống gửi email tự động</strong>
    </label>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="smtp_host">SMTP Host</label>
            <input class="form-input" id="smtp_host" name="smtp_host" type="text" value="<?= $view->ea($settings['smtp_host'] ?? '') ?>" placeholder="smtp.gmail.com">
        </div>
        <div class="form-group">
            <label class="form-label" for="smtp_port">SMTP Port</label>
            <input class="form-input" id="smtp_port" name="smtp_port" type="number" value="<?= (int) ($settings['smtp_port'] ?? 587) ?>">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="smtp_username">SMTP Username</label>
            <input class="form-input" id="smtp_username" name="smtp_username" type="text" value="<?= $view->ea($settings['smtp_username'] ?? '') ?>">
        </div>
        <div class="form-group">
            <label class="form-label" for="smtp_password">SMTP Password <?= !empty($settings['has_smtp_password']) ? '(đã lưu — bỏ trống nếu không đổi)' : '' ?></label>
            <input class="form-input" id="smtp_password" name="smtp_password" type="password" autocomplete="new-password" placeholder="••••••••">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="sender_name">Tên người gửi (Sender Name)</label>
            <input class="form-input" id="sender_name" name="sender_name" type="text" value="<?= $view->ea($settings['sender_name'] ?? 'My Space') ?>" placeholder="My Space">
        </div>
        <div class="form-group">
            <label class="form-label" for="sender_email">Email gửi đi (No-Reply / Sender Email)</label>
            <input class="form-input" id="sender_email" name="sender_email" type="email" value="<?= $view->ea($settings['sender_email'] ?? '') ?>" placeholder="no-reply@ourdays.ap.vn">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="smtp_encryption">Mã hóa</label>
            <select class="form-select" id="smtp_encryption" name="smtp_encryption">
                <option value="tls"<?= ($settings['smtp_encryption'] ?? 'tls') === 'tls' ? ' selected' : '' ?>>TLS (STARTTLS)</option>
                <option value="ssl"<?= ($settings['smtp_encryption'] ?? 'tls') === 'ssl' ? ' selected' : '' ?>>SSL (SMTPS)</option>
                <option value="none"<?= ($settings['smtp_encryption'] ?? 'tls') === 'none' ? ' selected' : '' ?>>Không mã hóa</option>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="default_notification_email">Email nhận thông báo thử nghiệm / quản trị</label>
            <input class="form-input" id="default_notification_email" name="default_notification_email" type="email" value="<?= $view->ea($settings['default_notification_email'] ?? '') ?>">
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="system_alert_email">Email cảnh báo hệ thống / bảo mật</label>
        <input class="form-input" id="system_alert_email" name="system_alert_email" type="email" value="<?= $view->ea($settings['system_alert_email'] ?? '') ?>">
    </div>

    <input type="hidden" name="smtp_auth" value="1">
    <input type="hidden" name="security_alert_email" value="<?= $view->ea($settings['security_alert_email'] ?? '') ?>">
    <div><button type="submit" class="btn btn-primary">Lưu cấu hình SMTP</button></div>
</form>

<h2 class="section-heading">Kiểm tra kết nối & Gửi email thử nghiệm</h2>
<div style="display:flex;gap:12px;flex-wrap:wrap;align-items:flex-end;">
    <form method="POST" action="/admin/settings/email/test-connection">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <button type="submit" class="btn">Kiểm tra kết nối SMTP</button>
    </form>

    <form method="POST" action="/admin/settings/email/send-test" style="display:flex;gap:8px;align-items:center;">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <input class="form-input" style="width:260px;" type="email" name="test_email" value="<?= $view->ea($settings['default_notification_email'] ?? '') ?>" placeholder="Email nhận thử nghiệm">
        <button type="submit" class="btn btn-primary">Send Test Email</button>
    </form>
</div>
<?php if (!empty($settings['last_test_status'])): ?>
    <p class="form-hint" style="margin-top:12px;">Kết quả gần nhất: <?= $view->e($settings['last_test_status']) ?> — <?= $view->e($settings['last_test_message'] ?? '') ?></p>
<?php endif; ?>
