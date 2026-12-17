<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $expenses */
/** @var array<int, array<string, mixed>> $balances */
/** @var array<string, string> $categories */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Chi phí chung</h1>
        <p class="page-subtitle">Ghi chép chi tiêu chính xác đến từng đồng và tự động tổng hợp hoàn trả</p>
    </div>
</div>

<?php if ($balances !== []): ?>
    <h2 class="section-heading">Tổng hợp số dư</h2>
    <ul class="flat-list" style="margin-bottom:24px;">
        <?php foreach ($balances as $b): ?>
            <?php $netVal = (float) $b['net']; ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:600;"><?= $view->e($b['display_name']) ?></div>
                    <div class="form-hint">Đã chi: <?= number_format((float) $b['paid'], 0, ',', '.') ?>₫ · Phần chia: <?= number_format((float) $b['owed'], 0, ',', '.') ?>₫</div>
                </div>
                <span style="font-weight:600;color:<?= $netVal >= 0 ? 'var(--status-success)' : 'var(--status-danger)' ?>;">
                    <?= $netVal >= 0 ? '+' : '' ?><?= number_format($netVal, 0, ',', '.') ?>₫
                </span>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>

<h2 class="section-heading">Danh sách khoản chi</h2>
<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($expenses === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có khoản chi nào.</span></li>
    <?php else: ?>
        <?php foreach ($expenses as $e): ?>
            <li class="flat-list-item">
                <div>
                    <div style="font-weight:500;"><?= $view->e($e['title']) ?></div>
                    <div class="form-hint"><?= $view->e($categories[$e['category'] ?? 'other'] ?? '') ?> · Người trả: <?= $view->e($e['paid_by_name']) ?></div>
                </div>
                <span style="font-weight:600;"><?= number_format((float) $e['amount'], 0, ',', '.') ?>₫</span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Ghi nhận khoản chi mới</h2>
<form method="POST" action="/expenses" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="exp_title">Tên khoản chi *</label>
            <input class="form-input" id="exp_title" name="title" type="text" required maxlength="180">
        </div>
        <div class="form-group">
            <label class="form-label" for="exp_amount">Số tiền (VND) *</label>
            <input class="form-input" id="exp_amount" name="amount" type="number" min="1" step="1" required>
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="exp_cat">Danh mục</label>
        <select class="form-select" id="exp_cat" name="category">
            <?php foreach ($categories as $code => $label): ?>
                <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu khoản chi</button></div>
</form>
