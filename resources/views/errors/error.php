<?php
/** @var App\Core\View $view */
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= (int) ($status ?? 500) ?> — <?= $view->e($title ?? 'Lỗi') ?></title>
    <link rel="icon" type="image/avif" href="/assets/icons/favicon.avif">
    <link rel="icon" type="image/png" sizes="32x32" href="/assets/icons/favicon-32.png">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/icons/apple-touch-icon.png">
    <link rel="stylesheet" href="/assets/css/tokens.css">
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
<div class="auth-shell">
    <main class="auth-panel">
        <p class="form-hint" style="margin:0 0 6px;">Mã lỗi HTTP <?= (int) ($status ?? 500) ?></p>
        <h1 class="page-title" style="margin-bottom:8px;"><?= $view->e($title ?? 'Đã xảy ra lỗi') ?></h1>
        <p class="page-subtitle" style="margin-bottom:20px;"><?= $view->e($message ?? 'Vui lòng thử lại sau.') ?></p>
        <?php if (!empty($requestId)): ?>
            <p class="form-hint" style="margin-bottom:20px;">Mã đối chiếu: <code><?= $view->e($requestId) ?></code></p>
        <?php endif; ?>
        <a href="/dashboard" class="btn btn-primary">Quay lại trang chính</a>
    </main>
</div>
</body>
</html>
