<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $items */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Thùng rác</h1>
        <p class="page-subtitle">Khôi phục tài nguyên đã xóa mềm hoặc xóa vĩnh viễn (yêu cầu quyền Chủ sở hữu)</p>
    </div>
</div>

<ul class="flat-list">
    <?php if ($items === []): ?>
        <li class="flat-list-item"><span class="form-hint">Thùng rác đang trống.</span></li>
    <?php else: ?>
        <?php foreach ($items as $item): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($item['title_snapshot'] ?: $item['resource_type']) ?></div>
                    <div class="form-hint"><?= $view->e($item['resource_type']) ?> · <?= $view->e($item['workspace_name']) ?> · Xóa lúc <?= $view->e($item['deleted_at']) ?> UTC</div>
                </div>
                <div style="display:flex;gap:8px;">
                    <?php if (!empty($item['can_restore'])): ?>
                        <form method="POST" action="/trash/<?= $view->ea($item['public_id']) ?>/restore">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <button type="submit" class="btn">Khôi phục</button>
                        </form>
                    <?php endif; ?>
                    <?php if (!empty($item['can_force_delete'])): ?>
                        <form method="POST" action="/trash/<?= $view->ea($item['public_id']) ?>/force-delete">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <button type="submit" class="btn btn-danger">Xóa vĩnh viễn</button>
                        </form>
                    <?php endif; ?>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>
