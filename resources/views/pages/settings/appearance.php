<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $user */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Giao diện & Hiển thị</h1>
        <p class="page-subtitle">Tùy chỉnh chế độ sáng/tối và bố cục làm việc mặc định</p>
    </div>
</div>

<nav class="tabs" aria-label="Mục cài đặt">
    <a class="tab-link" href="/settings/profile">Hồ sơ</a>
    <a class="tab-link" href="/settings/security">Bảo mật & Phiên</a>
    <a class="tab-link is-active" href="/settings/appearance">Giao diện</a>
</nav>

<form method="POST" action="/settings/appearance" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-group">
        <label class="form-label" for="theme">Chế độ màu</label>
        <select class="form-select" id="theme" name="theme">
            <option value="system"<?= ($user['theme'] ?? 'system') === 'system' ? ' selected' : '' ?>>Theo hệ thống</option>
            <option value="light"<?= ($user['theme'] ?? 'system') === 'light' ? ' selected' : '' ?>>Sáng (Light)</option>
            <option value="dark"<?= ($user['theme'] ?? 'system') === 'dark' ? ' selected' : '' ?>>Tối (Dark)</option>
        </select>
    </div>

    <div class="form-group">
        <label class="form-label" for="place_default_view">Chế độ xem Địa điểm mặc định</label>
        <select class="form-select" id="place_default_view" name="place_default_view">
            <option value="list"<?= ($user['place_default_view'] ?? 'list') === 'list' ? ' selected' : '' ?>>Danh sách (List View)</option>
            <option value="compact"<?= ($user['place_default_view'] ?? 'list') === 'compact' ? ' selected' : '' ?>>Danh sách gọn (Compact)</option>
            <option value="table"<?= ($user['place_default_view'] ?? 'list') === 'table' ? ' selected' : '' ?>>Bảng dữ liệu (Table)</option>
            <option value="gallery"<?= ($user['place_default_view'] ?? 'list') === 'gallery' ? ' selected' : '' ?>>Thư viện ảnh (Gallery)</option>
            <option value="map"<?= ($user['place_default_view'] ?? 'list') === 'map' ? ' selected' : '' ?>>Bản đồ (Map)</option>
        </select>
    </div>

    <label style="display:flex;align-items:center;gap:10px;cursor:pointer;">
        <input type="checkbox" name="sidebar_collapsed" value="1"<?= !empty($user['sidebar_collapsed']) ? ' checked' : '' ?>>
        <span>Thu gọn thanh bên mặc định trên máy tính</span>
    </label>

    <div>
        <button type="submit" class="btn btn-primary">Lưu giao diện</button>
    </div>
</form>
