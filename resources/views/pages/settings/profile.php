<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $user */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Cài đặt tài khoản</h1>
        <p class="page-subtitle">Quản lý hồ sơ, phiên đăng nhập và hiển thị cá nhân</p>
    </div>
</div>

<nav class="tabs" aria-label="Mục cài đặt">
    <a class="tab-link is-active" href="/settings/profile">Hồ sơ</a>
    <a class="tab-link" href="/settings/security">Bảo mật & Phiên</a>
    <a class="tab-link" href="/settings/appearance">Giao diện</a>
</nav>

<form method="POST" action="/settings/profile" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-group">
        <label class="form-label" for="display_name">Tên hiển thị</label>
        <input class="form-input" id="display_name" name="display_name" type="text" required minlength="2" maxlength="120" value="<?= $view->ea($user['display_name'] ?? '') ?>">
        <span class="form-hint">Tên tùy chỉnh sẽ không bị ghi đè khi bạn đăng nhập lại bằng Google.</span>
    </div>

    <div class="form-group">
        <label class="form-label" for="email">Email Google liên kết</label>
        <input class="form-input" id="email" type="email" value="<?= $view->ea($user['email'] ?? '') ?>" disabled>
    </div>

    <div class="form-group">
        <label class="form-label" for="locale">Ngôn ngữ</label>
        <select class="form-select" id="locale" name="locale">
            <option value="vi"<?= ($user['locale'] ?? 'vi') === 'vi' ? ' selected' : '' ?>>Tiếng Việt</option>
            <option value="en"<?= ($user['locale'] ?? 'vi') === 'en' ? ' selected' : '' ?>>English</option>
        </select>
    </div>

    <div class="form-group">
        <label class="form-label" for="timezone">Múi giờ</label>
        <select class="form-select" id="timezone" name="timezone">
            <?php foreach (['Asia/Ho_Chi_Minh', 'Asia/Bangkok', 'Asia/Tokyo', 'Asia/Singapore', 'UTC'] as $tz): ?>
                <option value="<?= $view->ea($tz) ?>"<?= ($user['timezone'] ?? 'Asia/Ho_Chi_Minh') === $tz ? ' selected' : '' ?>><?= $view->e($tz) ?></option>
            <?php endforeach; ?>
        </select>
    </div>

    <div>
        <button type="submit" class="btn btn-primary">Lưu thay đổi</button>
    </div>
</form>
