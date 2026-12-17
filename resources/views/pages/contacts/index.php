<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $contacts */
/** @var array<string, string> $groups */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Mọi người</h1>
        <p class="page-subtitle">Danh bạ cá nhân và các mối quan hệ riêng tư của bạn</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($contacts === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có liên hệ nào.</span></li>
    <?php else: ?>
        <?php foreach ($contacts as $c): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;">
                        <?= $view->e($c['full_name']) ?>
                        <?php if (!empty($c['nickname'])): ?><span class="form-hint"> (<?= $view->e($c['nickname']) ?>)</span><?php endif; ?>
                    </div>
                    <div class="form-hint">
                        <?= $view->e($groups[$c['relationship_group'] ?? 'friend'] ?? 'Bạn bè') ?>
                        <?php if (!empty($c['phone'])): ?> · <?= $view->e($c['phone']) ?><?php endif; ?>
                        <?php if (!empty($c['hobbies'])): ?> · Sở thích: <?= $view->e($c['hobbies']) ?><?php endif; ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm liên hệ mới</h2>
<form method="POST" action="/contacts" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="full_name">Họ tên *</label>
            <input class="form-input" id="full_name" name="full_name" type="text" required maxlength="150">
        </div>
        <div class="form-group">
            <label class="form-label" for="nickname">Tên thường gọi</label>
            <input class="form-input" id="nickname" name="nickname" type="text" maxlength="80">
        </div>
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="relationship_group">Nhóm quan hệ</label>
            <select class="form-select" id="relationship_group" name="relationship_group">
                <?php foreach ($groups as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="phone">Số điện thoại (tùy chọn)</label>
            <input class="form-input" id="phone" name="phone" type="text" maxlength="40">
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="hobbies">Sở thích / Ghi chú quà tặng</label>
        <input class="form-input" id="hobbies" name="hobbies" type="text" maxlength="255">
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu liên hệ</button></div>
</form>
