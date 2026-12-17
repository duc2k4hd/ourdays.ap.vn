<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $invitationsList */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Lời mời chờ xử lý</h1>
        <p class="page-subtitle">Các lời mời tham gia không gian chung hoặc chia sẻ tài nguyên gửi tới email của bạn</p>
    </div>
</div>

<?php if ($invitationsList === []): ?>
    <p class="page-subtitle">Hiện không có lời mời nào đang chờ xử lý.</p>
<?php else: ?>
    <ul class="flat-list">
        <?php foreach ($invitationsList as $inv): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;">
                        <?= $view->e($inv['workspace_name'] ?: $inv['resource_title'] ?: 'Tài nguyên được chia sẻ') ?>
                    </div>
                    <div class="form-hint">
                        Người mời: <?= $view->e($inv['inviter_name']) ?>
                        <?php if (!empty($inv['role_name'])): ?> · Vai trò: <?= $view->e($inv['role_name']) ?><?php endif; ?>
                        · Hết hạn: <?= $view->e($inv['expires_at']) ?> UTC
                    </div>
                </div>
                <div style="display:flex;gap:8px;">
                    <form method="POST" action="/invitations/<?= $view->ea($inv['public_id']) ?>/accept">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn btn-primary">Chấp nhận</button>
                    </form>
                    <form method="POST" action="/invitations/<?= $view->ea($inv['public_id']) ?>/decline">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <button type="submit" class="btn">Từ chối</button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
