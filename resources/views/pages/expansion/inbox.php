<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $items */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Lưu nhanh (Inbox)</h1>
        <p class="page-subtitle">Ghi nhanh ý tưởng, địa điểm, link trong vài giây rồi phân loại sau</p>
    </div>
</div>

<form method="POST" action="/inbox" class="form-stack" style="margin-bottom:28px;">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="inbox_content">Nội dung lưu nhanh *</label>
        <input class="form-input" id="inbox_content" name="content" type="text" required maxlength="500" placeholder="Ví dụ: Quán bún cá cay Lê Lợi, Mua vé tàu Cát Bà...">
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu vào Inbox</button></div>
</form>

<ul class="flat-list">
    <?php if ($items === []): ?>
        <li class="flat-list-item"><span class="form-hint">Inbox đang trống.</span></li>
    <?php else: ?>
        <?php foreach ($items as $it): ?>
            <li class="flat-list-item" style="flex-wrap:wrap;">
                <span style="font-weight:500;"><?= $view->e($it['content']) ?></span>
                <div style="display:flex;gap:6px;flex-wrap:wrap;">
                    <?php foreach (['place' => '→ Địa điểm', 'task' => '→ Công việc', 'note' => '→ Ghi chú', 'plan' => '→ Kế hoạch'] as $t => $lbl): ?>
                        <form method="POST" action="/inbox/<?= $view->ea($it['public_id']) ?>/convert">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <input type="hidden" name="target_type" value="<?= $view->ea($t) ?>">
                            <button type="submit" class="btn"><?= $view->e($lbl) ?></button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
