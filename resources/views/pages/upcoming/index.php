<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $events */
/** @var list<array<string, mixed>> $birthdays */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Sắp tới (30 ngày)</h1>
        <p class="page-subtitle">Tổng hợp mọi sinh nhật, ngày kỷ niệm và sự kiện trong 30 ngày tới</p>
    </div>
</div>

<ul class="flat-list">
    <?php if ($events === []): ?>
        <li class="flat-list-item"><span class="form-hint">Không có sự kiện nào trong 30 ngày tới.</span></li>
    <?php else: ?>
        <?php foreach ($events as $ev): ?>
            <li class="flat-list-item">
                <div class="flat-list-main">
                    <span class="dot" style="background:<?= $view->ea($ev['color']) ?>;"></span>
                    <span><?= $view->e($ev['title']) ?></span>
                </div>
                <span class="form-hint"><?= $view->e($ev['date']) ?></span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
