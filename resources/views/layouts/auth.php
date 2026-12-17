<?php
/** @var App\Core\View $view */
/** @var string $content */
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= $view->e($pageTitle ?? 'Đăng nhập') ?> — <?= $view->e($appName ?? 'My Space') ?></title>
    <link rel="icon" type="image/avif" href="<?= $view->asset('/assets/icons/favicon.avif') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $view->asset('/assets/icons/favicon-32.png') ?>">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $view->asset('/assets/icons/apple-touch-icon.png') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/app.css') ?>">
</head>
<body>
<div class="auth-shell">
    <main class="auth-panel">
        <?php if (!empty($flashSuccess)): ?>
            <div class="alert alert-success" role="status"><?= $view->e($flashSuccess) ?></div>
        <?php endif; ?>
        <?php if (!empty($flashError)): ?>
            <div class="alert alert-danger" role="alert"><?= $view->e($flashError) ?></div>
        <?php endif; ?>
        <?= $content ?>
    </main>
</div>
</body>
</html>
