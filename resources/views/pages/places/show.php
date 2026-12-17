<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $place */
/** @var list<array<string, mixed>> $visits */
/** @var list<array<string, mixed>> $mediaList */
/** @var array<string, string> $visitStatuses */
/** @var array<string, string> $businessStatuses */
/** @var array<string, string> $priceRanges */
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($place['name']) ?></h1>
        <p class="page-subtitle">
            <?= $view->e($place['category_name'] ?? 'Chưa phân loại') ?>
            · <?= $view->e($visitStatuses[$place['visit_status'] ?? ''] ?? '') ?>
            · <?= $view->e($businessStatuses[$place['business_status'] ?? 'open'] ?? '') ?>
        </p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <?php if (!empty($directionsUrl)): ?>
            <a class="btn" href="<?= $view->eu($directionsUrl) ?>" target="_blank" rel="noopener noreferrer">Chỉ đường</a>
        <?php endif; ?>
        <?php if (!empty($canUpdate)): ?>
            <a class="btn" href="/places/<?= $view->ea($place['public_id']) ?>/edit">Chỉnh sửa</a>
        <?php endif; ?>
        <?php if (!empty($canDelete)): ?>
            <form method="POST" action="/places/<?= $view->ea($place['public_id']) ?>/delete">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <button type="submit" class="btn btn-danger">Xóa</button>
            </form>
        <?php endif; ?>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:24px;">
    <?php if (!empty($place['address_detail']) || !empty($place['province_name'])): ?>
        <li class="flat-list-item">
            <span class="form-hint">Địa chỉ</span>
            <span><?= $view->e(implode(', ', array_filter([$place['address_detail'] ?? null, $place['area_name'] ?? null, $place['province_name'] ?? null]))) ?></span>
        </li>
    <?php endif; ?>
    <li class="flat-list-item">
        <span class="form-hint">Số lần đã ghé</span>
        <span><?= (int) ($place['visit_count'] ?? 0) ?> lần<?= !empty($place['last_visited_at']) ? ' (gần nhất: ' . $view->e($place['last_visited_at']) . ')' : '' ?></span>
    </li>
    <?php if (!empty($place['price_range'])): ?>
        <li class="flat-list-item">
            <span class="form-hint">Khoảng giá</span>
            <span><?= $view->e($priceRanges[$place['price_range']] ?? $place['price_range']) ?></span>
        </li>
    <?php endif; ?>
    <?php if (!empty($place['personal_rating'])): ?>
        <li class="flat-list-item">
            <span class="form-hint">Đánh giá cá nhân</span>
            <span><?= (int) $place['personal_rating'] ?> / 5 sao</span>
        </li>
    <?php endif; ?>
</ul>

<?php if (!empty($place['short_description']) || !empty($place['detailed_notes'])): ?>
    <section style="margin-bottom:28px;max-width:760px;">
        <h2 class="section-heading">Ghi chú</h2>
        <?php if (!empty($place['short_description'])): ?>
            <p style="margin:0 0 8px;font-weight:500;"><?= $view->e($place['short_description']) ?></p>
        <?php endif; ?>
        <?php if (!empty($place['detailed_notes'])): ?>
            <p style="margin:0;white-space:pre-line;color:var(--text-secondary);"><?= $view->e($place['detailed_notes']) ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section style="margin-bottom:28px;">
    <h2 class="section-heading">Ảnh & Video riêng tư (<?= count($mediaList) ?>)</h2>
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
                       data-lightbox-group="place-gallery"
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
                            <input type="hidden" name="redirect_to" value="/places/<?= $view->ea($place['public_id']) ?>">
                            <button type="submit" class="media-del-btn" title="Xóa vĩnh viễn khỏi máy chủ" aria-label="Xóa ảnh/video">✕</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!empty($canUpdate)): ?>
        <form method="POST" action="/places/<?= $view->ea($place['public_id']) ?>/photos" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <input type="file" name="media[]" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime" required>
            <button type="submit" class="btn">Tải nhiều ảnh / video</button>
        </form>
        <div class="form-hint" style="margin-top:6px;">Có thể chọn nhiều ảnh (JPG/PNG/WebP ≤ 10MB) và video (MP4/WebM/MOV ≤ 50MB) cùng lúc.</div>
    <?php endif; ?>
</section>

<section>
    <h2 class="section-heading">Lịch sử ghé thăm (<?= count($visits) ?>)</h2>
    <?php if ($visits !== []): ?>
        <ul class="flat-list" style="margin-bottom:20px;">
            <?php foreach ($visits as $v): ?>
                <li class="flat-list-item">
                    <div>
                        <div style="font-weight:500;">
                            Ngày <?= $view->e($v['visited_date']) ?>
                            <?php if (!empty($v['rating'])): ?> · <?= (int) $v['rating'] ?>/5 sao<?php endif; ?>
                            <?php if (!empty($v['companions_text'])): ?> · Cùng: <?= $view->e($v['companions_text']) ?><?php endif; ?>
                        </div>
                        <?php if (!empty($v['review'])): ?>
                            <div class="form-hint"><?= $view->e($v['review']) ?></div>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if (!empty($canUpdate)): ?>
        <form method="POST" action="/places/<?= $view->ea($place['public_id']) ?>/visits" class="form-stack">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="visited_date">Ngày đi *</label>
                    <input class="form-input" id="visited_date" name="visited_date" type="date" required value="<?= date('Y-m-d') ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="rating">Đánh giá lần ghé</label>
                    <select class="form-select" id="rating" name="rating">
                        <option value="">Không đánh giá</option>
                        <option value="5">5 sao</option>
                        <option value="4">4 sao</option>
                        <option value="3">3 sao</option>
                        <option value="2">2 sao</option>
                        <option value="1">1 sao</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label" for="companions_text">Đi cùng ai</label>
                <input class="form-input" id="companions_text" name="companions_text" type="text" placeholder="Gia đình, bạn thân...">
            </div>
            <div class="form-group">
                <label class="form-label" for="review">Nhận xét</label>
                <input class="form-input" id="review" name="review" type="text" placeholder="Không gian, đồ uống, trải nghiệm...">
            </div>
            <div>
                <button type="submit" class="btn btn-primary">+ Ghi nhận lần ghé</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php if (!empty($canShare)): ?>
    <?php
    $shareResourcePublicId = (string) $place['public_id'];
    $shareVisibility = (string) ($place['visibility'] ?? 'workspace');
    $shareRedirectTo = '/places/' . $place['public_id'];
    require dirname(__DIR__, 2) . '/partials/share_panel.php';
    ?>
<?php endif; ?>
