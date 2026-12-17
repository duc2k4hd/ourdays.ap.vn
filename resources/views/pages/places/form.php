<?php
/** @var App\Core\View $view */
/** @var array<string, mixed>|null $place */
/** @var list<array<string, mixed>> $categories */
/** @var list<array<string, mixed>> $provinces */
/** @var list<array<string, mixed>> $areas */
/** @var array<string, string> $visitStatuses */
/** @var array<string, string> $businessStatuses */
/** @var array<string, string> $priceRanges */
$isEdit = $place !== null;
$actionUrl = $isEdit ? '/places/' . $place['public_id'] : '/places';
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $isEdit ? 'Chỉnh sửa địa điểm' : 'Thêm địa điểm mới' ?></h1>
        <p class="page-subtitle">Chỉ cần nhập tên địa điểm để lưu nhanh; các thông tin khác có thể bổ sung sau.</p>
    </div>
    <a class="btn" href="<?= $isEdit ? '/places/' . $view->ea($place['public_id']) : '/places' ?>">Quay lại</a>
</div>

<form method="POST" action="<?= $view->ea($actionUrl) ?>" enctype="multipart/form-data" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <?php if ($isEdit): ?>
        <input type="hidden" name="version" value="<?= (int) $place['version'] ?>">
    <?php endif; ?>

    <div class="form-group">
        <label class="form-label" for="name">Tên địa điểm *</label>
        <input class="form-input" id="name" name="name" type="text" required maxlength="180" value="<?= $view->ea($place['name'] ?? '') ?>" placeholder="Ví dụ: Quán cà phê ven hồ">
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="primary_category_id">Danh mục</label>
            <select class="form-select" id="primary_category_id" name="primary_category_id">
                <option value="">Chọn danh mục</option>
                <?php foreach ($categories as $cat): ?>
                    <option value="<?= (int) $cat['id'] ?>"<?= (string) ($place['primary_category_id'] ?? '') === (string) $cat['id'] ? ' selected' : '' ?>>
                        <?= $cat['parent_id'] !== null ? '↳ ' : '' ?><?= $view->e($cat['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="visit_status">Trạng thái ghé thăm</label>
            <select class="form-select" id="visit_status" name="visit_status">
                <?php foreach ($visitStatuses as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"<?= ($place['visit_status'] ?? 'want_to_go') === $code ? ' selected' : '' ?>><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="province_region_id">Tỉnh / Thành phố</label>
            <select class="form-select" id="province_region_id" name="province_region_id">
                <option value="">Chọn tỉnh / thành phố</option>
                <?php foreach ($provinces as $prov): ?>
                    <option value="<?= (int) $prov['id'] ?>"<?= (string) ($place['province_region_id'] ?? '') === (string) $prov['id'] ? ' selected' : '' ?>><?= $view->e($prov['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-group">
            <label class="form-label" for="area_region_id">Khu vực</label>
            <select class="form-select" id="area_region_id" name="area_region_id">
                <option value="">Chọn khu vực</option>
                <?php foreach ($areas as $area): ?>
                    <option value="<?= (int) $area['id'] ?>"<?= (string) ($place['area_region_id'] ?? '') === (string) $area['id'] ? ' selected' : '' ?>><?= $view->e($area['name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="address_detail">Địa chỉ chi tiết</label>
        <input class="form-input" id="address_detail" name="address_detail" type="text" maxlength="255" value="<?= $view->ea($place['address_detail'] ?? '') ?>">
    </div>

    <div class="form-group">
        <label class="form-label" for="google_maps_url">Link Google Maps (dán link vào đây — tự động lấy tọa độ chính xác)</label>
        <input class="form-input"
               id="google_maps_url"
               name="google_maps_url"
               type="url"
               maxlength="500"
               value="<?= $view->ea($place['google_maps_url'] ?? '') ?>"
               placeholder="Dán link từ app Google Maps (maps.app.goo.gl/... hoặc google.com/maps/...)"
               data-maps-autofill
               data-lat-target="#latitude"
               data-lng-target="#longitude"
               data-status-target="#mapsParseStatus">
        <div id="mapsParseStatus" class="form-hint" style="margin-top:4px;font-weight:500;"></div>
    </div>

    <details style="border:1px solid var(--border-subtle, #e2e8f0);border-radius:12px;padding:10px 14px;"<?= (!empty($place['latitude']) || !empty($place['longitude'])) ? ' open' : '' ?>>
        <summary style="cursor:pointer;font-size:13px;font-weight:600;color:var(--text-secondary);">Tọa độ bản đồ (tự động điền từ link Google Maps — bấm để xem/sửa tay)</summary>
        <div class="form-row-2" style="margin-top:10px;">
            <div class="form-group">
                <label class="form-label" for="latitude">Vĩ độ (Latitude)</label>
                <input class="form-input" id="latitude" name="latitude" type="text" value="<?= $view->ea($place['latitude'] ?? '') ?>" placeholder="Tự động điền...">
            </div>
            <div class="form-group">
                <label class="form-label" for="longitude">Kinh độ (Longitude)</label>
                <input class="form-input" id="longitude" name="longitude" type="text" value="<?= $view->ea($place['longitude'] ?? '') ?>" placeholder="Tự động điền...">
            </div>
        </div>
    </details>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="price_range">Khoảng giá</label>
            <select class="form-select" id="price_range" name="price_range">
                <option value="">Chưa xác định</option>
                <?php foreach ($priceRanges as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"<?= ($place['price_range'] ?? '') === $code ? ' selected' : '' ?>><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="personal_rating">Đánh giá cá nhân (1–5)</label>
            <select class="form-select" id="personal_rating" name="personal_rating">
                <option value="">Chưa đánh giá</option>
                <?php for ($r = 5; $r >= 1; $r--): ?>
                    <option value="<?= $r ?>"<?= (string) ($place['personal_rating'] ?? '') === (string) $r ? ' selected' : '' ?>><?= $r ?> sao</option>
                <?php endfor; ?>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="short_description">Mô tả ngắn</label>
        <input class="form-input" id="short_description" name="short_description" type="text" maxlength="500" value="<?= $view->ea($place['short_description'] ?? '') ?>">
    </div>

    <div class="form-group">
        <label class="form-label" for="detailed_notes">Ghi chú chi tiết</label>
        <textarea class="form-input" id="detailed_notes" name="detailed_notes" rows="4" maxlength="5000"><?= $view->e($place['detailed_notes'] ?? '') ?></textarea>
    </div>

    <div class="form-group">
        <label class="form-label" for="place_media">Ảnh & Video địa điểm (chọn nhiều tệp cùng lúc)</label>
        <input class="form-input" id="place_media" name="media[]" type="file" multiple accept="image/jpeg,image/png,image/webp,video/mp4,video/webm,video/quicktime">
        <div class="form-hint">Hỗ trợ nhiều ảnh (JPG, PNG, WebP ≤ 10MB) và video (MP4, WebM, MOV ≤ 50MB). Ảnh được tự động xóa EXIF/GPS.</div>
    </div>

    <div style="display:flex;gap:10px;">
        <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Lưu thay đổi' : 'Lưu địa điểm' ?></button>
        <a href="/places" class="btn">Hủy</a>
    </div>
</form>

<script type="module" src="<?= $view->asset('/assets/js/maps-autofill.js') ?>"></script>
