<?php
/** @var App\Core\View $view */
/** @var string $activeTab */
/** @var string $q */
/** @var list<array<string, mixed>> $entries */
/** @var array<string, mixed> $stats */
/** @var array<string, string> $groups */
/** @var array<string, string> $invitedMeStatuses */
/** @var array<string, string> $willInviteStatuses */

$isWillInvite = $activeTab === 'will_invite';
$currentStatuses = $isWillInvite ? $willInviteStatuses : $invitedMeStatuses;
?>
<div class="page-header">
    <div>
        <h1 class="page-title">Sổ Đám cưới</h1>
        <p class="page-subtitle">Theo dõi những người đã mời cưới mình (tiền mừng) và danh sách khách sẽ mời đám cưới mình</p>
    </div>
</div>

<!-- Thống kê tổng hợp -->
<div class="form-row-2" style="margin-bottom:20px;">
    <a href="/weddings?tab=invited_me" style="text-decoration:none;color:inherit;display:block;padding:16px;border-radius:16px;background:var(--bg-surface,#fff);border:2px solid <?= !$isWillInvite ? '#2563eb' : 'var(--border-hairline,#e2e8f0)' ?>;">
        <div class="form-hint" style="font-weight:600;">Đã mời đám cưới mình</div>
        <div style="font-size:22px;font-weight:700;margin:4px 0;"><?= (int) ($stats['invited_me_count'] ?? 0) ?> đám</div>
        <div class="form-hint">Tổng tiền đã mừng: <strong><?= number_format((float) ($stats['invited_me_total_gift'] ?? 0), 0, ',', '.') ?>₫</strong></div>
    </a>
    <a href="/weddings?tab=will_invite" style="text-decoration:none;color:inherit;display:block;padding:16px;border-radius:16px;background:var(--bg-surface,#fff);border:2px solid <?= $isWillInvite ? '#2563eb' : 'var(--border-hairline,#e2e8f0)' ?>;">
        <div class="form-hint" style="font-weight:600;">Sẽ mời đám cưới mình</div>
        <div style="font-size:22px;font-weight:700;margin:4px 0;"><?= (int) ($stats['will_invite_count'] ?? 0) ?> người <span style="font-size:14px;font-weight:500;color:var(--text-secondary);">(<?= (int) ($stats['will_invite_total_guests'] ?? 0) ?> khách)</span></div>
        <div class="form-hint">
            Đã gửi thiệp: <strong><?= (int) ($stats['will_invite_cards_sent'] ?? 0) ?></strong>
            · Xác nhận: <strong><?= (int) ($stats['will_invite_confirmed'] ?? 0) ?></strong>
            <?php if (($stats['will_invite_total_gift'] ?? 0) > 0): ?>
                · Đã nhận mừng: <strong><?= number_format((float) $stats['will_invite_total_gift'], 0, ',', '.') ?>₫</strong>
            <?php endif; ?>
        </div>
    </a>
</div>

<!-- Tabs + Tìm kiếm -->
<div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;justify-content:space-between;margin-bottom:16px;">
    <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="/weddings?tab=invited_me" class="btn<?= !$isWillInvite ? ' btn-primary' : '' ?>">Đã mời cưới mình (<?= (int) ($stats['invited_me_count'] ?? 0) ?>)</a>
        <a href="/weddings?tab=will_invite" class="btn<?= $isWillInvite ? ' btn-primary' : '' ?>">Sẽ mời cưới mình (<?= (int) ($stats['will_invite_count'] ?? 0) ?>)</a>
    </div>
    <form method="GET" action="/weddings" style="display:flex;gap:8px;flex:1;max-width:360px;">
        <input type="hidden" name="tab" value="<?= $view->ea($activeTab) ?>">
        <input class="form-input" type="search" name="q" value="<?= $view->ea($q) ?>" placeholder="Tìm theo tên, địa điểm, ghi chú...">
        <button type="submit" class="btn">Tìm</button>
    </form>
