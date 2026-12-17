<?php
/** @var App\Core\View $view */
/** @var list<array<string, mixed>> $birthdays */
/** @var array<string, string> $groups */
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Sinh nhật</h1>
        <p class="page-subtitle">Theo dõi sinh nhật Dương lịch &amp; Âm lịch Việt Nam, có ảnh 1:1 &amp; thông tin phân biệt rõ từng người</p>
    </div>
</div>

<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($birthdays === []): ?>
        <li class="flat-list-item"><span class="form-hint">Chưa có sinh nhật nào được lưu.</span></li>
    <?php else: ?>
        <?php foreach ($birthdays as $b): ?>
            <?php
            $initial = mb_strtoupper(mb_substr((string) $b['person_name'], 0, 1, 'UTF-8'), 'UTF-8');
            $groupLabel = $groups[$b['relationship_group'] ?? 'friend'] ?? '';
            $hasAvatar = !empty($b['avatar_media_public_id']);
            $avatarUrl = $hasAvatar ? '/media/' . $b['avatar_media_public_id'] : '';
            ?>
            <li class="flat-list-item" style="align-items:center;">
                <div class="flat-list-main" style="display:flex;align-items:center;gap:12px;flex:1;min-width:0;">
                    <?php if ($hasAvatar): ?>
                        <button type="button"
                                class="bday-avatar"
                                style="padding:0;cursor:pointer;"
                                data-lightbox-group="birthday-avatars"
                                data-lightbox-src="<?= $view->ea($avatarUrl) ?>"
                                data-lightbox-thumb="<?= $view->ea($avatarUrl) ?>?size=thumb"
                                data-lightbox-type="image"
                                data-lightbox-caption="<?= $view->ea($b['person_name']) ?>">
                            <img src="<?= $view->ea($avatarUrl) ?>?size=thumb" alt="<?= $view->ea($b['person_name']) ?>" loading="lazy">
                        </button>
                    <?php else: ?>
                        <span class="bday-avatar" aria-hidden="true"><?= $view->e($initial) ?></span>
                    <?php endif; ?>

                    <div style="min-width:0;flex:1;">
                        <div style="font-weight:600;display:flex;flex-wrap:wrap;align-items:center;gap:6px;">
                            <span><?= $view->e($b['person_name']) ?></span>
                            <?php if (!empty($b['nickname'])): ?>
                                <span class="form-hint" style="font-weight:500;">(<?= $view->e($b['nickname']) ?>)</span>
                            <?php endif; ?>
                            <?php if ($groupLabel !== ''): ?>
                                <span class="pill pill-cat" style="font-size:11px;padding:2px 8px;"><?= $view->e($groupLabel) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="form-hint">
                            <?= (int) $b['birth_day'] ?>/<?= (int) $b['birth_month'] ?><?= !empty($b['birth_year']) ? '/' . (int) $b['birth_year'] : '' ?>
                            (<?= $b['calendar_type'] === 'lunar' ? 'Âm lịch' : 'Dương lịch' ?>)
                            · Tiếp theo: <?= $view->e($b['next_date']) ?>
                            <?php if ($b['turning_age'] !== null): ?> · Tròn <?= (int) $b['turning_age'] ?> tuổi<?php endif; ?>
                        </div>
                        <?php if (!empty($b['phone']) || !empty($b['notes']) || !empty($b['gift_ideas_text'])): ?>
                            <div class="form-hint" style="margin-top:2px;">
                                <?php if (!empty($b['phone'])): ?>
                                    <a href="tel:<?= $view->ea(preg_replace('/[^0-9+]/', '', (string) $b['phone'])) ?>" style="color:var(--accent-primary);">📞 <?= $view->e($b['phone']) ?></a> ·
                                <?php endif; ?>
                                <?php if (!empty($b['notes'])): ?>
                                    <?= $view->e($b['notes']) ?>
                                <?php endif; ?>
                                <?php if (!empty($b['gift_ideas_text'])): ?>
                                    · 🎁 <?= $view->e($b['gift_ideas_text']) ?>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
                <span style="font-weight:700;color:var(--accent-primary);white-space:nowrap;flex-shrink:0;">
                    <?= (int) $b['days_until'] === 0 ? 'Hôm nay!' : 'Còn ' . (int) $b['days_until'] . ' ngày' ?>
                </span>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<h2 class="section-heading">Thêm sinh nhật mới</h2>
