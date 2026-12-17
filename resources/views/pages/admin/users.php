<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $users */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Quản lý Người dùng</h1>
        <p class="page-subtitle">Khóa/mở khóa tài khoản và thu hồi phiên đăng nhập (không hiển thị token hay nội dung riêng tư)</p>
    </div>
</div>

<ul class="flat-list">
    <?php foreach ($users as $u): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:600;"><?= $view->e($u['display_name']) ?> <span class="form-hint">· <?= $view->e($u['status']) ?></span></div>
                <div class="form-hint"><?= $view->e($u['email'] ?? '') ?> · Đăng ký: <?= $view->e($u['created_at']) ?> UTC</div>
            </div>
            <div>
                <?php if ($u['status'] === 'active'): ?>
                    <form method="POST" action="/admin/users/<?= $view->ea($u['public_id']) ?>/lock">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn btn-danger">Khóa tài khoản</button>
                    </form>
                <?php else: ?>
                    <form method="POST" action="/admin/users/<?= $view->ea($u['public_id']) ?>/unlock">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn">Mở khóa</button>
                    </form>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
</ul>
