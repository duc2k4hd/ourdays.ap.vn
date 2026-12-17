<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $items */
/** @var string $postUrl */
/** @var bool $hasDate */
/** @var bool $hasUrl */
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($pageTitle ?? '') ?></h1>
        <p class="page-subtitle"><?= $view->e($subtitle ?? '') ?></p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($items === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có mục nào.</span></li>
    <?php else: ?>
        <?php foreach ($items as $item): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($item['title']) ?></div>
                    <div class="form-hint">
                        <?php if (!empty($item['url'])): ?><a href="<?= $view->eu($item['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $view->e($item['url']) ?></a> · <?php endif; ?>
                        <?php if (!empty($item['milestone_date'])): ?><?= $view->e($item['milestone_date']) ?> · <?php endif; ?>
                        <?php if (!empty($item['event_date'])): ?><?= $view->e($item['event_date']) ?> · <?php endif; ?>
                        <?php if (!empty($item['target_date'])): ?>Hạn: <?= $view->e($item['target_date']) ?> · <?php endif; ?>
                        <?= $view->e($item['workspace_name'] ?? '') ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<form method="POST" action="<?= $view->ea($postUrl) ?>" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="exp_title">Tiêu đề *</label>
        <input class="form-input" id="exp_title" name="title" type="text" required maxlength="180">
    </div>
    <?php if ($hasDate): ?>
        <div class="form-group">
            <label class="form-label" for="exp_date">Ngày</label>
            <input class="form-input" id="exp_date" name="item_date" type="date" value="<?= date('Y-m-d') ?>">
        </div>
    <?php endif; ?>
    <?php if ($hasUrl): ?>
        <div class="form-group">
            <label class="form-label" for="exp_url">Đường dẫn (https://...) *</label>
            <input class="form-input" id="exp_url" name="url" type="url" required maxlength="500" placeholder="https://...">
        </div>
    <?php endif; ?>
    <div><button type="submit" class="btn btn-primary">+ Lưu mới</button></div>
</form>
