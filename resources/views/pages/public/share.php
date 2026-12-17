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

$mediaItems = is_array($item['media'] ?? null) ? $item['media'] : [];
$photoCount = 0;
$videoCount = 0;
$heroMedia = null;
foreach ($mediaItems as $m) {
    $isVid = str_starts_with((string) ($m['mime_type'] ?? ''), 'video/');
    if ($isVid) {
        $videoCount++;
    } else {
        $photoCount++;
        if ($heroMedia === null) {
            $heroMedia = $m;
        }
    }
}
if ($heroMedia === null && $mediaItems !== []) {
    $heroMedia = $mediaItems[0];
}

// Tạo link chỉ đường Google Maps thông minh cho Địa điểm
$mapsUrl = null;
$addr = '';
if ($type === 'place') {
    $addr = implode(', ', array_filter([$item['address_detail'] ?? null, $item['area_name'] ?? null, $item['province_name'] ?? null]));
    if (!empty($item['google_maps_url'])) {
        $mapsUrl = (string) $item['google_maps_url'];
    } elseif ($item['latitude'] !== null && $item['longitude'] !== null) {
        $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($item['latitude'] . ',' . $item['longitude']);
    } elseif ($addr !== '' || $title !== '') {
        $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim($title . ' ' . $addr));
    }
}
$appBaseUrl = rtrim((string) ($appUrl ?? 'https://ourdays.ap.vn'), '/');
$canonicalUrl = $appBaseUrl . '/s/' . $token;

// Chuẩn bị Meta Title, Description & Image chuẩn cho Facebook, Zalo, Messenger, Telegram, X/Twitter, WhatsApp, Discord
$ogTitle = $title . ' — ' . $typeBadge . ' | ' . $appName;
$descParts = [];
if ($type === 'place') {
    if (!empty($item['category_name'])) {
        $descParts[] = (string) $item['category_name'];
    }
    if ($addr !== '') {
        $descParts[] = $addr;
    }
    if (!empty($item['price_range'])) {
        $descParts[] = 'Giá: ' . ($priceRanges[$item['price_range']] ?? $item['price_range']);
    }
    if (!empty($item['personal_rating'])) {
        $descParts[] = (int) $item['personal_rating'] . '/5★';
    }
    if (!empty($item['short_description'])) {
        $descParts[] = (string) $item['short_description'];
    } elseif (!empty($item['detailed_notes'])) {
        $descParts[] = (string) $item['detailed_notes'];
    }
} elseif ($type === 'plan') {
    $descParts[] = $planTypes[$item['plan_type'] ?? 'solo'] ?? 'Kế hoạch đi chơi';
    if (!empty($item['duration_label'])) {
        $descParts[] = (string) $item['duration_label'];
    }
    if (!empty($item['start_date'])) {
        $descParts[] = 'Ngày ' . $item['start_date'];
    }
    if (!empty($item['description'])) {
        $descParts[] = (string) $item['description'];
    }
} elseif ($type === 'memory') {
    if (!empty($item['memory_date'])) {
        $descParts[] = 'Ngày ' . $item['memory_date'];
    }
    if (!empty($item['location_text'])) {
        $descParts[] = (string) $item['location_text'];
    }
    if (!empty($item['content'])) {
        $descParts[] = (string) $item['content'];
    }
}
$ogDescription = trim(preg_replace('/\s+/', ' ', implode(' · ', array_filter($descParts))) ?? '');
if ($ogDescription === '') {
    $ogDescription = "{$typeBadge} được chia sẻ bởi {$share['owner_name']} trên {$appName}.";
}
$ogDescription = mb_substr($ogDescription, 0, 200, 'UTF-8');