</div>

<!-- Danh sách -->
<ul class="flat-list" style="margin-bottom:28px;">
    <?php if ($entries === []): ?>
        <li class="flat-list-item">
            <span class="form-hint">
                <?= $isWillInvite ? 'Chưa có ai trong danh sách sẽ mời đám cưới.' : 'Chưa có ai trong danh sách đã mời đám cưới mình.' ?>
            </span>
        </li>
    <?php else: ?>
        <?php foreach ($entries as $e): ?>
            <?php
            $grpLabel = $groups[$e['relationship_group'] ?? 'other'] ?? '';
            $stLabel = $currentStatuses[$e['status'] ?? ''] ?? (string) ($e['status'] ?? '');
            ?>
            <li class="flat-list-item" style="flex-direction:column;align-items:stretch;gap:10px;">
                <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;flex-wrap:wrap;">
                    <div style="min-width:0;flex:1;">
                        <div style="font-weight:700;font-size:15px;display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                            <span><?= $view->e($e['person_name']) ?></span>
                            <?php if ($grpLabel !== ''): ?>
                                <span class="pill pill-cat" style="font-size:11px;padding:2px 8px;"><?= $view->e($grpLabel) ?></span>
                            <?php endif; ?>
                            <span class="pill pill-status" style="font-size:11px;padding:2px 8px;"><?= $view->e($stLabel) ?></span>
                            <?php if ($isWillInvite && (int) ($e['guest_count'] ?? 1) > 1): ?>
                                <span class="form-hint">· <?= (int) $e['guest_count'] ?> khách</span>
                            <?php endif; ?>
                        </div>
                        <div class="form-hint" style="margin-top:4px;">
                            <?php if (!empty($e['wedding_date'])): ?>📅 <?= $view->e($e['wedding_date']) ?> · <?php endif; ?>
                            <?php if (!empty($e['location_text'])): ?>📍 <?= $view->e($e['location_text']) ?> · <?php endif; ?>
                            <?php if (!empty($e['phone'])): ?>
                                <a href="tel:<?= $view->ea(preg_replace('/[^0-9+]/', '', (string) $e['phone'])) ?>" style="color:var(--accent-primary);">📞 <?= $view->e($e['phone']) ?></a> ·
                            <?php endif; ?>
                            <?= $view->e($e['notes'] ?? '') ?>
                        </div>
                    </div>
                    <?php if (!empty($e['gift_amount'])): ?>
                        <div style="font-weight:700;color:#15803d;white-space:nowrap;">
                            <?= number_format((float) $e['gift_amount'], 0, ',', '.') ?>₫
                        </div>
                    <?php endif; ?>
                </div>

                <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
                    <form method="POST" action="/weddings/<?= $view->ea($e['public_id']) ?>/status" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;margin:0;">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <input type="hidden" name="tab" value="<?= $view->ea($activeTab) ?>">
                        <select name="status" class="filter-chip-select" aria-label="Đổi trạng thái">
                            <?php foreach ($currentStatuses as $code => $lbl): ?>
                                <option value="<?= $view->ea($code) ?>"<?= ($e['status'] ?? '') === $code ? ' selected' : '' ?>><?= $view->e($lbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn" style="padding:4px 10px;font-size:12px;min-height:32px;">Cập nhật</button>
                    </form>

                    <?php if (!$isWillInvite): ?>
                        <form method="POST" action="/weddings/<?= $view->ea($e['public_id']) ?>/copy-invite" style="margin:0;">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <button type="submit" class="btn" style="padding:4px 10px;font-size:12px;min-height:32px;">→ Thêm vào DS mời lại</button>
                        </form>
                    <?php endif; ?>

                    <form method="POST" action="/weddings/<?= $view->ea($e['public_id']) ?>/delete" style="margin:0;margin-left:auto;">
                        <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                        <input type="hidden" name="tab" value="<?= $view->ea($activeTab) ?>">
                        <button type="submit" class="btn btn-danger" style="padding:4px 10px;font-size:12px;min-height:32px;">Xóa</button>
                    </form>
                </div>
            </li>
        <?php endforeach; ?>
    <?php endif; ?>
</ul>

<!-- Form thêm mới -->
<h2 class="section-heading">
    <?= $isWillInvite ? '+ Thêm người sẽ mời đám cưới mình' : '+ Thêm người đã mời đám cưới mình' ?>
</h2>
<form method="POST" action="/weddings" class="form-stack">
    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
    <input type="hidden" name="entry_type" value="<?= $view->ea($activeTab) ?>">

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="w_name"><?= $isWillInvite ? 'Tên khách mời *' : 'Tên người mời (chú rể / cô dâu) *' ?></label>
            <input class="form-input" id="w_name" name="person_name" type="text" required maxlength="150" placeholder="Ví dụ: Trần Văn Hùng (lớp ĐH)">
        </div>
        <div class="form-group">
            <label class="form-label" for="w_group">Nhóm quan hệ</label>
            <select class="form-select" id="w_group" name="relationship_group">
                <?php foreach ($groups as $code => $lbl): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row-2">
        <div class="form-group">
            <label class="form-label" for="w_phone">Số điện thoại</label>
            <input class="form-input" id="w_phone" name="phone" type="tel" maxlength="40" placeholder="09xx xxx xxx">
        </div>
        <div class="form-group">
            <label class="form-label" for="w_status">Trạng thái</label>
            <select class="form-select" id="w_status" name="status">
                <?php foreach ($currentStatuses as $code => $lbl): ?>
                    <option value="<?= $view->ea($code) ?>"><?= $view->e($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="form-row-2">
        <?php if (!$isWillInvite): ?>
            <div class="form-group">
                <label class="form-label" for="w_date">Ngày đám cưới</label>
                <input class="form-input" id="w_date" name="wedding_date" type="date">
            </div>
            <div class="form-group">
                <label class="form-label" for="w_gift">Tiền đã mừng (VND)</label>
                <input class="form-input" id="w_gift" name="gift_amount" type="number" min="0" step="50000" placeholder="500000">
            </div>
        <?php else: ?>
            <div class="form-group">
                <label class="form-label" for="w_guests">Số khách đi cùng (bao gồm người mời)</label>
                <input class="form-input" id="w_guests" name="guest_count" type="number" min="1" max="20" value="1">
            </div>
            <div class="form-group">
                <label class="form-label" for="w_gift">Tiền họ mừng lại (VND — điền sau cưới nếu cần)</label>
                <input class="form-input" id="w_gift" name="gift_amount" type="number" min="0" step="50000" placeholder="Để trống nếu chưa cưới">
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$isWillInvite): ?>
        <div class="form-group">
            <label class="form-label" for="w_loc">Địa điểm tổ chức</label>
            <input class="form-input" id="w_loc" name="location_text" type="text" maxlength="200" placeholder="Ví dụ: Nhà hàng Hải Đăng Plaza / Tư gia nhà trai">
        </div>
    <?php endif; ?>

    <div class="form-group">
        <label class="form-label" for="w_notes">Ghi chú</label>
        <textarea class="form-input" id="w_notes" name="notes" rows="2" maxlength="2000" placeholder="<?= $isWillInvite ? 'Ví dụ: Gửi thiệp online hay giấy, xếp bàn nhóm ĐH, ăn chay...' : 'Ví dụ: Đi cùng nhóm lớp, nhớ mời lại khi mình cưới...' ?>"></textarea>
    </div>

    <div><button type="submit" class="btn btn-primary"><?= $isWillInvite ? '+ Thêm vào danh sách mời cưới' : '+ Lưu đám cưới đã mời mình' ?></button></div>
</form>
