<?php
/** @var App\Core\View $view */
/** @var array<string, mixed> $share */
/** @var array<string, string> $priceRanges */
/** @var array<string, string> $visitStatuses */
/** @var array<string, string> $planTypes */
/** @var array<string, string> $planStatuses */
/** @var string $appName */

$type = (string) $share['type'];
$token = (string) $share['token'];
$item = (array) $share['item'];
$title = (string) ($item['name'] ?? $item['title'] ?? 'Nội dung chia sẻ');
$typeBadge = match ($type) {
    'place' => 'Địa điểm',
    'plan' => 'Kế hoạch đi chơi',
    'memory' => 'Kỷ niệm',
    default => 'Chia sẻ',
};
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $view->e($title) ?> — <?= $view->e($appName) ?></title>
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/app.css') ?>">
</head>
<body style="background:var(--bg, #f8fafc);color:var(--text, #0f172a);">
<main style="max-width:860px;margin:32px auto;padding:0 16px 48px;">
    <header style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:24px;padding-bottom:14px;border-bottom:1px solid var(--border, #e2e8f0);">
        <div>
            <span class="form-hint" style="text-transform:uppercase;letter-spacing:.05em;font-weight:600;"><?= $view->e($typeBadge) ?> · Chia sẻ công khai</span>
            <h1 class="page-title" style="margin:4px 0 0;"><?= $view->e($title) ?></h1>
            <p class="form-hint" style="margin:4px 0 0;">Chia sẻ bởi <strong><?= $view->e($share['owner_name']) ?></strong> · <?= (int) $share['view_count'] ?> lượt xem</p>
        </div>
        <a href="/login" class="btn">Đăng nhập <?= $view->e($appName) ?></a>
    </header>

    <?php if ($type === 'place'): ?>
        <ul class="flat-list" style="margin-bottom:24px;">
            <?php if (!empty($item['category_name'])): ?>
                <li class="flat-list-item"><span class="form-hint">Danh mục</span><span><?= $view->e($item['category_name']) ?></span></li>
            <?php endif; ?>
            <?php $addr = implode(', ', array_filter([$item['address_detail'] ?? null, $item['area_name'] ?? null, $item['province_name'] ?? null])); ?>
            <?php if ($addr !== ''): ?>
                <li class="flat-list-item"><span class="form-hint">Địa chỉ</span><span><?= $view->e($addr) ?></span></li>
            <?php endif; ?>
            <?php if (!empty($item['price_range'])): ?>
                <li class="flat-list-item"><span class="form-hint">Khoảng giá</span><span><?= $view->e($priceRanges[$item['price_range']] ?? $item['price_range']) ?></span></li>
            <?php endif; ?>
            <?php if (!empty($item['personal_rating'])): ?>
                <li class="flat-list-item"><span class="form-hint">Đánh giá</span><span><?= (int) $item['personal_rating'] ?> / 5 sao</span></li>
            <?php endif; ?>
            <?php if (!empty($item['google_maps_url'])): ?>
                <li class="flat-list-item"><span class="form-hint">Bản đồ</span><a href="<?= $view->eu($item['google_maps_url']) ?>" target="_blank" rel="noopener noreferrer">Mở Google Maps</a></li>
            <?php endif; ?>
        </ul>

        <?php if (!empty($item['short_description']) || !empty($item['detailed_notes'])): ?>
            <section style="margin-bottom:24px;">
                <h2 class="section-heading">Giới thiệu &amp; Ghi chú</h2>
                <?php if (!empty($item['short_description'])): ?>
                    <p style="font-weight:500;margin:0 0 8px;"><?= $view->e($item['short_description']) ?></p>
                <?php endif; ?>
                <?php if (!empty($item['detailed_notes'])): ?>
                    <p style="white-space:pre-line;color:var(--text-secondary);margin:0;"><?= $view->e($item['detailed_notes']) ?></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if (!empty($item['media'])): ?>
            <section>
                <h2 class="section-heading">Ảnh &amp; Video (<?= count($item['media']) ?>)</h2>
                <div class="media-grid">
                    <?php foreach ($item['media'] as $m): ?>
                        <?php $isVideo = str_starts_with((string) ($m['mime_type'] ?? ''), 'video/'); ?>
                        <?php if ($isVideo): ?>
                            <div class="media-tile" style="padding:0;overflow:hidden;background:#0f172a;">
                                <video controls preload="metadata" style="width:100%;height:100%;object-fit:cover;display:block;">
                                    <source src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>" type="<?= $view->ea($m['mime_type']) ?>">
                                </video>
                            </div>
                        <?php else: ?>
                            <a href="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>" target="_blank" rel="noopener" class="media-tile">
                                <img src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>?size=thumb" alt="<?= $view->ea($m['original_name']) ?>" loading="lazy">
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

    <?php elseif ($type === 'plan'): ?>
        <?php $startDateObj = !empty($item['start_date']) ? new DateTimeImmutable((string) $item['start_date']) : null; ?>
        <ul class="flat-list" style="margin-bottom:24px;">
            <li class="flat-list-item">
                <span class="form-hint">Hình thức</span>
                <span><?= $view->e($planTypes[$item['plan_type'] ?? 'solo'] ?? 'Kế hoạch') ?> · <?= (int) ($item['members_count'] ?? 1) ?> thành viên</span>
            </li>
            <li class="flat-list-item">
                <span class="form-hint">Thời gian</span>
                <span>
                    <?= $view->e($item['duration_label'] ?? '') ?>
                    <?php if (!empty($item['start_date'])): ?>
                        (<?= $view->e($item['start_date']) ?><?php if (!empty($item['end_date']) && $item['end_date'] !== $item['start_date']): ?> → <?= $view->e($item['end_date']) ?><?php endif; ?>)
                    <?php endif; ?>
                    <?php if (!empty($item['start_time'])): ?> lúc <?= $view->e(substr((string) $item['start_time'], 0, 5)) ?><?php endif; ?>
                </span>
            </li>
            <?php if (!empty($item['transport_notes'])): ?>
                <li class="flat-list-item"><span class="form-hint">Tập trung / Phương tiện</span><span><?= $view->e($item['transport_notes']) ?></span></li>
            <?php endif; ?>
            <?php if (!empty($item['budget_amount'])): ?>
                <li class="flat-list-item"><span class="form-hint">Ngân sách dự kiến</span><span><?= number_format((float) $item['budget_amount'], 0, ',', '.') ?>₫</span></li>
            <?php endif; ?>
            <?php if (!empty($item['description'])): ?>
                <li class="flat-list-item"><span class="form-hint">Mô tả</span><span style="white-space:pre-line;"><?= $view->e($item['description']) ?></span></li>
            <?php endif; ?>
        </ul>

        <section>
            <h2 class="section-heading">Lịch trình chi tiết (<?= count($item['itinerary'] ?? []) ?> mốc)</h2>
            <ul class="flat-list">
                <?php if (empty($item['itinerary'])): ?>
                    <li class="flat-list-item"><span class="form-hint">Chưa có mốc lịch trình nào.</span></li>
                <?php else: ?>
                    <?php foreach ($item['itinerary'] as $it): ?>
                        <?php
                        $dayNum = (int) $it['day_number'];
                        $dayDate = $startDateObj !== null ? ' (' . $startDateObj->modify('+' . max(0, $dayNum - 1) . ' days')->format('d/m/Y') . ')' : '';
                        $snap = !empty($it['place_snapshot_json']) ? json_decode((string) $it['place_snapshot_json'], true) : null;
                        ?>
                        <li class="flat-list-item">
                            <div>
                                <div style="font-weight:600;">
                                    Ngày <?= $dayNum ?><?= $view->e($dayDate) ?>
                                    <?php if (!empty($it['start_time'])): ?>
                                        · <?= $view->e(substr((string) $it['start_time'], 0, 5)) ?><?php if (!empty($it['end_time'])): ?>–<?= $view->e(substr((string) $it['end_time'], 0, 5)) ?><?php endif; ?>
                                    <?php endif; ?>
                                    : <?= $view->e($it['title']) ?>
                                </div>
                                <div class="form-hint">
                                    <?php if (is_array($snap) && !empty($snap['address_detail'])): ?>Địa chỉ: <?= $view->e($snap['address_detail']) ?> · <?php endif; ?>
                                    <?= $view->e($it['notes'] ?? '') ?>
                                </div>
                            </div>
                        </li>
                    <?php endforeach; ?>
                <?php endif; ?>
            </ul>
        </section>

    <?php elseif ($type === 'memory'): ?>
        <ul class="flat-list" style="margin-bottom:24px;">
            <li class="flat-list-item"><span class="form-hint">Ngày kỷ niệm</span><span><?= $view->e($item['memory_date'] ?? '') ?></span></li>
            <?php if (!empty($item['location_text'])): ?>
                <li class="flat-list-item"><span class="form-hint">Địa điểm</span><span><?= $view->e($item['location_text']) ?></span></li>
            <?php endif; ?>
            <?php if (!empty($item['mood'])): ?>
                <li class="flat-list-item"><span class="form-hint">Cảm xúc</span><span><?= $view->e($item['mood']) ?></span></li>
            <?php endif; ?>
        </ul>

        <?php if (!empty($item['content'])): ?>
            <section style="margin-bottom:24px;line-height:1.7;white-space:pre-line;">
                <?= $view->e($item['content']) ?>
            </section>
        <?php endif; ?>

        <?php if (!empty($item['media'])): ?>
            <section>
                <h2 class="section-heading">Ảnh &amp; Video kỷ niệm (<?= count($item['media']) ?>)</h2>
                <div class="media-grid">
                    <?php foreach ($item['media'] as $m): ?>
                        <?php $isVideo = str_starts_with((string) ($m['mime_type'] ?? ''), 'video/'); ?>
                        <?php if ($isVideo): ?>
                            <div class="media-tile" style="padding:0;overflow:hidden;background:#0f172a;">
                                <video controls preload="metadata" style="width:100%;height:100%;object-fit:cover;display:block;">
                                    <source src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>" type="<?= $view->ea($m['mime_type']) ?>">
                                </video>
                            </div>
                        <?php else: ?>
                            <a href="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>" target="_blank" rel="noopener" class="media-tile">
                                <img src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($m['public_id']) ?>?size=thumb" alt="<?= $view->ea($m['original_name']) ?>" loading="lazy">
                            </a>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</main>
</body>
</html>