$ogImage = null;
$ogImageMime = null;
$ogImageW = null;
$ogImageH = null;
$ogVideo = null;
$ogVideoMime = null;
foreach ($mediaItems as $m) {
    $mMime = (string) ($m['mime_type'] ?? '');
    if ($ogImage === null && !str_starts_with($mMime, 'video/')) {
        $ogImage = $appBaseUrl . '/s/' . $token . '/media/' . $m['public_id'];
        $ogImageMime = $mMime ?: 'image/jpeg';
        $ogImageW = !empty($m['width']) ? (int) $m['width'] : null;
        $ogImageH = !empty($m['height']) ? (int) $m['height'] : null;
    }
    if ($ogVideo === null && str_starts_with($mMime, 'video/')) {
        $ogVideo = $appBaseUrl . '/s/' . $token . '/media/' . $m['public_id'];
        $ogVideoMime = $mMime;
    }
}
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="theme-color" content="#2563EB">
    <link rel="icon" type="image/avif" href="<?= $view->asset('/assets/icons/favicon.avif') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= $view->asset('/assets/icons/favicon-32.png') ?>">
    <link rel="shortcut icon" href="/favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= $view->asset('/assets/icons/apple-touch-icon.png') ?>">
    <meta name="robots" content="noindex, nofollow">
    <title><?= $view->e($ogTitle) ?></title>
    <meta name="description" content="<?= $view->ea($ogDescription) ?>">
    <link rel="canonical" href="<?= $view->ea($canonicalUrl) ?>">

    <!-- Open Graph (Facebook, Zalo, Messenger, Telegram, WhatsApp, Discord, LinkedIn, iMessage) -->
    <meta property="og:type" content="article">
    <meta property="og:site_name" content="<?= $view->ea($appName) ?>">
    <meta property="og:locale" content="vi_VN">
    <meta property="og:url" content="<?= $view->ea($canonicalUrl) ?>">
    <meta property="og:title" content="<?= $view->ea($ogTitle) ?>">
    <meta property="og:description" content="<?= $view->ea($ogDescription) ?>">
    <?php if ($ogImage !== null): ?>
        <meta property="og:image" content="<?= $view->ea($ogImage) ?>">
        <meta property="og:image:secure_url" content="<?= $view->ea($ogImage) ?>">
        <meta property="og:image:type" content="<?= $view->ea($ogImageMime ?? 'image/jpeg') ?>">
        <meta property="og:image:alt" content="<?= $view->ea($title) ?>">
        <?php if ($ogImageW !== null && $ogImageH !== null): ?>
            <meta property="og:image:width" content="<?= $ogImageW ?>">
            <meta property="og:image:height" content="<?= $ogImageH ?>">
        <?php endif; ?>
    <?php endif; ?>
    <?php if ($ogVideo !== null): ?>
        <meta property="og:video" content="<?= $view->ea($ogVideo) ?>">
        <meta property="og:video:secure_url" content="<?= $view->ea($ogVideo) ?>">
        <meta property="og:video:type" content="<?= $view->ea($ogVideoMime ?? 'video/mp4') ?>">
    <?php endif; ?>

    <!-- Twitter / X Card -->
    <meta name="twitter:card" content="<?= $ogImage !== null ? 'summary_large_image' : 'summary' ?>">
    <meta name="twitter:title" content="<?= $view->ea($ogTitle) ?>">
    <meta name="twitter:description" content="<?= $view->ea($ogDescription) ?>">
    <?php if ($ogImage !== null): ?>
        <meta name="twitter:image" content="<?= $view->ea($ogImage) ?>">
        <meta name="twitter:image:alt" content="<?= $view->ea($title) ?>">
    <?php endif; ?>

    <!-- Schema / Zalo / Google fallback -->
    <meta itemprop="name" content="<?= $view->ea($ogTitle) ?>">
    <meta itemprop="description" content="<?= $view->ea($ogDescription) ?>">
    <?php if ($ogImage !== null): ?>
        <meta itemprop="image" content="<?= $view->ea($ogImage) ?>">
    <?php endif; ?>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Be+Vietnam+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/tokens.css') ?>">
    <link rel="stylesheet" href="<?= $view->asset('/assets/css/app.css') ?>">
</head>
<body class="pub-body">
<header class="pub-topbar">
    <div class="pub-topbar-inner">
        <a href="/login" class="pub-brand">
            <span class="pub-brand-badge"><?= $view->e(mb_strtoupper(mb_substr($appName, 0, 1, 'UTF-8'), 'UTF-8')) ?></span>
            <span><?= $view->e($appName) ?></span>
        </a>
        <div class="pub-top-actions">
            <button type="button" class="pub-action-btn" data-native-share data-share-title="<?= $view->ea($title) ?>" style="padding:7px 12px;font-size:13px;">Chia sẻ</button>
            <a href="/login" class="pub-action-btn pub-action-primary" style="padding:7px 14px;font-size:13px;">Đăng nhập</a>
        </div>
    </div>
</header>

