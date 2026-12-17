<?php
/** @var App\Core\View $view */
/** @var string $q */
/** @var list<array<string, mixed>> $results */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Tìm kiếm toàn cục</h1>
        <p class="page-subtitle">Tìm nhanh địa điểm, kế hoạch, danh bạ, sinh nhật, ghi chú trong phạm vi quyền của bạn</p>
    </div>
</div>

<form method="GET" action="/search" class="places-search-row" style="margin-bottom:24px;">
    <input class="form-input places-search-input" type="search" name="q" value="<?= $view->ea($q) ?>" placeholder="Nhập từ khóa (có dấu hoặc không dấu)..." autofocus>
    <button type="submit" class="btn btn-primary">Tìm</button>
</form>

<?php if ($q !== ''): ?>
    <p class="form-hint" style="margin-bottom:12px;">Tìm thấy <?= count($results) ?> kết quả cho "<?= $view->e($q) ?>".</p>
    <ul class="flat-list">
        <?php if ($results === []): ?>
            <li class="flat-list-item"><span class="form-hint">Không có kết quả phù hợp.</span></li>
        <?php else: ?>
            <?php foreach ($results as $r): ?>
                <li class="flat-list-item">
                    <a href="<?= $view->eu($r['url']) ?>" style="font-weight:500;color:inherit;"><?= $view->e($r['title']) ?></a>
                    <span class="form-hint"><?= $view->e($r['type_label']) ?> · <?= $view->e($r['workspace_name']) ?></span>
                </li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>
<?php endif; ?>
