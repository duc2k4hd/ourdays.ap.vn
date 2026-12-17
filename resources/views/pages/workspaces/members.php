<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $workspace */
/** @var list<array<string, mixed>> $members */
/** @var list<array<string, mixed>> $pendingInvitations */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Thành viên — <?= $view->e($workspace['name']) ?></h1>
        <p class="page-subtitle">Quản lý thành viên, vai trò và lời mời tham gia không gian</p>
    </div>
    <a class="btn" href="/workspaces">Quay lại</a>
</div>

<h2 class="section-heading">Thành viên hiện tại (<?= count($members) ?>)</h2>
<ul class="flat-list" style="margin-bottom:28px;">
    <?php foreach ($members as $m): ?>
        <li class="flat-list-item">
            <div>
                <div style="font-weight:500;"><?= $view->e($m['display_name']) ?></div>
                <div class="form-hint"><?= $view->e($m['role_name']) ?> · Tham gia <?= $view->e($m['joined_at']) ?> UTC</div>
            </div>
        </li>
    <?php endforeach; ?>
</ul>

<?php if (!empty($canManageMembers) && $workspace['type'] === 'shared'): ?>
    <h2 class="section-heading">Mời thành viên mới</h2>
    <form method="POST" action="/workspaces/<?= $view->ea($workspace['public_id']) ?>/invitations" class="form-stack" style="margin-bottom:28px;">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

        <div class="form-group">
            <label class="form-label" for="invite_email">Email Google của người được mời</label>
            <input class="form-input" id="invite_email" name="email" type="email" required placeholder="banbe@example.com">
        </div>

        <div class="form-group">
            <label class="form-label" for="invite_role">Vai trò</label>
            <select class="form-select" id="invite_role" name="role">
                <option value="viewer">Người xem (Chỉ xem)</option>
                <option value="contributor">Cộng tác viên (Tạo & sửa dữ liệu của mình)</option>
                <option value="editor">Biên tập viên (Tạo, sửa, xóa dữ liệu)</option>
                <option value="manager">Quản lý (Quản lý thành viên giới hạn)</option>
            </select>
        </div>

        <div>
            <button type="submit" class="btn btn-primary">Gửi lời mời</button>
        </div>
    </form>

    <?php if ($pendingInvitations !== []): ?>
        <h2 class="section-heading">Lời mời đang chờ (<?= count($pendingInvitations) ?>)</h2>
        <ul class="flat-list">
            <?php foreach ($pendingInvitations as $inv): ?>
                <li class="flat-list-item">
                    <div>
                        <div style="font-weight:500;"><?= $view->e($inv['invitee_email']) ?> · <?= $view->e($inv['role_name']) ?></div>
                        <div class="form-hint">Hết hạn: <?= $view->e($inv['expires_at']) ?> UTC</div>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
<?php endif; ?>
