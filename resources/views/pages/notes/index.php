<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $notes */
use App\Support\SafeMarkdown;
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Ghi chú</h1>
        <p class="page-subtitle">Hỗ trợ Markdown an toàn, tự động lưu lịch sử phiên bản và chống ghi đè đồng thời</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($notes === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có ghi chú nào.</span></li>
    <?php else: ?>
        <?php foreach ($notes as $n): ?>
            <li class="flat-list-item" style="flex-direction:column;align-items:flex-start;">
                <div style="font-weight:600;"><?= $view->e($n['title']) ?> <span class="form-hint">· v<?= (int) $n['version'] ?></span></div>
                <div style="font-size:14px;color:var(--text-secondary);max-width:720px;">
                    <?= SafeMarkdown::toHtml((string) $n['content_markdown']) ?>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo ghi chú mới</h2>
<form method="POST" action="/notes" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="note_title">Tiêu đề *</label>
        <input class="form-input" id="note_title" name="title" type="text" required maxlength="180">
    </div>
    <div class="form-group">
        <label class="form-label" for="note_md">Nội dung (Markdown)</label>
        <textarea class="form-input" id="note_md" name="content_markdown" rows="5" maxlength="20000" placeholder="- [ ] Mục cần chuẩn bị&#10;**In đậm**, *in nghiêng*..."></textarea>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu ghi chú</button></div>
</form>