<main class="pub-container">
    <?php if ($heroMedia !== null): ?>
        <?php $heroIsVideo = str_starts_with((string) ($heroMedia['mime_type'] ?? ''), 'video/'); ?>
        <section class="pub-hero">
            <?php if ($heroIsVideo): ?>
                <video muted playsinline preload="metadata">
                    <source src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($heroMedia['public_id']) ?>" type="<?= $view->ea($heroMedia['mime_type']) ?>">
                </video>
            <?php else: ?>
                <img src="/s/<?= $view->ea($token) ?>/media/<?= $view->ea($heroMedia['public_id']) ?>" alt="<?= $view->ea($title) ?>">
            <?php endif; ?>
            <div class="pub-hero-overlay">
                <span class="pub-hero-badge"><?= $view->e($typeBadge) ?> · Công khai</span>
                <h1 class="pub-hero-title"><?= $view->e($title) ?></h1>
                <p class="pub-hero-sub">
                    <?php if ($addr !== ''): ?><span>📍 <?= $view->e($addr) ?></span><?php endif; ?>
                    <?php if ($type === 'memory' && !empty($item['memory_date'])): ?><span>📅 <?= $view->e($item['memory_date']) ?></span><?php endif; ?>
                    <span>👤 <?= $view->e($share['owner_name']) ?></span>
                    <span>👁 <?= (int) $share['view_count'] ?> lượt xem</span>
                </p>
            </div>
            <button type="button" class="pub-hero-allbtn" data-open-gallery="public-gallery">
                Xem toàn màn hình (<?= count($mediaItems) ?>)
            </button>
        </section>
    <?php else: ?>
        <section class="pub-header-card">
            <span class="pub-pill pub-pill-accent" style="margin-bottom:10px;"><?= $view->e($typeBadge) ?> · Chia sẻ công khai</span>
            <h1 style="margin:0 0 8px;font-size:clamp(22px,4vw,30px);line-height:1.25;"><?= $view->e($title) ?></h1>
            <p class="form-hint" style="margin:0;">
                Chia sẻ bởi <strong><?= $view->e($share['owner_name']) ?></strong> · <?= (int) $share['view_count'] ?> lượt xem
            </p>
        </section>
    <?php endif; ?>

    <?php if ($type === 'place'): ?>
        <section class="pub-card">
            <div class="pub-pills">
                <?php if (!empty($item['category_name'])): ?>
                    <span class="pub-pill pub-pill-accent">🏷 <?= $view->e($item['category_name']) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['price_range'])): ?>
                    <span class="pub-pill">💰 <?= $view->e($priceRanges[$item['price_range']] ?? $item['price_range']) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['personal_rating'])): ?>
                    <span class="pub-pill pub-pill-star">★ <?= (int) $item['personal_rating'] ?> / 5</span>
                <?php endif; ?>
                <?php if ($addr !== ''): ?>
                    <span class="pub-pill">📍 <?= $view->e($addr) ?></span>
                <?php endif; ?>
            </div>

            <div class="pub-actions-row">
                <?php if ($mapsUrl !== null): ?>
                    <a href="<?= $view->eu($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="pub-action-btn pub-action-primary">📍 Chỉ đường Google Maps</a>
                <?php endif; ?>
                <?php if (!empty($item['phone'])): ?>
                    <a href="tel:<?= $view->ea(preg_replace('/[^0-9+]/', '', (string) $item['phone'])) ?>" class="pub-action-btn">📞 <?= $view->e($item['phone']) ?></a>
                <?php endif; ?>
                <?php if (!empty($item['website_url'])): ?>
                    <a href="<?= $view->eu($item['website_url']) ?>" target="_blank" rel="noopener noreferrer" class="pub-action-btn">🌐 Website</a>
                <?php endif; ?>
                <button type="button" class="pub-action-btn" data-copy-url>🔗 Sao chép link</button>
            </div>
        </section>

        <?php if (!empty($item['short_description']) || !empty($item['detailed_notes'])): ?>
            <section class="pub-card">
                <h2 class="pub-card-title">Giới thiệu &amp; Cảm nhận</h2>
                <?php if (!empty($item['short_description'])): ?>
                    <p style="font-size:15px;font-weight:600;margin:0 0 8px;line-height:1.6;"><?= $view->e($item['short_description']) ?></p>
                <?php endif; ?>
                <?php if (!empty($item['detailed_notes'])): ?>
                    <p style="font-size:15px;white-space:pre-line;color:#334155;margin:0;line-height:1.7;"><?= $view->e($item['detailed_notes']) ?></p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

    <?php elseif ($type === 'plan'): ?>
        <?php $startDateObj = !empty($item['start_date']) ? new DateTimeImmutable((string) $item['start_date']) : null; ?>
        <section class="pub-card">
            <div class="pub-pills">
                <span class="pub-pill pub-pill-accent">👥 <?= $view->e($planTypes[$item['plan_type'] ?? 'solo'] ?? 'Kế hoạch') ?> (<?= (int) ($item['members_count'] ?? 1) ?> người)</span>
                <?php if (!empty($item['duration_label'])): ?>
                    <span class="pub-pill">🗓 <?= $view->e($item['duration_label']) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['start_date'])): ?>
                    <span class="pub-pill">
                        📅 <?= $view->e($item['start_date']) ?><?php if (!empty($item['end_date']) && $item['end_date'] !== $item['start_date']): ?> → <?= $view->e($item['end_date']) ?><?php endif; ?>
                        <?php if (!empty($item['start_time'])): ?> · <?= $view->e(substr((string) $item['start_time'], 0, 5)) ?><?php endif; ?>
                    </span>
                <?php endif; ?>
                <?php if (!empty($item['budget_amount'])): ?>
                    <span class="pub-pill pub-pill-star">💰 <?= number_format((float) $item['budget_amount'], 0, ',', '.') ?>₫</span>
                <?php endif; ?>
            </div>

            <?php if (!empty($item['transport_notes'])): ?>
                <p style="margin:0 0 8px;font-size:14px;color:#334155;"><strong>Tập trung / Phương tiện:</strong> <?= $view->e($item['transport_notes']) ?></p>
            <?php endif; ?>
            <?php if (!empty($item['description'])): ?>
                <p style="margin:0 0 14px;font-size:15px;white-space:pre-line;color:#334155;line-height:1.65;"><?= $view->e($item['description']) ?></p>
            <?php endif; ?>

            <div class="pub-actions-row">
                <button type="button" class="pub-action-btn pub-action-primary" data-native-share data-share-title="<?= $view->ea($title) ?>">📤 Chia sẻ lịch trình</button>
                <button type="button" class="pub-action-btn" data-copy-url>🔗 Sao chép link</button>
            </div>
        </section>

        <section class="pub-card">
            <h2 class="pub-card-title">Lịch trình chi tiết (<?= count($item['itinerary'] ?? []) ?> mốc)</h2>
            <?php if (empty($item['itinerary'])): ?>
                <p class="form-hint" style="margin:0;">Chưa có mốc lịch trình nào.</p>
            <?php else: ?>
                <div class="pub-timeline">
                    <?php foreach ($item['itinerary'] as $it): ?>
                        <?php
                        $dayNum = (int) $it['day_number'];
                        $dayDate = $startDateObj !== null ? $startDateObj->modify('+' . max(0, $dayNum - 1) . ' days')->format('d/m') : '';
                        $snap = !empty($it['place_snapshot_json']) ? json_decode((string) $it['place_snapshot_json'], true) : null;
                        $snapAddr = is_array($snap) ? (string) ($snap['address_detail'] ?? '') : '';
                        $snapMap = null;
                        if (is_array($snap) && !empty($snap['latitude']) && !empty($snap['longitude'])) {
                            $snapMap = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($snap['latitude'] . ',' . $snap['longitude']);
                        } elseif ($snapAddr !== '') {
                            $snapMap = 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode(trim((string) ($snap['name'] ?? '') . ' ' . $snapAddr));
                        }
                        ?>
                        <div class="pub-timeline-item">
                            <div class="pub-day-badge">
                                <div>Ngày <?= $dayNum ?></div>
                                <?php if ($dayDate !== ''): ?><div style="font-size:11px;font-weight:500;opacity:.85;"><?= $view->e($dayDate) ?></div><?php endif; ?>
                            </div>
                            <div style="flex:1;min-width:0;">
                                <div style="font-weight:700;font-size:15px;margin-bottom:4px;"><?= $view->e($it['title']) ?></div>
                                <div style="display:flex;flex-wrap:wrap;gap:8px;font-size:13px;color:#475569;margin-bottom:4px;">
                                    <?php if (!empty($it['start_time'])): ?>
                                        <span>⏰ <?= $view->e(substr((string) $it['start_time'], 0, 5)) ?><?php if (!empty($it['end_time'])): ?>–<?= $view->e(substr((string) $it['end_time'], 0, 5)) ?><?php endif; ?></span>
                                    <?php endif; ?>
                                    <?php if (!empty($it['estimated_cost'])): ?>
                                        <span>💰 <?= number_format((float) $it['estimated_cost'], 0, ',', '.') ?>₫</span>
                                    <?php endif; ?>
                                    <?php if ($snapAddr !== ''): ?>
                                        <span>📍 <?= $view->e($snapAddr) ?></span>
                                    <?php endif; ?>
                                    <?php if ($snapMap !== null): ?>
                                        <a href="<?= $view->eu($snapMap) ?>" target="_blank" rel="noopener noreferrer" style="color:#2563eb;font-weight:600;">Xem bản đồ</a>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($it['notes'])): ?>
                                    <p style="margin:4px 0 0;font-size:14px;color:#334155;line-height:1.5;"><?= $view->e($it['notes']) ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

    <?php elseif ($type === 'memory'): ?>
        <section class="pub-card">
            <div class="pub-pills">
                <span class="pub-pill pub-pill-accent">📅 <?= $view->e($item['memory_date'] ?? '') ?></span>
                <?php if (!empty($item['location_text'])): ?>
                    <span class="pub-pill">📍 <?= $view->e($item['location_text']) ?></span>
                <?php endif; ?>
                <?php if (!empty($item['mood'])): ?>
                    <span class="pub-pill pub-pill-star">✨ <?= $view->e($item['mood']) ?></span>
                <?php endif; ?>
            </div>
            <?php if (!empty($item['content'])): ?>
                <div style="font-size:15px;line-height:1.8;white-space:pre-line;color:#1e293b;margin-bottom:16px;">
                    <?= $view->e($item['content']) ?>
                </div>
            <?php endif; ?>
            <div class="pub-actions-row">
                <button type="button" class="pub-action-btn pub-action-primary" data-native-share data-share-title="<?= $view->ea($title) ?>">📤 Chia sẻ kỷ niệm</button>
                <button type="button" class="pub-action-btn" data-copy-url>🔗 Sao chép link</button>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($mediaItems !== []): ?>
        <section class="pub-card">
            <div class="pub-card-title">
                <span>Ảnh &amp; Video (<?= count($mediaItems) ?>)</span>
                <?php if ($photoCount > 0 && $videoCount > 0): ?>
                    <div class="pub-filter-tabs" data-filter-bar>
                        <button type="button" class="pub-filter-tab is-active" data-media-filter="all">Tất cả (<?= count($mediaItems) ?>)</button>
                        <button type="button" class="pub-filter-tab" data-media-filter="image">Ảnh (<?= $photoCount ?>)</button>
                        <button type="button" class="pub-filter-tab" data-media-filter="video">Video (<?= $videoCount ?>)</button>
                    </div>
                <?php endif; ?>
            </div>
            <p class="form-hint" style="margin:-6px 0 14px;">Bấm vào bất kỳ ảnh hoặc video nào để xem toàn màn hình sắc nét (hỗ trợ vuốt chuyển trên điện thoại).</p>

            <div class="pub-gallery">
                <?php foreach ($mediaItems as $m): ?>
                    <?php
                    $isVideo = str_starts_with((string) ($m['mime_type'] ?? ''), 'video/');
                    $fullSrc = '/s/' . $token . '/media/' . $m['public_id'];
                    $thumbSrc = $fullSrc . '?size=thumb';
                    ?>
                    <button type="button"
                       class="media-tile"
                       data-media-kind="<?= $isVideo ? 'video' : 'image' ?>"
                       data-lightbox-group="public-gallery"
                       data-lightbox-src="<?= $view->ea($fullSrc) ?>"
                       data-lightbox-thumb="<?= $view->ea($thumbSrc) ?>"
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
                            <img src="<?= $view->ea($thumbSrc) ?>" alt="<?= $view->ea($m['original_name'] ?? $title) ?>" loading="lazy">
                        <?php endif; ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>
</main>

<!-- Thanh hành động cố định dưới đáy cho Mobile (trải nghiệm như App) -->
<nav class="pub-mobile-bar" aria-label="Thao tác nhanh">
    <?php if ($mapsUrl !== null): ?>
        <a href="<?= $view->eu($mapsUrl) ?>" target="_blank" rel="noopener noreferrer" class="pub-action-btn pub-action-primary">📍 Chỉ đường</a>
    <?php elseif ($mediaItems !== []): ?>
        <button type="button" class="pub-action-btn pub-action-primary" data-open-gallery="public-gallery">🖼 Xem toàn màn hình</button>
    <?php endif; ?>
    <button type="button" class="pub-action-btn" data-native-share data-share-title="<?= $view->ea($title) ?>">📤 Chia sẻ</button>
</nav>

<script type="module" src="<?= $view->asset('/assets/js/media-lightbox.js') ?>"></script>
</body>
</html>
