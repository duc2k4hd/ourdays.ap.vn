<?php
/**
 * Bảng quản lý Chia sẻ công khai (Public Link) & Quyền riêng tư theo tài khoản.
 *
 * Biến truyền vào trước khi include:
 * @var App\Core\View $view
 * @var string $shareResourcePublicId
 * @var string $shareVisibility  ('private'|'workspace')
 * @var string $shareRedirectTo
 * @var array<string, mixed>|null $publicShareLink
 * @var list<array<string, mixed>> $sharedUsers
 * @var string $appUrl
 * @var string $csrfToken
 */
$shareVisibility = $shareVisibility ?? 'private';
$publicShareLink = $publicShareLink ?? null;
$sharedUsers = $sharedUsers ?? [];
$publicFullUrl = is_array($publicShareLink) && !empty($publicShareLink['token'])
    ? rtrim((string) ($appUrl ?? 'https://ourdays.ap.vn'), '/') . '/s/' . (string) $publicShareLink['token']
    : null;
?>
<section style="margin-top:28px;margin-bottom:28px;padding:18px;border:1px solid var(--border);border-radius:12px;background:var(--surface, #fff);">
    <h2 class="section-heading" style="margin-top:0;">Chia sẻ &amp; Quyền riêng tư</h2>

    <!-- 1. Chế độ riêng tư -->
    <div style="margin-bottom:18px;padding-bottom:16px;border-bottom:1px solid var(--border);">
        <div class="form-label" style="margin-bottom:6px;">Chế độ hiển thị nội bộ</div>
        <form method="POST" action="/share/resource/<?= $view->ea($shareResourcePublicId) ?>/visibility" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <input type="hidden" name="redirect_to" value="<?= $view->ea($shareRedirectTo) ?>">
            <select name="visibility" class="form-select" style="max-width:360px;">
                <option value="private"<?= $shareVisibility === 'private' ? ' selected' : '' ?>>Riêng tư — Chỉ bạn và tài khoản được thêm mới xem được</option>
                <option value="workspace"<?= $shareVisibility === 'workspace' ? ' selected' : '' ?>>Không gian chung — Thành viên trong không gian đều xem được</option>
            </select>
            <button type="submit" class="btn">Lưu chế độ</button>
        </form>
    </div>

    <!-- 2. Link công khai (Public Link ai cũng xem được) -->
    <div style="margin-bottom:18px;padding-bottom:16px;border-bottom:1px solid var(--border);">
        <div class="form-label" style="margin-bottom:6px;">Link công khai (ai có link đều xem được, không cần đăng nhập)</div>
        <?php if ($publicFullUrl !== null): ?>
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin-bottom:8px;">
                <input type="text" class="form-input" readonly value="<?= $view->ea($publicFullUrl) ?>" style="flex:1;min-width:260px;">
                <a href="<?= $view->ea($publicFullUrl) ?>" target="_blank" rel="noopener" class="btn">Mở link</a>
                <form method="POST" action="/share/resource/<?= $view->ea($shareResourcePublicId) ?>/public-link/revoke" style="margin:0;">
                    <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                    <input type="hidden" name="redirect_to" value="<?= $view->ea($shareRedirectTo) ?>">
                    <button type="submit" class="btn btn-danger">Xóa link công khai</button>
                </form>
            </div>
            <div class="form-hint">
                Trạng thái: Đang công khai · Lượt xem: <?= (int) ($publicShareLink['view_count'] ?? 0) ?> · Bạn có thể bấm "Xóa link công khai" bất cứ lúc nào để vô hiệu hóa ngay lập tức.
            </div>
        <?php else: ?>
            <form method="POST" action="/share/resource/<?= $view->ea($shareResourcePublicId) ?>/public-link" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
                <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                <input type="hidden" name="redirect_to" value="<?= $view->ea($shareRedirectTo) ?>">
                <button type="submit" class="btn btn-primary">+ Tạo link công khai</button>
                <span class="form-hint">Chưa có link công khai. Chỉ bạn mới có thể tạo hoặc xóa link.</span>
            </form>
        <?php endif; ?>
    </div>

    <!-- 3. Thêm tài khoản được phép xem riêng tư -->
    <div>
        <div class="form-label" style="margin-bottom:6px;">Tài khoản được cấp quyền xem riêng tư (<?= count($sharedUsers) ?>)</div>
        <?php if ($sharedUsers !== []): ?>
            <ul class="flat-list" style="margin-bottom:12px;">
                <?php foreach ($sharedUsers as $su): ?>
                    <?php
                    $perms = json_decode((string) ($su['permissions_json'] ?? '[]'), true);
                    $canEdit = is_array($perms) && in_array('update', $perms, true);
                    ?>
                    <li class="flat-list-item">
                        <div>
                            <strong><?= $view->e($su['display_name']) ?></strong>
                            <span class="form-hint"> · <?= $view->e($su['email']) ?> · <?= $canEdit ? 'Xem &amp; Chỉnh sửa' : 'Chỉ xem' ?></span>
                        </div>
                        <form method="POST" action="/share/resource/<?= $view->ea($shareResourcePublicId) ?>/users/<?= (int) $su['user_id'] ?>/revoke" style="margin:0;">
                            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
                            <input type="hidden" name="redirect_to" value="<?= $view->ea($shareRedirectTo) ?>">
                            <button type="submit" class="btn btn-danger" style="padding:4px 10px;font-size:12px;">Gỡ quyền</button>
                        </form>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="form-hint" style="margin:0 0 10px;">Chưa thêm tài khoản riêng lẻ nào.</p>
        <?php endif; ?>

        <form method="POST" action="/share/resource/<?= $view->ea($shareResourcePublicId) ?>/users" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
            <input type="hidden" name="_csrf" value="<?= $view->ea($csrfToken ?? '') ?>">
            <input type="hidden" name="redirect_to" value="<?= $view->ea($shareRedirectTo) ?>">
            <input type="email" name="email" class="form-input" placeholder="Nhập email tài khoản cần thêm..." required style="max-width:280px;">
            <select name="access_level" class="form-select" style="max-width:180px;">
                <option value="view">Chỉ xem</option>
                <option value="update">Xem &amp; Chỉnh sửa</option>
            </select>
            <button type="submit" class="btn">+ Thêm tài khoản</button>
        </form>
    </div>
</section>
