<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $places */
/** @var array<string, mixed> $filters */
/** @var array<string, mixed> $pagination */
/** @var list<array<string, mixed>> $categories */
/** @var list<array<string, mixed>> $provinces */
/** @var array<string, string> $visitStatuses */
/** @var string $viewMode */
$hasActiveFilters = !empty($filters['q']) || !empty($filters['province_id']) || !empty($filters['category_id'])
    || !empty($filters['visit_status']) || !empty($filters['favorite_only']) || !empty($filters['never_visited']);

$palette = ['#9CAEA9', '#94A3B8', '#A5B8C0', '#B8ADA1', '#C8B4A0', '#9FB3C8'];

$mapPlacesData = array_values(array_map(static function (array $p): array {
    $locParts = array_values(array_filter([$p['address_detail'] ?? null, $p['area_name'] ?? null, $p['province_name'] ?? null]));
    return [
        'id' => $p['public_id'],
        'name' => $p['name'],
        'area' => $locParts !== [] ? implode(', ', $locParts) : ($p['workspace_name'] ?? ''),
        'category' => $p['category_name'] ?? '',
        'thumb' => !empty($p['cover_media_public_id']) ? '/media/' . $p['cover_media_public_id'] . '?size=thumb' : null,
        'lat' => $p['latitude'] !== null ? (float) $p['latitude'] : null,
        'lng' => $p['longitude'] !== null ? (float) $p['longitude'] : null,
    ];
}, $places));
?>

<div class="places-header">
    <div>
        <h1 class="page-title">Địa điểm</h1>
        <p class="page-subtitle"><?= (int) ($pagination['total'] ?? count($places)) ?> địa điểm đã lưu trong phạm vi truy cập của bạn</p>
    </div>

    <div class="places-header-actions">
        <!-- Mobile Segmented Control: Danh sách | Bản đồ -->
        <div class="segmented-control" role="tablist" aria-label="Chế độ xem địa điểm">
            <button type="button" class="segmented-btn is-active" data-places-mode="list" role="tab" aria-selected="true">Danh sách</button>
            <button type="button" class="segmented-btn" data-places-mode="map" role="tab" aria-selected="false">Bản đồ</button>
        </div>

        <?php if (!empty($canCreate)): ?>
            <a href="/places/create" class="btn btn-primary">+ Thêm mới</a>
        <?php endif; ?>
    </div>
</div>

