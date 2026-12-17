<?php
/** @var App\Core\View $view */
?>
<h1 class="page-title" style="margin-bottom:12px;">Chính sách quyền riêng tư</h1>
<p class="page-subtitle" style="margin-bottom:16px;">Mọi dữ liệu cá nhân của bạn trên <?= $view->e($appName ?? 'My Space') ?> đều ở trạng thái riêng tư theo mặc định.</p>
<p style="font-size:14px;color:var(--text-secondary);">Hệ thống chỉ yêu cầu thông tin cơ bản từ Google (OpenID, Email, Hồ sơ) để xác thực đăng nhập, không đọc Gmail, Google Drive hay Danh bạ Google của bạn. Dữ liệu chỉ được chia sẻ khi bạn chủ động cấp quyền.</p>
<p style="margin-top:20px;"><a href="/login" class="btn">Quay lại đăng nhập</a></p>
