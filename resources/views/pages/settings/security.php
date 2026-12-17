<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $sessions */
/** @var list<array<string, mixed>> $loginHistory */
/** @var string|null $currentSessionHash */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Bảo mật & Phiên đăng nhập</h1>
        <p class="page-subtitle">Kiểm soát các thiết bị đang đăng nhập và lịch sử truy cập gần đây</p>
    </div>
</div>

<nav class="tabs" aria-label="Mục cài đặt">
    <a class="tab-link" href="/settings/profile">Hồ sơ</a>
    <a class="tab-link is-active" href="/settings/security">Bảo mật & Phiên</a>
    <a class="tab-link" href="/settings/appearance">Giao diện</a>
</nav>

<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px;flex-wrap:wrap;">
    <h2 class="section-heading" style="margin:0;">Phiên đang hoạt động (<?= count($sessions) ?>)</h2>
    <form method="POST" action="/settings/security/sessions/revoke-others">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <button type="submit" class="btn btn-danger">Đăng xuất các thiết bị khác</button>
    </form>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php foreach ($sessions as $s): ?>
        <?php $isCurrent = ($s['id'] === $currentSessionHash); ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:500;">
                    <?= $view->e($s['device_label']) ?>
                    <?php if ($isCurrent): ?><span class="form-hint" style="color:var(--accent-primary);"> · Phiên hiện tại</span><?php endif; ?>
                </div>
                <div class="form-hint">IP: <?= $view->e($s['ip_address']) ?> · Hoạt động: <?= $view->e($s['last_activity_at']) ?> UTC</div>
            </div>
            <form method="POST" action="/settings/security/sessions/<?= $view->ea($s['id']) ?>/revoke">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <button type="submit" class="btn btn-danger"><?= $isCurrent ? 'Đăng xuất' : 'Thu hồi' ?></button>
            </form>
        </li>
    <?php endforeach; ?>
</ul>

<h2 class="section-heading">Lịch sử đăng nhập gần đây</h2>
<ul class="flat-list">
    <?php foreach ($loginHistory as $item): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:500;">Google OAuth — <?= $view->e($item['status']) ?></div>
                <div class="form-hint">IP: <?= $view->e($item['ip_address']) ?> · <?= $view->e($item['created_at']) ?> UTC</div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