<form method="POST" action="/birthdays" enctype="multipart/form-data" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">

    <div class="form-group">
        <label class="form-label" for="birthday_avatar">Ảnh đại diện (tỷ lệ 1:1 — tự mở khung cắt nếu ảnh không vuông)</label>
        <div class="avatar-upload-row">
            <img id="birthdayAvatarPreview" class="avatar-preview-box" alt="Xem trước ảnh 1:1" hidden>
            <div style="flex:1;min-width:200px;">
                <input id="birthday_avatar"
                       name="avatar"
                       type="file"
                       accept="image/jpeg,image/png,image/webp"
                       data-crop-square
                       data-preview-target="#birthdayAvatarPreview"
                       data-recrop-target="#birthdayRecropBtn">
                <div style="display:flex;align-items:center;gap:10px;margin-top:6px;flex-wrap:wrap;">
                    <button type="button" id="birthdayRecropBtn" class="btn" style="padding:5px 12px;font-size:12px;min-height:32px;" hidden>✂ Cắt lại ảnh 1:1</button>
                    <span class="form-hint">Nếu ảnh tải lên không phải 1:1, khung cắt sẽ tự bật để bạn kéo chỉnh theo ý muốn.</span>
                </div>
            </div>
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="person_name">Tên người thân / bạn bè *</label>
            <input class="form-input" id="person_name" name="person_name" type="text" required maxlength="150" placeholder="Ví dụ: Nguyễn Minh Anh">
        </div>
        <div class="form-group">
            <label class="form-label" for="nickname">Biệt danh / Gợi nhớ phân biệt</label>
            <input class="form-input" id="nickname" name="nickname" type="text" maxlength="100" placeholder="Ví dụ: Lớp ĐH Bách Khoa, Đồng nghiệp phòng IT...">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="relationship_group">Mối quan hệ</label>
            <select class="form-select" id="relationship_group" name="relationship_group">
                <?php foreach ($groups as $code => $label): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group">
            <label class="form-label" for="bday_phone">Số điện thoại</label>
            <input class="form-input" id="bday_phone" name="phone" type="tel" maxlength="40" placeholder="09xx xxx xxx">
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="birth_day">Ngày *</label>
            <input class="form-input" id="birth_day" name="birth_day" type="number" min="1" max="31" required>
        </div>
        <div class="form-group">
            <label class="form-label" for="birth_month">Tháng *</label>
            <input class="form-input" id="birth_month" name="birth_month" type="number" min="1" max="12" required>
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="birth_year">Năm sinh (để trống nếu không biết)</label>
            <input class="form-input" id="birth_year" name="birth_year" type="number" min="1900" max="2100">
        </div>
        <div class="form-group">
            <label class="form-label" for="calendar_type">Loại lịch</label>
            <select class="form-select" id="calendar_type" name="calendar_type">
                <option value="solar">Dương lịch</option>
                <option value="lunar">Âm lịch Việt Nam</option>
            </select>
        </div>
    </div>

    <div class="form-group">
        <label class="form-label" for="gift_ideas_text">Gợi ý quà tặng / Sở thích</label>
        <input class="form-input" id="gift_ideas_text" name="gift_ideas_text" type="text" maxlength="1000" placeholder="Ví dụ: Thích cà phê, nước hoa, sách...">
    </div>

    <div class="form-group">
        <label class="form-label" for="bday_notes">Ghi chú thêm (để tránh nhầm người trùng tên)</label>
        <textarea class="form-input" id="bday_notes" name="notes" rows="2" maxlength="1000" placeholder="Ví dụ: Quê Hải Phòng, hay đi cafe cùng nhóm cấp 3..."></textarea>
    </div>

    <div><button type="submit" class="btn btn-primary">+ Lưu sinh nhật</button></div>
</form>

<script type="module" src="<?= $view->asset('/assets/js/avatar-cropper.js') ?>"></script>
