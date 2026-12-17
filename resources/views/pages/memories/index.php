<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $memories */
/** @var list<array<string, mixed>> $onThisDay */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Nhật ký & Kỷ niệm</h1>
        <p class="page-subtitle">Lưu giữ khoảnh khắc cá nhân riêng tư mặc định và xem lại Ngày này năm xưa</p>
    </div>
</div>

<?php if ($onThisDay !== []): ?>
    <section class="summary-banner" style="margin-bottom:24px;">
        <p class="summary-banner-title">Ngày này năm xưa (On This Day)</p>
        <?php foreach ($onThisDay as $otd): ?>
            <p class="summary-banner-meta"><?= $view->e($otd['memory_date']) ?> — <?= $view->e($otd['title']) ?></p>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($memories === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có kỷ niệm nào.</span></li>
    <?php else: ?>
        <?php foreach ($memories as $m): ?>
            <li class="flat-list-item">
                <a href="/memories/<?= $view->ea($m['public_id']) ?>" class="flat-list-main" style="color:inherit;flex:1;">
                    <div>
                        <div style="font-weight:600;"><?= $view->e($m['title']) ?></div>
                        <div class="form-hint">
                            <?= $view->e($m['memory_date']) ?>
                            · <?= $m['visibility'] === 'private' ? 'Riêng tư' : 'Không gian chung' ?>
                            <?php if (!empty($m['location_text'])): ?> · <?= $view->e($m['location_text']) ?><?php endif; ?>
                        </div>
                    </div>
                </a>
                <a class="btn" href="/memories/<?= $view->ea($m['public_id']) ?>" style="padding:4px 10px;font-size:12px;">Xem / Chia sẻ</a>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Viết kỷ niệm mới</h2>
<form method="POST" action="/memories" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="mem_title">Tiêu đề *</label>
            <input class="form-input" id="mem_title" name="title" type="text" required maxlength="180">
        </div>
        <div class="form-group">
            <label class="form-label" for="mem_date">Ngày *</label>
            <input class="form-input" id="mem_date" name="memory_date" type="date" required value="<?= date('Y-m-d') ?>">
        </div>
    </div>
    <div class="form-group">
        <label class="form-label" for="mem_vis">Quyền riêng tư</label>
        <select class="form-select" id="mem_vis" name="visibility">
            <option value="private">Chỉ mình tôi (Riêng tư mặc định)</option>
            <option value="workspace">Thành viên trong không gian hiện tại</option>
        </select>
    </div>
    <div class="form-group">
        <label class="form-label" for="mem_content">Nội dung nhật ký</label>
        <textarea class="form-input" id="mem_content" name="content" rows="4" maxlength="10000"></textarea>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu kỷ niệm</button></div>
</form>
