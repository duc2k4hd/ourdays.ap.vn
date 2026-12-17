<?php
/** @var App\Core\View $view */
/** @var string $content */
$activeAdminNav = (string) ($activeAdminNav ?? 'dashboard');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $view->e($pageTitle ?? 'Admin') ?> — Quản trị <?= $view->e($appName ?? 'My Space') ?></title>
    <link rel="icon" type="image/avif" href="<?= $view->asset('/assets/icons/favicon.avif') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $view->asset('/assets/icons/favicon-32.png') ?>">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $view->asset('/assets/icons/apple-touch-icon.png') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/app.css') ?>">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Điều hướng quản trị">
        <div class="brand-row">
            <a class="brand-link" href="/admin">
                <span class="brand-mark" style="background:#111827;" aria-hidden="true">A</span>
                <span class="brand-name">Admin Panel</span>
            </a>
        </div>
        <nav>
            <ul class="nav-list">
                <li><a class="nav-link<?= $activeAdminNav === 'dashboard' ? ' is-active' : '' ?>" href="/admin">Tổng quan</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'users' ? ' is-active' : '' ?>" href="/admin/users">Người dùng</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'audit' ? ' is-active' : '' ?>" href="/admin/audit-logs">Audit Logs</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'security' ? ' is-active' : '' ?>" href="/admin/security">Bảo mật</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'jobs' ? ' is-active' : '' ?>" href="/admin/jobs">Jobs</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'email' ? ' is-active' : '' ?>" href="/admin/settings/email">Email & SMTP</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'health' ? ' is-active' : '' ?>" href="/admin/system/health">System Health</a></li>
                <li><a class="nav-link<?= $activeAdminNav === 'settings' ? ' is-active' : '' ?>" href="/admin/settings">Cấu hình</a></li>
            </ul>
        </nav>
        <div class="sidebar-footer">
            <a class="nav-link" href="/dashboard">← Về ứng dụng</a>
        </div>
    </aside>

    <div class="app-main-wrap">
        <header class="topbar">
            <span class="breadcrumb-current">Khu vực quản trị hệ thống (/admin)</span>
        </header>
        <main class="main-content">
            <?php if (!empty($flashSuccess)): ?>
                <div class="alert alert-success" role="status"><?= $view->e($flashSuccess) ?></div>
            <?php endif; ?>
            <?php if (!empty($flashError)): ?>
                <div class="alert alert-danger" role="alert"><?= $view->e($flashError) ?></div>
            <?php endif; ?>
            <?= $content ?>
        </main>
    </div>
</div>
</body>
</html>
