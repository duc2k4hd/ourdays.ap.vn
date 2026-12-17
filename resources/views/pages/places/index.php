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
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Địa điểm</h1>
        <p class="page-subtitle">Quản lý những nơi bạn muốn đến hoặc đã từng ghé</p>
    </div>
    <?php if (!empty($canCreate)): ?>
        <a href="/places/create" class="btn btn-primary">+ Thêm mới</a>
    <?php endif; ?>
</div>

<!-- Thanh tìm kiếm & Filter Chips theo wireframe -->
<form method="GET" action="/places" class="places-toolbar" id="placesFilterForm">
    <input type="hidden" name="view" value="<?= $view->ea($viewMode) ?>">

    <div class="places-search-row">
        <input class="form-input places-search-input" type="search" name="q" value="<?= $view->ea($filters['q'] ?? '') ?>" placeholder="Tìm kiếm địa điểm, địa chỉ...">
        <button type="submit" class="btn">Tìm</button>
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

<div class="places-divider"></div>

<?php if ($places === []): ?>
    <div class="empty-state">
        <p class="empty-state-title">Chưa có địa điểm nào phù hợp</p>
        <p class="page-subtitle">Lưu lại quán cà phê, nhà hàng hoặc điểm du lịch bạn muốn ghé thăm.</p>
        <?php if (!empty($canCreate)): ?>
            <p style="margin-top:16px;"><a href="/places/create" class="btn btn-primary">+ Thêm địa điểm đầu tiên</a></p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="places-split">
        <!-- Cột trái: Danh sách gọn phẳng theo wireframe -->
        <div class="places-list-col">
            <ul class="places-list">
                <?php foreach ($places as $idx => $p): ?>
                    <?php
                    $bgColor = $palette[$idx % count($palette)];
                    $locParts = array_values(array_filter([$p['area_name'] ?? null, $p['province_name'] ?? null]));
                    $locText = $locParts !== [] ? implode(', ', $locParts) : ($p['address_detail'] ?? 'Chưa cập nhật khu vực');
                    $statusLabel = $visitStatuses[$p['visit_status'] ?? ''] ?? '';
                    ?>
                    <li class="place-row" data-place-id="<?= $view->ea($p['public_id']) ?>" data-lat="<?= $view->ea($p['latitude'] ?? '') ?>" data-lng="<?= $view->ea($p['longitude'] ?? '') ?>">
                        <a href="/places/<?= $view->ea($p['public_id']) ?>" class="place-row-link">
                            <span class="place-thumb" style="background:<?= $view->ea($bgColor) ?>;">
                                <?php if (!empty($p['cover_media_public_id'])): ?>
                                    <img src="/media/<?= $view->ea($p['cover_media_public_id']) ?>?size=thumb" alt="<?= $view->ea($p['name']) ?>" loading="lazy">
                                <?php endif; ?>
                            </span>
                            <span class="place-info">
                                <span class="place-name"><?= $view->e($p['name']) ?></span>
                                <span class="place-meta">
                                    <?= $view->e($locText) ?>
                                    <?php if (!empty($p['category_name'])): ?> · <?= $view->e($p['category_name']) ?><?php endif; ?>
                                    <?php if ($statusLabel !== ''): ?> · <?= $view->e($statusLabel) ?><?php endif; ?>
                                </span>
                            </span>
                        </a>
                        <button type="button"
                                class="heart-btn<?= !empty($p['is_favorite']) ? ' is-fav' : '' ?>"
                                data-fav-place="<?= $view->ea($p['public_id']) ?>"
                                aria-label="Đánh dấu yêu thích"
                                aria-pressed="<?= !empty($p['is_favorite']) ? 'true' : 'false' ?>">
                            <?= !empty($p['is_favorite']) ? '♥' : '♡' ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>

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

        <!-- Cột phải Desktop: Bản đồ tương tác (đồng bộ marker với danh sách) -->
        <aside class="places-map-col" aria-label="Bản đồ địa điểm">
            <div id="placesMapPanel" class="places-map-panel" data-places="<?= $view->ea($view->ej(array_values(array_map(static fn (array $p): array => [
                'id' => $p['public_id'],
                'name' => $p['name'],
                'area' => $p['area_name'] ?? $p['province_name'] ?? '',
                'lat' => $p['latitude'] !== null ? (float) $p['latitude'] : null,
                'lng' => $p['longitude'] !== null ? (float) $p['longitude'] : null,
            ], $places)))) ?>">
                <div class="places-map-placeholder">
                    <p style="margin:0 0 6px;font-weight:600;">Bản đồ khu vực (<?= (int) $pagination['total'] ?> địa điểm)</p>
                    <p class="form-hint" style="margin:0;">Các địa điểm có tọa độ sẽ hiển thị vị trí tại đây.</p>
                    <div id="placesMarkersList" class="map-markers-summary"></div>
                </div>
            </div>
        </aside>
    </div>
<?php endif; ?>

<script type="module" src="/assets/js/places.js"></script>
