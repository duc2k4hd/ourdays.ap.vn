<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $plan */
/** @var array<string, mixed> $details */
/** @var int $durationDays */
/** @var string $durationLabel */
/** @var array<string, string> $planTypes */
/** @var list<array<string, mixed>> $workspaceMembers */
/** @var list<array<string, mixed>> $availablePlaces */
/** @var list<array<string, mixed>> $categories */
/** @var list<array<string, mixed>> $provinces */
/** @var list<array<string, mixed>> $areas */
/** @var array<string, string> $priceRanges */
/** @var array<string, string> $statuses */
/** @var array<string, string> $rsvpStatuses */

$planTypeCode = (string) ($plan['plan_type'] ?? 'solo');
$planTypeLabel = $planTypes[$planTypeCode] ?? 'Đi chơi riêng';
$existingMemberIds = array_map(static fn (array $m): int => (int) $m['user_id'], $details['members'] ?? []);
$startDateObj = !empty($plan['start_date']) ? new DateTimeImmutable((string) $plan['start_date']) : null;
?>
<div class="page-header">
    <div>
        <h1 class="page-title"><?= $view->e($plan['title']) ?></h1>
        <p class="page-subtitle">
            <?= $view->e($planTypeLabel) ?>
            · <?= $view->e($durationLabel) ?>
            · <?= $view->e($statuses[$plan['status'] ?? 'planning'] ?? '') ?>
            <?php if (!empty($plan['start_date'])): ?>
                · <?= $view->e($plan['start_date']) ?><?php if (!empty($plan['end_date']) && $plan['end_date'] !== $plan['start_date']): ?> → <?= $view->e($plan['end_date']) ?><?php endif; ?>
            <?php endif; ?>
            <?php if (!empty($plan['start_time'])): ?> lúc <?= $view->e(substr((string) $plan['start_time'], 0, 5)) ?><?php endif; ?>
            <?php if (!empty($plan['budget_amount'])): ?> · Ngân sách: <?= number_format((float) $plan['budget_amount'], 0, ',', '.') ?>₫<?php endif; ?>
        </p>
        <p class="form-hint" style="margin-top:4px;">
            Email tự động qua Cron:
            <?php if ((int) ($plan['remind_before_days'] ?? 1) > 0): ?>
                Nhắc trước <?= (int) $plan['remind_before_days'] ?> ngày
            <?php else: ?>
                Tắt nhắc trước ngày
            <?php endif; ?>
            · <?= !empty($plan['remind_at_start']) ? 'Có gửi email khi đến giờ đi chơi & mốc lịch trình' : 'Tắt nhắc theo giờ' ?>
        </p>
    </div>
    <form method="POST" action="/plans/<?= $view->ea($plan['public_id']) ?>/rsvp" style="display:flex;gap:8px;align-items:center;">
        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
        <select name="rsvp_status" class="filter-chip-select" aria-label="Phản hồi tham gia">
            <?php foreach ($rsvpStatuses as $code => $label): ?>
                <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn">Xác nhận</button>
    </form>
</div>

<?php if (!empty($plan['description']) || !empty($plan['transport_notes'])): ?>
    <ul class="flat-list" style="margin-bottom:24px;">
        <?php if (!empty($plan['transport_notes'])): ?>
            <li class="flat-list-item">
                <span class="form-hint">Điểm tập trung / Phương tiện</span>
                <span><?= $view->e($plan['transport_notes']) ?></span>
            </li>
        <?php endif; ?>
        <?php if (!empty($plan['description'])): ?>
            <li class="flat-list-item">
                <span class="form-hint">Mô tả</span>
                <span style="white-space:pre-line;"><?= $view->e($plan['description']) ?></span>
            </li>
        <?php endif; ?>
    </ul>
<?php endif; ?>

