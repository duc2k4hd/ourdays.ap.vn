<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $items */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Thông báo</h1>
        <p class="page-subtitle">Nhắc nhở sinh nhật, ngày kỷ niệm và hoạt động trong không gian</p>
    </div>
    <form method="POST" action="/notifications/read-all">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <button type="submit" class="btn">Đánh dấu đã đọc tất cả</button>
    </form>
</div>

<ul class="flat-list">
    <?php if ($items === []): ?>
        <li class="flat-list-item"><span class="form-hint">Bạn chưa có thông báo nào.</span></li>
    <?php else: ?>
        <?php foreach ($items as $n): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:<?= empty($n['is_read']) ? '600' : '400' ?>;"><?= $view->e($n['title']) ?></div>
                    <div class="form-hint"><?= $view->e($n['created_at']) ?> UTC</div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