<!-- Thanh tìm kiếm & Filter Chips -->
<form method="GET" action="/places" class="places-toolbar" id="placesFilterForm">
    <input type="hidden" name="view" value="<?= $view->ea($viewMode) ?>">

    <div class="places-search-bar">
        <svg class="places-search-icon" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
        <input class="places-search-field" type="search" name="q" value="<?= $view->ea($filters['q'] ?? '') ?>" placeholder="Tìm kiếm địa điểm, khu vực, ghi chú...">
        <?php if (!empty($filters['q'])): ?>
            <a href="/places?view=<?= $view->ea($viewMode) ?>" class="places-search-clear" aria-label="Xóa từ khóa">×</a>
        <?php endif; ?>
        <button type="submit" class="btn btn-sm">Tìm</button>
    </div>

    <div class="filter-chips-row">
        <a href="/places?view=<?= $view->ea($viewMode) ?>" class="filter-chip<?= !$hasActiveFilters ? ' is-active' : '' ?>">Tất cả</a>

        <select name="province_id" class="filter-chip-select" aria-label="Lọc theo tỉnh thành">
            <option value="">Tỉnh / Thành phố</option>
            <?php foreach ($provinces as $prov): ?>
                <option value="<?= (int) $prov['id'] ?>"<?= (string) ($filters['province_id'] ?? '') === (string) $prov['id'] ? ' selected' : '' ?>>
                    <?= $view->e($prov['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="category_id" class="filter-chip-select" aria-label="Lọc theo danh mục">
            <option value="">Danh mục</option>
            <?php foreach ($categories as $cat): ?>
                <option value="<?= (int) $cat['id'] ?>"<?= (string) ($filters['category_id'] ?? '') === (string) $cat['id'] ? ' selected' : '' ?>>
                    <?= $cat['parent_id'] !== null ? '↳ ' : '' ?><?= $view->e($cat['name']) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="visit_status" class="filter-chip-select" aria-label="Lọc theo trạng thái">
            <option value="">Trạng thái</option>
            <?php foreach ($visitStatuses as $code => $label): ?>
                <option value="<?= $view->ea($code) ?>"<?= (string) ($filters['visit_status'] ?? '') === $code ? ' selected' : '' ?>>
                    <?= $view->e($label) ?>
                </option>
            <?php endforeach; ?>
        </select>

        <select name="sort" class="filter-chip-select" aria-label="Sắp xếp">
            <option value="updated_desc"<?= ($filters['sort'] ?? '') === 'updated_desc' ? ' selected' : '' ?>>Mới cập nhật</option>
            <option value="name_asc"<?= ($filters['sort'] ?? '') === 'name_asc' ? ' selected' : '' ?>>Tên A-Z</option>
            <option value="rating_desc"<?= ($filters['sort'] ?? '') === 'rating_desc' ? ' selected' : '' ?>>Đánh giá cao</option>
            <option value="last_visited_desc"<?= ($filters['sort'] ?? '') === 'last_visited_desc' ? ' selected' : '' ?>>Ghé gần nhất</option>
        </select>

        <a href="/places?<?= $view->ea(http_build_query(array_merge($filters, ['favorite_only' => empty($filters['favorite_only']) ? '1' : '', 'view' => $viewMode]))) ?>" class="filter-chip<?= !empty($filters['favorite_only']) ? ' is-active' : '' ?>">♡ Yêu thích</a>

        <?php if ($hasActiveFilters): ?>
            <a href="/places?view=<?= $view->ea($viewMode) ?>" class="filter-chip">Đặt lại</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($places === []): ?>
    <div class="bento-card empty-state" style="margin-top:16px;">
        <p class="empty-state-title">Chưa có địa điểm nào phù hợp</p>
        <p class="page-subtitle">Lưu lại quán cà phê, nhà hàng hoặc điểm du lịch bạn muốn ghé thăm.</p>
        <?php if (!empty($canCreate)): ?>
            <p style="margin-top:16px;"><a href="/places/create" class="btn btn-primary">+ Thêm địa điểm đầu tiên</a></p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="places-split" id="placesSplitView" data-mode="list">
        <!-- Cột Bản đồ tương tác thật (OpenStreetMap Slippy Tiles + Popup đồng bộ) -->
        <aside class="places-map-col" aria-label="Bản đồ địa điểm">
            <div id="placesMapPanel" class="osm-map-wrap" data-places="<?= $view->ea($view->ej($mapPlacesData)) ?>">
                <div id="osmTileLayer" class="osm-tile-layer"></div>
                <div id="osmMarkerLayer" class="osm-marker-layer"></div>

                <div class="osm-controls">
                    <button type="button" id="osmZoomIn" class="osm-ctrl-btn" aria-label="Phóng to">+</button>
                    <button type="button" id="osmZoomOut" class="osm-ctrl-btn" aria-label="Thu nhỏ">−</button>
                    <button type="button" id="osmFitAll" class="osm-ctrl-btn" aria-label="Căn giữa tất cả điểm" title="Căn giữa">◎</button>
                </div>

                <div id="osmPopupCard" class="osm-popup-card" hidden></div>

                <div class="osm-attribution">
                    © <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">OpenStreetMap</a>
                </div>
            </div>
        </aside>

        <!-- Cột Danh sách địa điểm tinh gọn & sắc nét -->
        <div class="places-list-col">
            <div class="places-list-surface">
                <ul class="places-list">
                    <?php foreach ($places as $idx => $p): ?>
                        <?php
                        $bgColor = $palette[$idx % count($palette)];
                        $locParts = array_values(array_filter([$p['area_name'] ?? null, $p['province_name'] ?? null]));
                        $locText = $locParts !== [] ? implode(', ', $locParts) : ($p['address_detail'] ?? 'Chưa cập nhật khu vực');
                        $statusLabel = $visitStatuses[$p['visit_status'] ?? ''] ?? '';
                        $hasCoords = $p['latitude'] !== null && $p['longitude'] !== null;
                        $mapsUrl = !empty($p['google_maps_url'])
                            ? (string) $p['google_maps_url']
                            : ($hasCoords ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($p['latitude'] . ',' . $p['longitude']) : '');
                        ?>
                        <li class="place-card-row" data-place-id="<?= $view->ea($p['public_id']) ?>" data-lat="<?= $view->ea($p['latitude'] ?? '') ?>" data-lng="<?= $view->ea($p['longitude'] ?? '') ?>">
                            <a href="/places/<?= $view->ea($p['public_id']) ?>" class="place-row-link">
                                <span class="place-thumb place-thumb-lg" style="background:<?= $view->ea($bgColor) ?>;">
                                    <?php if (!empty($p['cover_media_public_id'])): ?>
                                        <img src="/media/<?= $view->ea($p['cover_media_public_id']) ?>?size=thumb" alt="<?= $view->ea($p['name']) ?>" loading="lazy">
                                    <?php else: ?>
                                        <svg class="place-thumb-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <?php endif; ?>
                                </span>
                                <span class="place-info">
                                    <span class="place-name"><?= $view->e($p['name']) ?></span>
                                    <span class="place-meta"><?= $view->e($locText) ?></span>
                                    <span class="place-pills">
                                        <?php if (!empty($p['category_name'])): ?>
                                            <span class="pill pill-cat"><?= $view->e($p['category_name']) ?></span>
                                        <?php endif; ?>
                                        <?php if ($statusLabel !== ''): ?>
                                            <span class="pill pill-status"><?= $view->e($statusLabel) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </span>
                            </a>

                            <div class="place-row-actions">
                                <?php if ($mapsUrl !== ''): ?>
                                    <a href="<?= $view->eu($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="place-action-icon" title="Chỉ đường" aria-label="Mở bản đồ chỉ đường">
                                        <svg class="nav-icon" viewBox="0 0 24 24"><polygon points="3 11 22 2 13 21 11 13 3 11"/></svg>
                                    </a>
                                <?php endif; ?>
                                <button type="button"
                                        class="heart-btn<?= !empty($p['is_favorite']) ? ' is-fav' : '' ?>"
                                        data-fav-place="<?= $view->ea($p['public_id']) ?>"
                                        aria-label="Đánh dấu yêu thích"
                                        aria-pressed="<?= !empty($p['is_favorite']) ? 'true' : 'false' ?>">
                                    <?= !empty($p['is_favorite']) ? '♥' : '♡' ?>
                                </button>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <?php if (($pagination['total_pages'] ?? 1) > 1): ?>
                <nav class="pagination-row" aria-label="Phân trang">
                    <?php for ($pg = 1; $pg <= (int) $pagination['total_pages']; $pg++): ?>
                        <a class="btn<?= $pg === (int) $pagination['page'] ? ' btn-primary' : '' ?>"
                           href="/places?<?= $view->ea(http_build_query(array_merge($filters, ['page' => $pg, 'view' => $viewMode]))) ?>">
                            <?= $pg ?>
                        </a>
                    <?php endfor; ?>
                </nav>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<script type="module" src="<?= $view->asset('/assets/js/places.js') ?>"></script>