<section style="margin-bottom:28px;">
    <h2 class="section-heading">Thành viên tham gia (<?= count($details['members']) ?>)</h2>
    <ul class="flat-list" style="margin-bottom:14px;">
        <?php foreach ($details['members'] as $mem): ?>
            <li class="flat-list-item">
                <div>
                    <strong><?= $view->e($mem['display_name']) ?></strong>
                    <?php if (!empty($mem['email'])): ?>
                        <span class="form-hint"> · <?= $view->e($mem['email']) ?></span>
                    <?php endif; ?>
                </div>
                <span class="form-hint"><?= $view->e($rsvpStatuses[$mem['rsvp_status'] ?? 'pending'] ?? ($mem['rsvp_status'] ?? '')) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if (!empty($canUpdate) && !empty($workspaceMembers)): ?>
        <?php $addable = array_values(array_filter($workspaceMembers, static fn (array $wm): bool => !in_array((int) $wm['user_id'], $existingMemberIds, true))); ?>
        <?php if ($addable !== []): ?>
            <form method="POST" action="/plans/<?= $view->ea($plan['public_id']) ?>/members" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <select name="user_id" class="form-select" style="max-width:320px;" required>
                    <option value="">+ Chọn thành viên từ không gian chia sẻ</option>
                    <?php foreach ($addable as $wm): ?>
                        <option value="<?= (int) $wm['user_id'] ?>"><?= $view->e($wm['display_name']) ?> (<?= $view->e($wm['email']) ?>)</option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn">Thêm vào nhóm đi chơi</button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section style="margin-bottom:28px;">
    <h2 class="section-heading">Lịch trình (<?= count($details['itinerary']) ?> mốc · <?= $view->e($durationLabel) ?>)</h2>
    <ul class="flat-list" style="margin-bottom:24px;">
        <?php if ($details['itinerary'] === []): ?>
            <li class="flat-list-item"><span class="form-hint">Chưa có mốc lịch trình nào. Hãy thêm địa điểm có sẵn hoặc tạo địa điểm mới bên dưới.</span></li>
        <?php else: ?>
            <?php foreach ($details['itinerary'] as $item): ?>
                <?php
                $dayNum = (int) $item['day_number'];
                $dayDateLabel = $startDateObj !== null ? ' (' . $startDateObj->modify('+' . max(0, $dayNum - 1) . ' days')->format('d/m/Y') . ')' : '';
                $snap = !empty($item['place_snapshot_json']) ? json_decode((string) $item['place_snapshot_json'], true) : null;
                ?>
                <li class="flat-list-item">
                    <div>
                        <div style="font-weight:600;">
                            Ngày <?= $dayNum ?><?= $view->e($dayDateLabel) ?>
                            <?php if (!empty($item['start_time'])): ?>
                                · <?= $view->e(substr((string) $item['start_time'], 0, 5)) ?><?php if (!empty($item['end_time'])): ?>–<?= $view->e(substr((string) $item['end_time'], 0, 5)) ?><?php endif; ?>
                            <?php endif; ?>
                            : <?= $view->e($item['title']) ?>
                        </div>
                        <div class="form-hint">
                            <?php if (is_array($snap) && !empty($snap['address_detail'])): ?>
                                Địa chỉ: <?= $view->e($snap['address_detail']) ?> ·
                            <?php endif; ?>
                            <?php if (!empty($item['place_public_id'])): ?>
                                <a href="/places/<?= $view->ea($item['place_public_id']) ?>">Xem trang địa điểm</a> ·
                            <?php endif; ?>
                            <?php if (!empty($item['estimated_cost'])): ?>
                                Dự kiến: <?= number_format((float) $item['estimated_cost'], 0, ',', '.') ?>₫ ·
                            <?php endif; ?>
                            <?= $view->e($item['notes'] ?? '') ?>
                        </div>
                    </div>
                </li>
            <?php endforeach; ?>
        <?php endif; ?>
    </ul>
</section>

