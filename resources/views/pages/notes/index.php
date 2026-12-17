<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $notes */
use App\Support\SafeRichHtml;
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Ghi chú</h1>
        <p class="page-subtitle">Trình soạn thảo trực quan, chèn ảnh trực tiếp, tự động lưu lịch sử phiên bản</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($notes === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có ghi chú nào.</span></li>
    <?php else: ?>
        <?php foreach ($notes as $n): ?>
            <?php
            $rendered = SafeRichHtml::sanitize((string) ($n['content_markdown'] ?? ''));
            $plainPreview = trim(preg_replace('/\s+/', ' ', strip_tags($rendered)) ?? '');
            $hasImg = str_contains($rendered, '<img ');
            ?>
            <li class="flat-list-item" style="align-items:center;">
                <a href="/notes/<?= $view->ea($n['public_id']) ?>" class="flat-list-main" style="color:inherit;flex:1;min-width:0;">
                    <div style="min-width:0;flex:1;">
                        <div style="font-weight:600;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                            <span><?= $view->e($n['title']) ?></span>
                            <span class="form-hint">· v<?= (int) $n['version'] ?></span>
                            <?php if ($hasImg): ?><span class="pill pill-cat" style="font-size:11px;padding:2px 7px;">🖼 Có ảnh</span><?php endif; ?>
                        </div>
                        <?php if ($plainPreview !== ''): ?>
                            <div class="form-hint" style="white-space:nowrap;overflow:hidden;text-overflow:ellipsis;margin-top:2px;">
                                <?= $view->e(mb_substr($plainPreview, 0, 140, 'UTF-8')) ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </a>
                <a class="btn" href="/notes/<?= $view->ea($n['public_id']) ?>" style="padding:5px 12px;font-size:12px;min-height:34px;flex-shrink:0;">Mở / Sửa</a>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Tạo ghi chú mới</h2>
<form method="POST" action="/notes" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <div class="form-group">
        <label class="form-label" for="note_title">Tiêu đề *</label>
        <input class="form-input" id="note_title" name="title" type="text" required maxlength="180" placeholder="Ví dụ: Danh sách đồ cần mang, Công thức món ăn...">
    </div>
    <div class="form-group">
        <label class="form-label" for="note_rich_input">Nội dung</label>
        <div class="rte-shell" data-rich-editor>
            <textarea id="note_rich_input" name="content_markdown" data-rich-input placeholder="Bắt đầu viết ghi chú... Bạn có thể in đậm, tạo danh sách, dán ảnh Ctrl+V hoặc bấm 'Chèn ảnh'."></textarea>
        </div>
    </div>
    <div><button type="submit" class="btn btn-primary">+ Lưu ghi chú</button></div>
</form>

<script type="module" src="<?= $view->asset('/assets/js/rich-editor.js') ?>"></script>
