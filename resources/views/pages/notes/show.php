<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $note */
use App\Support\SafeRichHtml;

$cleanHtml = SafeRichHtml::sanitize((string) ($note['content_markdown'] ?? ''));
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($note['title']) ?></h1>
        <p class="page-subtitle">
            Phiên bản v<?= (int) $note['version'] ?>
            · <?= $view->e($note['workspace_name'] ?? '') ?>
            <?php if (!empty($note['updated_at'])): ?> · Cập nhật: <?= $view->e($note['updated_at']) ?><?php endif; ?>
        </p>
    </div>
    <a class="btn" href="/notes">Quay lại</a>
</div>

<section class="pub-card" style="margin:0 0 24px;">
    <div class="note-rich-content">
        <?= $cleanHtml !== '' ? $cleanHtml : '<p class="form-hint">Ghi chú chưa có nội dung.</p>' ?>
    </div>
</section>

<?php if (!empty($canUpdate)): ?>
    <h2 class="section-heading">Chỉnh sửa ghi chú</h2>
    <form method="POST" action="/notes/<?= $view->ea($note['public_id']) ?>" class="form-stack">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <input type="hidden" name="version" value="<?= (int) $note['version'] ?>">

        <div class="form-group">
            <label class="form-label" for="edit_note_title">Tiêu đề *</label>
            <input class="form-input" id="edit_note_title" name="title" type="text" required maxlength="180" value="<?= $view->ea($note['title']) ?>">
        </div>

        <div class="form-group">
            <label class="form-label" for="edit_note_rich_input">Nội dung</label>
            <div class="rte-shell" data-rich-editor data-note-id="<?= $view->ea($note['public_id']) ?>">
                <textarea id="edit_note_rich_input" name="content_markdown" data-rich-input><?= $view->e($cleanHtml) ?></textarea>
            </div>
        </div>

        <div><button type="submit" class="btn btn-primary">Lưu thay đổi (v<?= ((int) $note['version']) + 1 ?>)</button></div>
    </form>
    <script type="module" src="<?= $view->asset('/assets/js/rich-editor.js') ?>"></script>
<?php endif; ?>
