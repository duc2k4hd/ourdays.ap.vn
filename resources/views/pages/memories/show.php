<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $memory */
/** @var list<array<string, mixed>> $mediaList */
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($memory['title']) ?></h1>
        <p class="page-subtitle">
            Ngày <?= $view->e($memory['memory_date']) ?>
            · <?= ($memory['visibility'] ?? 'private') === 'private' ? 'Riêng tư' : 'Không gian chung' ?>
            <?php if (!empty($memory['location_text'])): ?> · <?= $view->e($memory['location_text']) ?><?php endif; ?>
            <?php if (!empty($memory['mood'])): ?> · <?= $view->e($memory['mood']) ?><?php endif; ?>
        </p>
    </div>
    <a class="btn" href="/memories">Quay lại</a>
</div>

<?php if (!empty($memory['content'])): ?>
    <section style="margin-bottom:28px;max-width:760px;line-height:1.7;white-space:pre-line;">
        <?= $view->e($memory['content']) ?>
    </section>
<?php endif; ?>

<section style="margin-bottom:28px;">
    <h2 class="section-heading">Ảnh &amp; Video kỷ niệm (<?= count($mediaList) ?>)</h2>
    <?php if ($mediaList !== []): ?>
        <div class="media-grid" style="margin-bottom:16px;">
            <?php foreach ($mediaList as $m): ?>
                <?php
                $isVideo = str_starts_with((string) ($m['mime_type'] ?? ''), 'video/');
                $fullSrc = '/media/' . $m['public_id'];
                ?>
                <div class="media-card">
                    <button type="button"
                       class="media-tile"
                       data-media-kind="<?= $isVideo ? 'video' : 'image' ?>"
                       data-lightbox-group="memory-gallery"
                       data-lightbox-src="<?= $view->ea($fullSrc) ?>"
                       data-lightbox-thumb="<?= $view->ea($fullSrc) ?>?size=thumb"
                       data-lightbox-type="<?= $isVideo ? 'video' : 'image' ?>"
                       data-lightbox-mime="<?= $view->ea($m['mime_type'] ?? '') ?>"
                       data-lightbox-caption="<?= $view->ea($m['original_name'] ?? '') ?>">
                        <?php if ($isVideo): ?>
                            <video muted playsinline preload="metadata">
                                <source src="<?= $view->ea($fullSrc) ?>" type="<?= $view->ea($m['mime_type']) ?>">
                            </video>
                            <span class="media-video-badge">▶ Video</span>
                            <span class="media-play-center"><span class="media-play-circle">▶</span></span>
                        <?php else: ?>
                            <img src="<?= $view->ea($fullSrc) ?>?size=thumb" alt="<?= $view->ea($m['original_name']) ?>" loading="lazy">
                        <?php endif; ?>
                    </button>
                    <?php if (!empty($canUpdate)): ?>
                        <form method="POST" action="/media/<?= $view->ea($m['public_id']) ?>/delete" class="media-del-form">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <input type="hidden" name="redirect_to" value="/memories/<?= $view->ea($memory['public_id']) ?>">
                            <button type="submit" class="media-del-btn" title="Xóa vĩnh viễn khỏi máy chủ" aria-label="Xóa ảnh/video">✕</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($canUpdate)): ?>
        <form method="POST" action="/memories/<?= $view->ea($memory['public_id']) ?>/media" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <input type="file" name="media[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" required>
            <button type="submit" class="btn">Tải nhiều ảnh / video</button>
        </form>
    <?php endif; ?>
</section>

<?php if (!empty($canShare)): ?>
    <?php
    $shareResourcePublicId = (string) $memory['public_id'];
    $shareVisibility = (string) ($memory['visibility'] ?? 'private');
    $shareRedirectTo = '/memories/' . $memory['public_id'];
    require dirname(__DIR__, 2) . '/partials/share_panel.php';
    ?>
<?php endif; ?>
