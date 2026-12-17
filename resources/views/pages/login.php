<?php
/** @var App\Core\View $view */
?>
<div style="display:flex;align-items:center;gap:12px;margin-bottom:20px;">
    <span class="brand-mark" aria-hidden="true"><?= $view->e(mb_strtoupper(mb_substr((string) ($appName ?? 'M'), 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
    <span style="font-size:18px;font-weight:700;"><?= $view->e($appName ?? 'My Space') ?></span>
</div>

<h1 class="page-title" style="margin-bottom:6px;">Đăng nhập</h1>
<p class="page-subtitle" style="margin-bottom:24px;">Không gian riêng tư quản lý địa điểm, kế hoạch, lịch và kỷ niệm của bạn.</p>

<a href="/auth/google" class="btn btn-primary google-btn">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
        <path d="M21.35 11.1h-9.18v2.92h5.27c-.23 1.24-.92 2.29-1.97 2.99v2.48h3.18c1.86-1.71 2.94-4.24 2.94-7.24 0-.69-.06-1.36-.24-2.15z"/>
        <path d="M12.17 22c2.66 0 4.89-.88 6.52-2.39l-3.18-2.48c-.88.59-2.01.94-3.34.94-2.57 0-4.74-1.73-5.52-4.06H3.36v2.56A9.83 9.83 0 0 0 12.17 22z"/>
        <path d="M6.65 14.01a5.9 5.9 0 0 1 0-3.79V7.66H3.36a9.84 9.84 0 0 0 0 8.91l3.29-2.56z"/>
        <path d="M12.17 6.16c1.45 0 2.74.5 3.77 1.48l2.83-2.83C17.05 3.21 14.83 2.23 12.17 2.23A9.83 9.83 0 0 0 3.36 7.66l3.29 2.56c.78-2.33 2.95-4.06 5.52-4.06z"/>
    </svg>
    <span>Tiếp tục với Google</span>
</a>

<p class="form-hint" style="margin-top:20px;line-height:1.6;">
    Dữ liệu của bạn luôn riêng tư theo mặc định. Khi đăng nhập, bạn đồng ý với
    <a href="/terms">Điều khoản sử dụng</a> và <a href="/privacy">Chính sách quyền riêng tư</a>.
</p>
