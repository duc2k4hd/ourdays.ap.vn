<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $user */
$tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
$now = new DateTimeImmutable('now', new DateTimeZone($tz));
$formattedDate = $now->format('d/m/Y');
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tổng quan</h1>
        <p class="page-subtitle">Xin chào, <?= $view->e($user['display_name']) ?> · Hôm nay <?= $view->e($formattedDate) ?> · Không gian cá nhân</p>
    </div>
</div>

<section class="summary-banner" aria-label="Tóm tắt hôm nay">
    <p class="summary-banner-title">Trạng thái tài khoản</p>
    <p class="summary-banner-meta">
        <?= (int) ($activeSessionCount ?? 1) ?> phiên đăng nhập đang hoạt động · Múi giờ <?= $view->e($tz) ?>
    </p>
</section>

<h2 class="section-heading">Thao tác nhanh</h2>
<div class="quick-actions-grid">
    <a class="quick-action-btn" href="/settings/profile">Hồ sơ cá nhân</a>
    <a class="quick-action-btn" href="/settings/security">Phiên đăng nhập</a>
    <a class="quick-action-btn" href="/settings/appearance">Giao diện hiển thị</a>
</div>

<h2 class="section-heading">Nền tảng đã kích hoạt (Phase 1)</h2>
<ul class="flat-list">
    <li class="flat-list-item">
        <div class="flat-list-main">
            <span class="dot dot-blue" aria-hidden="true"></span>
            <span>Xác thực Google OAuth 2.0 + OpenID Connect (PKCE)</span>
        </div>
        <span class="form-hint">Đang hoạt động</span>
    </li>
    <li class="flat-list-item">
        <div class="flat-list-main">
            <span class="dot dot-green" aria-hidden="true"></span>
            <span>Quản lý phiên máy chủ, bảo vệ CSRF & CSP Header</span>
        </div>
        <span class="form-hint">Đang hoạt động</span>
    </li>
    <li class="flat-list-item">
        <div class="flat-list-main">
            <span class="dot dot-slate" aria-hidden="true"></span>
            <span>Tiếp theo: Phase 2 — Không gian làm việc & Phân quyền</span>
        </div>
        <span class="form-hint">Sắp triển khai</span>
    </li>
</ul>
