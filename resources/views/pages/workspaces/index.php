<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $workspacesList */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Không gian làm việc</h1>
        <p class="page-subtitle">Quản lý không gian cá nhân riêng tư và các không gian chia sẻ cùng gia đình, bạn bè</p>
    </div>
</div>

<h2 class="section-heading">Danh sách không gian (<?= count($workspacesList) ?>)</h2>
<ul class="flat-list" style="margin-bottom:28px;">
    <?php foreach ($workspacesList as $ws): ?>
        <li class="flat-list-item">
            <div class="flat-list-main">
                <span class="dot" style="background:<?= $view->ea($ws['color'] ?: '#2563EB') ?>;" aria-hidden="true"></span>
                <div>
                    <div style="font-weight:600;">
                        <?= $view->e($ws['name']) ?>
                        <span class="form-hint"> · <?= $ws['type'] === 'personal' ? 'Cá nhân' : 'Chia sẻ' ?> · <?= $view->e($ws['role_name']) ?></span>
                    </div>
                    <?php if (!empty($ws['description'])): ?>
                        <div class="form-hint"><?= $view->e($ws['description']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <div style="display:flex;gap:8px;flex-wrap:wrap;">
                <form method="POST" action="/workspaces/switch">
                    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                    <input type="hidden" name="workspace_key" value="<?= $view->ea($ws['public_id']) ?>">
                    <button type="submit" class="btn">Chuyển tới</button>
                </form>
                <?php if ($ws['type'] === 'shared'): ?>
                    <a class="btn" href="/workspaces/<?= $view->ea($ws['public_id']) ?>/members">Thành viên</a>
                    <?php if (in_array($ws['role_code'], ['owner', 'manager'], true)): ?>
                        <a class="btn" href="/workspaces/<?= $view->ea($ws['public_id']) ?>/settings">Cài đặt</a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </li>
    <?php endforeach; ?>
</ul>

<h2 class="section-heading">Tạo không gian chia sẻ mới</h2>
<form method="POST" action="/workspaces" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-group">
        <label class="form-label" for="ws_name">Tên không gian</label>
        <input class="form-input" id="ws_name" name="name" type="text" required minlength="2" maxlength="120" placeholder="Ví dụ: Gia đình, Nhóm du lịch cuối tuần...">
    </div>

    <div class="form-group">
        <label class="form-label" for="ws_desc">Mô tả ngắn</label>
        <input class="form-input" id="ws_desc" name="description" type="text" maxlength="500" placeholder="Mục đích sử dụng không gian này">
    </div>

    <div class="form-group">
        <label class="form-label" for="ws_color">Màu nhận diện</label>
        <select class="form-select" id="ws_color" name="color">
            <option value="#2563EB">Xanh dương</option>
            <option value="#16A34A">Xanh lá</option>
            <option value="#DB2777">Hồng</option>
            <option value="#D97706">Hổ phách</option>
            <option value="#475569">Xám đá</option>
        </select>
    </div>

    <div>
        <button type="submit" class="btn btn-primary">+ Tạo không gian</button>
    </div>
</form>
