<?php
/** @var App\Core\View $view */
/** @var list<array{date: string, type: string, title: string}> $entries */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Dòng thời gian (Life Timeline)</h1>
        <p class="page-subtitle">Tổng hợp kỷ niệm, cột mốc cuộc sống và các chuyến đi theo thời gian</p>
    </div>
</div>
<ul class="flat-list">
    <?php if ($entries === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có sự kiện nào trên dòng thời gian.</span></li>
    <?php else: ?>
        <?php foreach ($entries as $e): ?>
            <li class="flat-list-item">
                <div><strong><?= $view->e($e['title']) ?></strong> <span class="form-hint">· <?= $view->e($e['type']) ?></span></div>
                <span class="form-hint"><?= $view->e($e['date']) ?></span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
