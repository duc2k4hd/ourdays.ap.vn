<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $gifts */
/** @var list<array<string, mixed>> $members */
/** @var array<string, string> $statuses */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Ý tưởng quà tặng</h1>
        <p class="page-subtitle">Ghi lại ý tưởng quà cho người thân; có thể ẩn khỏi người nhận trong không gian chung</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($gifts === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có ý tưởng quà tặng nào.</span></li>
    <?php else: ?>
        <?php foreach ($gifts as $g): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($g['gift_name']) ?></div>
                    <div class="form-hint">
                        Người nhận: <?= $view->e($g['recipient_name']) ?>
                        <?php if (!empty($g['occasion'])): ?> · Dịp: <?= $view->e($g['occasion']) ?><?php endif; ?>
                        · <?= $view->e($statuses[$g['status'] ?? 'idea'] ?? '') ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm ý tưởng quà tặng</h2>
<form method="POST" action="/gifts" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="gift_name">Tên món quà *</label>
            <input class="form-input" id="gift_name" name="gift_name" type="text" required maxlength="180">
        </div>
        <div class="form-group">
            <label class="form-label" for="recipient_name">Người nhận *</label>
            <input class="form-input" id="recipient_name" name="recipient_name" type="text" required maxlength="150">
        </div>
    </div>
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="occasion">Dịp tặng</label>
            <input class="form-input" id="occasion" name="occasion" type="text" maxlength="120" placeholder="Sinh nhật, Kỷ niệm...">
        </div>
        <div class="form-group">
            <label class="form-label" for="hidden_from_user_id">Ẩn khỏi thành viên (nếu là người nhận)</label>
            <select class="form-select" id="hidden_from_user_id" name="hidden_from_user_id">
                <option value="">Không ẩn</option>
                <?php foreach ($members as $m): ?>
                    <option value="<?= (int) $m['user_id'] ?>"><?= $view->e($m['display_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu ý tưởng</button></div>
</form>
