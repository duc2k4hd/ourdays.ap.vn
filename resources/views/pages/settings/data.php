<?php
/** @var App\Core\View $view */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Dữ liệu cá nhân</h1>
        <p class="page-subtitle">Xuất bản sao dữ liệu thuộc sở hữu của bạn theo chuẩn Privacy by Design</p>
    </div>
</div>

<nav class="tabs" aria-label="Mục cài đặt">
    <a class="tab-link" href="/settings/profile">Hồ sơ</a>
    <a class="tab-link" href="/settings/security">Bảo mật & Phiên</a>
    <a class="tab-link" href="/settings/appearance">Giao diện</a>
    <a class="tab-link is-active" href="/settings/data">Dữ liệu</a>
</nav>

<section style="max-width:560px;">
    <h2 class="section-heading">Xuất dữ liệu cá nhân (JSON)</h2>
    <p class="page-subtitle" style="margin-bottom:16px;">Tải về toàn bộ hồ sơ, địa điểm, danh bạ, sinh nhật, kỷ niệm, nhật ký, ghi chú và công việc do bạn tạo. Mọi lượt xuất dữ liệu đều được ghi nhận trong nhật ký kiểm toán.</p>
    <a href="/settings/data/export" class="btn btn-primary">Tải xuống dữ liệu JSON</a>
</section>