<?php if (!empty($canUpdate)): ?>
    <section>
        <h2 class="section-heading">Thêm mốc lịch trình (chọn địa điểm có sẵn hoặc tạo địa điểm mới)</h2>
        <form method="POST" action="/plans/<?= $view->ea($plan['public_id']) ?>/itinerary" class="form-stack">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="it_day">Ngày thứ * (1 – <?= max(31, $durationDays) ?>)</label>
                    <input class="form-input" id="it_day" name="day_number" type="number" min="1" max="365" value="1" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="it_place_mode">Nguồn địa điểm</label>
                    <select class="form-select" id="it_place_mode" name="place_mode">
                        <option value="existing">Chọn địa điểm có sẵn trong hệ thống</option>
                        <option value="new">+ Tạo địa điểm mới (tự động lưu vào hệ thống)</option>
                        <option value="none">Hoạt động tự do (không gắn địa điểm)</option>
                    </select>
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="it_time">Giờ bắt đầu (Cron tự gửi email nhắc đúng giờ này)</label>
                    <input class="form-input" id="it_time" name="start_time" type="time">
                </div>
                <div class="form-group">
                    <label class="form-label" for="it_end_time">Giờ kết thúc</label>
                    <input class="form-input" id="it_end_time" name="end_time" type="time">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="it_place_id">Chọn địa điểm có sẵn</label>
                <select class="form-select" id="it_place_id" name="place_public_id">
                    <option value="">-- Không chọn (hoặc nhập địa điểm mới bên dưới) --</option>
                    <?php foreach ($availablePlaces as $pl): ?>
                        <option value="<?= $view->ea($pl['public_id']) ?>">
                            <?= $view->e($pl['name']) ?><?= !empty($pl['address_detail']) ? ' — ' . $view->e($pl['address_detail']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <details style="border:1px solid var(--border);border-radius:8px;padding:12px 14px;">
                <summary style="cursor:pointer;font-weight:600;">+ Nhập đầy đủ thông tin địa điểm mới (khi chọn "Tạo địa điểm mới")</summary>
                <div class="form-stack" style="margin-top:12px;">
                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="new_place_name">Tên địa điểm mới *</label>
                            <input class="form-input" id="new_place_name" name="new_place_name" type="text" maxlength="180" placeholder="Ví dụ: Đồi chè Cầu Đất">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="new_place_category_id">Danh mục</label>
                            <select class="form-select" id="new_place_category_id" name="new_place_category_id">
                                <option value="">Chọn danh mục</option>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?= (int) $cat['id'] ?>"><?= $view->e($cat['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="new_place_province_id">Tỉnh / Thành phố</label>
                            <select class="form-select" id="new_place_province_id" name="new_place_province_id">
                                <option value="">Chọn tỉnh / thành phố</option>
                                <?php foreach ($provinces as $prov): ?>
                                    <option value="<?= (int) $prov['id'] ?>"><?= $view->e($prov['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="new_place_area_id">Khu vực</label>
                            <select class="form-select" id="new_place_area_id" name="new_place_area_id">
                                <option value="">Chọn khu vực</option>
                                <?php foreach ($areas as $area): ?>
                                    <option value="<?= (int) $area['id'] ?>"><?= $view->e($area['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_place_address">Địa chỉ chi tiết</label>
                        <input class="form-input" id="new_place_address" name="new_place_address" type="text" maxlength="255">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_place_google_maps_url">Link Google Maps (tự động lấy tọa độ)</label>
                        <input class="form-input"
                               id="new_place_google_maps_url"
                               name="new_place_google_maps_url"
                               type="url"
                               maxlength="500"
                               placeholder="Dán link Google Maps (maps.app.goo.gl/... hoặc google.com/maps/...)"
                               data-maps-autofill
                               data-lat-target="#new_place_latitude"
                               data-lng-target="#new_place_longitude"
                               data-status-target="#newPlaceMapsStatus">
                        <div id="newPlaceMapsStatus" class="form-hint" style="margin-top:4px;font-weight:500;"></div>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="new_place_latitude">Vĩ độ (tự động điền)</label>
                            <input class="form-input" id="new_place_latitude" name="new_place_latitude" type="text" placeholder="Tự động điền...">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="new_place_longitude">Kinh độ (tự động điền)</label>
                            <input class="form-input" id="new_place_longitude" name="new_place_longitude" type="text" placeholder="Tự động điền...">
                        </div>
                    </div>
                    <div class="form-row-2">
                        <div class="form-group">
                            <label class="form-label" for="new_place_price_range">Khoảng giá</label>
                            <select class="form-select" id="new_place_price_range" name="new_place_price_range">
                                <option value="">Chưa xác định</option>
                                <?php foreach ($priceRanges as $code => $label): ?>
                                    <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="new_place_phone">Số điện thoại</label>
                            <input class="form-input" id="new_place_phone" name="new_place_phone" type="text" maxlength="40">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_place_short_description">Mô tả ngắn</label>
                        <input class="form-input" id="new_place_short_description" name="new_place_short_description" type="text" maxlength="500">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="new_place_notes">Ghi chú địa điểm</label>
                        <textarea class="form-input" id="new_place_notes" name="new_place_notes" rows="2" maxlength="5000"></textarea>
                    </div>
                </div>
            </details>

            <div class="form-row-2">
                <div class="form-group">
                    <label class="form-label" for="it_title">Tiêu đề hoạt động (tự lấy tên địa điểm nếu bỏ trống)</label>
                    <input class="form-input" id="it_title" name="title" type="text" maxlength="180" placeholder="Ví dụ: Check-in & ăn sáng">
                </div>
                <div class="form-group">
                    <label class="form-label" for="it_cost">Chi phí dự kiến (VND)</label>
                    <input class="form-input" id="it_cost" name="estimated_cost" type="number" min="0" step="1000">
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="it_notes">Ghi chú lịch trình</label>
                <input class="form-input" id="it_notes" name="notes" type="text" maxlength="500">
            </div>

            <div><button type="submit" class="btn btn-primary">+ Thêm vào lịch trình</button></div>
        </form>
    </section>
<?php endif; ?>

<?php if (!empty($canShare)): ?>
    <?php
    $shareResourcePublicId = (string) $plan['public_id'];
    $shareVisibility = (string) ($plan['visibility'] ?? 'workspace');
    $shareRedirectTo = '/plans/' . $plan['public_id'];
    require dirname(__DIR__, 2) . '/partials/share_panel.php';
    ?>
<?php endif; ?>

<script type="module" src="<?= $view->asset('/assets/js/maps-autofill.js') ?>"></script>
