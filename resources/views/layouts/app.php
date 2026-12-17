<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $authUser */
/** @var string $content */
$themePref = (string) ($authUser['theme'] ?? 'system');
$isCollapsed = !empty($authUser['sidebar_collapsed']);
$displayName = (string) ($authUser['display_name'] ?? 'Người dùng');
$initials = mb_strtoupper(mb_substr($displayName, 0, 1, 'UTF-8'), 'UTF-8');
$activeNav = (string) ($activeNav ?? 'dashboard');
?>
<!DOCTYPE html>
<html lang="<?= $view->ea($authUser['locale'] ?? 'vi') ?>" data-theme-pref="<?= $view->ea($themePref) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="<?= $view->ea($csrfToken ?? '') ?>">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/avif" href="<?= $view->asset('/assets/icons/favicon.avif') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $view->asset('/assets/icons/favicon-32.png') ?>">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $view->asset('/assets/icons/apple-touch-icon.png') ?>">
    <meta name="theme-color" content="#2563EB">
    <title><?= $view->e($pageTitle ?? 'Tổng quan') ?> — <?= $view->e($appName ?? 'My Space') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/app.css') ?>">
</head>
<body>
<div id="appShell" class="app-shell<?= $isCollapsed ? ' is-collapsed' : '' ?>">
    <aside class="sidebar" aria-label="Điều hướng chính">
        <div class="brand-row">
            <a class="brand-link" href="/dashboard">
                <span class="brand-mark" aria-hidden="true"><?= $view->e(mb_strtoupper(mb_substr((string) ($appName ?? 'M'), 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
                <span class="brand-name"><?= $view->e($appName ?? 'My Space') ?></span>
            </a>
            <button type="button" id="sidebarCollapseBtn" class="btn btn-icon" aria-label="Thu gọn thanh bên" aria-expanded="<?= $isCollapsed ? 'false' : 'true' ?>">
                <svg class="nav-icon" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>

        <form method="POST" action="/workspaces/switch" class="ws-switcher-form">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <select id="workspaceSwitcherSelect" name="workspace_key" class="workspace-switcher" aria-label="Chuyển không gian làm việc">
                <?php foreach (($workspaces ?? []) as $wsItem): ?>
                    <?php $isSelected = empty($isAllWorkspaces) && isset($activeWorkspace['public_id']) && $activeWorkspace['public_id'] === $wsItem['public_id']; ?>
                    <option value="<?= $view->ea($wsItem['public_id']) ?>"<?= $isSelected ? ' selected' : '' ?>>
                        <?= $view->e($wsItem['name']) ?>
                    </option>
                <?php endforeach; ?>
                <option value="all"<?= !empty($isAllWorkspaces) ? ' selected' : '' ?>>Tất cả không gian</option>
            </select>
        </form>

        <nav class="sidebar-scroll">
            <div class="nav-group-label">Hằng ngày</div>
            <ul class="nav-list">
                <li>
                    <a class="nav-link<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/dashboard">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5.5v-6.5h-5V22H4a1 1 0 0 1-1-1z"/></svg>
                        <span class="sidebar-label">Tổng quan</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'today' ? ' is-active' : '' ?>" href="/today">
                        <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15 15"/></svg>
                        <span class="sidebar-label">Hôm nay</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'calendar' ? ' is-active' : '' ?>" href="/calendar">
                        <svg class="nav-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                        <span class="sidebar-label">Lịch</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'tasks' ? ' is-active' : '' ?>" href="/tasks">
                        <svg class="nav-icon" viewBox="0 0 24 24"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                        <span class="sidebar-label">Công việc</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'reminders' ? ' is-active' : '' ?>" href="/reminders">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span class="sidebar-label">Lời nhắc</span>
                    </a>
                </li>
            </ul>

            <div class="nav-group-label">Địa điểm &amp; Kế hoạch</div>
            <ul class="nav-list">
                <li>
                    <a class="nav-link<?= $activeNav === 'places' ? ' is-active' : '' ?>" href="/places">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <span class="sidebar-label">Địa điểm</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'plans' ? ' is-active' : '' ?>" href="/plans">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M3 6h18M3 12h18M3 18h12"/></svg>
                        <span class="sidebar-label">Kế hoạch</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'expenses' ? ' is-active' : '' ?>" href="/expenses">
                        <svg class="nav-icon" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path d="M2 10h20"/></svg>
                        <span class="sidebar-label">Chi phí</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'collections' ? ' is-active' : '' ?>" href="/collections">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/></svg>
                        <span class="sidebar-label">Bộ sưu tập</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'wishlists' ? ' is-active' : '' ?>" href="/wishlists">
                        <svg class="nav-icon" viewBox="0 0 24 24"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
                        <span class="sidebar-label">Mong muốn</span>
                    </a>
                </li>
            </ul>

            <div class="nav-group-label">Đời sống &amp; Kỷ niệm</div>
            <ul class="nav-list">
                <li>
                    <a class="nav-link<?= $activeNav === 'contacts' ? ' is-active' : '' ?>" href="/contacts">
                        <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="9" cy="7" r="4"/><path d="M3 21v-2a4 4 0 0 1 4-4h4a4 4 0 0 1 4 4v2"/><path d="M16 3.13a4 4 0 0 1 0 7.75M21 21v-2a4 4 0 0 0-3-3.85"/></svg>
                        <span class="sidebar-label">Mọi người</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'birthdays' ? ' is-active' : '' ?>" href="/birthdays">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M20 21v-8a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8"/><path d="M4 16s.5-1 2-1 2.5 2 4 2 2.5-2 4-2 2.5 2 4 2 2-1 2-1"/><path d="M12 7V4"/></svg>
                        <span class="sidebar-label">Sinh nhật</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'weddings' ? ' is-active' : '' ?>" href="/weddings">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        <span class="sidebar-label">Đám cưới</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'anniversaries' ? ' is-active' : '' ?>" href="/anniversaries">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                        <span class="sidebar-label">Kỷ niệm</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'memories' ? ' is-active' : '' ?>" href="/memories">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>
                        <span class="sidebar-label">Nhật ký</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'notes' ? ' is-active' : '' ?>" href="/notes">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
                        <span class="sidebar-label">Ghi chú</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'gifts' ? ' is-active' : '' ?>" href="/gifts">
                        <svg class="nav-icon" viewBox="0 0 24 24"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/></svg>
                        <span class="sidebar-label">Quà tặng</span>
                    </a>
                </li>
            </ul>

            <div class="nav-group-label">Không gian &amp; Hệ thống</div>
            <ul class="nav-list">
                <li>
                    <a class="nav-link<?= $activeNav === 'workspaces' ? ' is-active' : '' ?>" href="/workspaces">
                        <svg class="nav-icon" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                        <span class="sidebar-label">Không gian</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'shared' ? ' is-active' : '' ?>" href="/shared-with-me">
                        <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="18" cy="5" r="3"/><circle cx="6" cy="12" r="3"/><circle cx="18" cy="19" r="3"/><path d="M8.59 13.51 15.42 17.49M15.41 6.51 8.59 10.49"/></svg>
                        <span class="sidebar-label">Được chia sẻ</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'invitations' ? ' is-active' : '' ?>" href="/invitations">
                        <svg class="nav-icon" viewBox="0 0 24 24"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>
                        <span class="sidebar-label">Lời mời<?= !empty($pendingInvitationsCount) ? ' (' . (int) $pendingInvitationsCount . ')' : '' ?></span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'automations' ? ' is-active' : '' ?>" href="/automations">
                        <svg class="nav-icon" viewBox="0 0 24 24"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                        <span class="sidebar-label">Tự động hóa</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'notifications' ? ' is-active' : '' ?>" href="/notifications">
                        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                        <span class="sidebar-label">Thông báo</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'trash' ? ' is-active' : '' ?>" href="/trash">
                        <svg class="nav-icon" viewBox="0 0 24 24"><polyline points="3 6 5 6 21 6"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/><path d="M10 11v6M14 11v6"/></svg>
                        <span class="sidebar-label">Thùng rác</span>
                    </a>
                </li>
                <li>
                    <a class="nav-link<?= $activeNav === 'settings' ? ' is-active' : '' ?>" href="/settings/profile">
                        <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 1 1-4 0v-.09a1.65 1.65 0 0 0-1-1.51 1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 1 1 0-4h.09a1.65 1.65 0 0 0 1.51-1 1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33h.09a1.65 1.65 0 0 0 1-1.51V3a2 2 0 1 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82v.09a1.65 1.65 0 0 0 1.51 1H21a2 2 0 1 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/></svg>
                        <span class="sidebar-label">Cài đặt</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="sidebar-footer">
            <div class="theme-pill" role="group" aria-label="Chuyển đổi giao diện Sáng / Tối">
                <button type="button" class="theme-pill-btn" data-theme-set="light" aria-label="Giao diện sáng" title="Sáng">
                    <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41"/></svg>
                </button>
                <button type="button" class="theme-pill-btn" data-theme-set="dark" aria-label="Giao diện tối" title="Tối">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
            </div>
            <form method="POST" action="/logout">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <button type="submit" class="nav-link nav-logout-btn">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                    <span class="sidebar-label">Đăng xuất</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="app-main-wrap">
        <header class="topbar">
            <nav class="breadcrumb" aria-label="Đường dẫn">
                <?php foreach (($breadcrumbs ?? []) as $idx => $crumb): ?>
                    <?php if ($idx > 0): ?><span class="breadcrumb-sep" aria-hidden="true">/</span><?php endif; ?>
                    <?php if (!empty($crumb['url'])): ?>
                        <a href="<?= $view->eu($crumb['url']) ?>"><?= $view->e($crumb['label']) ?></a>
                    <?php else: ?>
                        <span class="breadcrumb-current"><?= $view->e($crumb['label']) ?></span>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <div class="topbar-actions">
                <button type="button" id="cmdPaletteTrigger" class="search-trigger" aria-label="Tìm kiếm nhanh">
                    <span class="search-trigger-left">
                        <svg class="search-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                        <span class="search-label">Tìm kiếm...</span>
                    </span>
                    <kbd class="kbd">Ctrl K</kbd>
                </button>
                <a href="/notifications" class="topbar-icon-btn" aria-label="Thông báo" title="Thông báo">
                    <svg class="nav-icon" viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/></svg>
                </a>
                <a href="/settings/profile" class="avatar-btn" title="<?= $view->ea($displayName) ?>" aria-label="Hồ sơ cá nhân">
                    <?php if (!empty($authUser['google_avatar_url'])): ?>
                        <img src="<?= $view->eu($authUser['google_avatar_url']) ?>" alt="<?= $view->ea($displayName) ?>" referrerpolicy="no-referrer">
                    <?php else: ?>
                        <?= $view->e($initials) ?>
                    <?php endif; ?>
                </a>
            </div>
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

<!-- Mobile Bottom Navigation -->
<nav class="mobile-bottom-nav" aria-label="Điều hướng di động">
    <a class="mobile-nav-item<?= $activeNav === 'dashboard' ? ' is-active' : '' ?>" href="/dashboard">
        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M3 10.5 12 3l9 7.5V21a1 1 0 0 1-1 1h-5.5v-6.5h-5V22H4a1 1 0 0 1-1-1z"/></svg>
        <span>Tổng quan</span>
    </a>
    <a class="mobile-nav-item<?= $activeNav === 'places' ? ' is-active' : '' ?>" href="/places">
        <svg class="nav-icon" viewBox="0 0 24 24"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
        <span>Địa điểm</span>
    </a>
    <button type="button" class="mobile-nav-item" data-open-sheet="sheetQuickActions" aria-label="Tạo mới">
        <span class="mobile-nav-create-circle" aria-hidden="true">+</span>
        <span>Tạo mới</span>
    </button>
    <a class="mobile-nav-item<?= $activeNav === 'calendar' ? ' is-active' : '' ?>" href="/calendar">
        <svg class="nav-icon" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
        <span>Lịch</span>
    </a>
    <button type="button" class="mobile-nav-item" data-open-sheet="sheetMore" aria-label="Khác">
        <svg class="nav-icon" viewBox="0 0 24 24"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg>
        <span>Khác</span>
    </button>
</nav>

<div id="mobileSheetBackdrop" class="mobile-sheet-backdrop" aria-hidden="true"></div>

<div id="sheetQuickActions" class="mobile-sheet" role="dialog" aria-label="Thao tác nhanh">
    <div class="sheet-handle" aria-hidden="true"></div>
    <h2 class="section-heading">Tạo mới nhanh</h2>
    <div class="quick-actions-grid" style="margin-bottom:0;">
        <a class="quick-action-btn" href="/places/create"><span class="qa-icon qa-blue">+</span><span>Địa điểm</span></a>
        <a class="quick-action-btn" href="/birthdays"><span class="qa-icon qa-pink">+</span><span>Sinh nhật</span></a>
        <a class="quick-action-btn" href="/plans"><span class="qa-icon qa-emerald">+</span><span>Kế hoạch</span></a>
        <a class="quick-action-btn" href="/tasks"><span class="qa-icon qa-warm">+</span><span>Công việc</span></a>
        <a class="quick-action-btn" href="/notes"><span class="qa-icon qa-violet">+</span><span>Ghi chú</span></a>
        <a class="quick-action-btn" href="/calendar"><span class="qa-icon qa-blue">+</span><span>Sự kiện</span></a>
    </div>
</div>

<div id="sheetMore" class="mobile-sheet" role="dialog" aria-label="Menu khác">
    <div class="sheet-handle" aria-hidden="true"></div>
    <h2 class="section-heading">Khám phá &amp; Cài đặt</h2>
    <div class="mobile-more-grid">
        <a class="mobile-more-tile" href="/today">Hôm nay</a>
        <a class="mobile-more-tile" href="/plans">Kế hoạch</a>
        <a class="mobile-more-tile" href="/tasks">Công việc</a>
        <a class="mobile-more-tile" href="/birthdays">Sinh nhật</a>
        <a class="mobile-more-tile" href="/weddings">Đám cưới</a>
        <a class="mobile-more-tile" href="/anniversaries">Kỷ niệm</a>
        <a class="mobile-more-tile" href="/memories">Nhật ký</a>
        <a class="mobile-more-tile" href="/notes">Ghi chú</a>
        <a class="mobile-more-tile" href="/reminders">Lời nhắc</a>
        <a class="mobile-more-tile" href="/workspaces">Không gian</a>
    </div>
    <ul class="flat-list" style="margin-top:12px;">
        <li class="flat-list-item"><a href="/settings/profile">Hồ sơ cá nhân</a></li>
        <li class="flat-list-item"><a href="/settings/notifications">Thông báo &amp; Email</a></li>
        <li class="flat-list-item"><a href="/settings/appearance">Giao diện &amp; Hiển thị</a></li>
        <li class="flat-list-item">
            <form method="POST" action="/logout" style="width:100%;">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <button type="submit" class="btn btn-danger" style="width:100%;">Đăng xuất</button>
            </form>
        </li>
    </ul>
</div>

<!-- Command Palette (Ctrl+K / Cmd+K) -->
<div id="cmdPaletteModal" class="cmd-modal" role="dialog" aria-modal="true" aria-label="Tìm kiếm và điều hướng nhanh">
    <div class="cmd-panel">
        <input id="cmdPaletteInput" class="cmd-input" type="search" placeholder="Tìm địa điểm, kế hoạch, sinh nhật, ghi chú..." autocomplete="off">
        <ul id="cmdPaletteResults" class="flat-list cmd-results">
            <li class="flat-list-item"><a href="/places/create">+ Thêm địa điểm mới</a><span class="form-hint">Tạo mới</span></li>
            <li class="flat-list-item"><a href="/calendar">Mở Lịch</a><span class="form-hint">Điều hướng</span></li>
            <li class="flat-list-item"><a href="/birthdays">Sinh nhật sắp tới</a><span class="form-hint">Điều hướng</span></li>
            <li class="flat-list-item"><a href="/trash">Mở Thùng rác</a><span class="form-hint">Điều hướng</span></li>
        </ul>
    </div>
</div>

<script type="module" src="<?= $view->asset('/assets/js/app.js') ?>"></script>
<script type="module" src="<?= $view->asset('/assets/js/media-lightbox.js') ?>"></script>
</body>
</html>
