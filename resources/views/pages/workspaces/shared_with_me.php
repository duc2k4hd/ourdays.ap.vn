<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $sharedResources */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Được chia sẻ với tôi</h1>
        <p class="page-subtitle">Các tài nguyên riêng lẻ được người khác chia sẻ trực tiếp cho bạn</p>
    </div>
</div>

<?php if ($sharedResources === []): ?>
    <p class="page-subtitle">Chưa có tài nguyên riêng lẻ nào được chia sẻ trực tiếp với bạn.</p>
<?php else: ?>
    <ul class="flat-list">
        <?php foreach ($sharedResources as $item): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:500;"><?= $view->e($item['title_snapshot'] ?: $item['resource_type']) ?></div>
                    <div class="form-hint">
                        Loại: <?= $view->e($item['resource_type']) ?> · Chủ sở hữu: <?= $view->e($item['owner_name']) ?> · Không gian: <?= $view->e($item['workspace_name']) ?>
                    </div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
