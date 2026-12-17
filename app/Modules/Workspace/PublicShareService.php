<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Plan\PlanService;
use App\Support\Str;
use RuntimeException;

/**
 * Quản lý chia sẻ công khai (Public Link) và chia sẻ riêng tư theo từng tài khoản
 * cho Địa điểm (place), Kế hoạch đi chơi (plan) và Kỷ niệm (memory).
 */
final class PublicShareService
{
    public const SHAREABLE_TYPES = ['place', 'plan', 'memory'];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit,
        private readonly string $privateMediaRoot
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findResourceByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM resources WHERE public_id = :pub AND deleted_at IS NULL LIMIT 1',
            ['pub' => $publicId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getActiveLink(int $resourceId): ?array
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->fetchOne(
            'SELECT * FROM public_share_links
             WHERE resource_id = :rid
               AND revoked_at IS NULL
               AND (expires_at IS NULL OR expires_at > :now)
             ORDER BY id DESC
             LIMIT 1',
            ['rid' => $resourceId, 'now' => $now]
        );
    }

    /**
     * Tạo mới hoặc trả về link công khai đang hoạt động (chỉ chủ sở hữu hoặc người có quyền share).
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function createOrGetPublicLink(array $actor, int $resourceId, ?Request $request = null): array
    {
        $res = $this->assertCanManageShare($actor, $resourceId);
        if (!in_array((string) $res['resource_type'], self::SHAREABLE_TYPES, true)) {
            throw new RuntimeException('Loại tài nguyên này không hỗ trợ tạo link công khai.');
        }

        $existing = $this->getActiveLink($resourceId);
        if ($existing !== null) {
            return $existing;
        }

        $token = Str::randomHex(24); // 48 ký tự hex ngẫu nhiên an toàn
        $now = gmdate('Y-m-d H:i:s');

        $this->db->execute(
            'INSERT INTO public_share_links (resource_id, token, created_by, view_count, created_at)
             VALUES (:rid, :tok, :uid, 0, :now)',
            ['rid' => $resourceId, 'tok' => $token, 'uid' => (int) $actor['id'], 'now' => $now]
        );

        $this->audit->log((int) $actor['id'], 'share.public_link_created', 'resource', $resourceId, (int) $res['workspace_id'], 'success', $request);
        return (array) $this->getActiveLink($resourceId);
    }

    /**
     * Xóa / thu hồi link công khai ngay lập tức.
     *
     * @param array<string, mixed> $actor
     */
    public function revokePublicLink(array $actor, int $resourceId, ?Request $request = null): void
    {
        $res = $this->assertCanManageShare($actor, $resourceId);
        $this->db->execute(
            'UPDATE public_share_links SET revoked_at = :now WHERE resource_id = :rid AND revoked_at IS NULL',
            ['now' => gmdate('Y-m-d H:i:s'), 'rid' => $resourceId]
        );

        $this->audit->log((int) $actor['id'], 'share.public_link_revoked', 'resource', $resourceId, (int) $res['workspace_id'], 'success', $request);
    }

    /**
     * Đổi chế độ riêng tư: 'private' (chỉ chủ sở hữu & tài khoản được thêm) hoặc 'workspace' (không gian chung).
     *
     * @param array<string, mixed> $actor
     */
    public function setVisibility(array $actor, int $resourceId, string $visibility, ?Request $request = null): void
    {
        $res = $this->assertCanManageShare($actor, $resourceId);
        if (!in_array($visibility, ['private', 'workspace'], true)) {
            throw new RuntimeException('Chế độ riêng tư không hợp lệ.');
        }

        $this->db->execute(
            'UPDATE resources SET visibility = :vis, updated_at = :now WHERE id = :rid',
            ['vis' => $visibility, 'now' => gmdate('Y-m-d H:i:s'), 'rid' => $resourceId]
        );

        $this->audit->log((int) $actor['id'], 'share.visibility_changed', 'resource', $resourceId, (int) $res['workspace_id'], 'success', $request, [
            'visibility' => $visibility,
        ]);
    }

    /**
     * Danh sách tài khoản đang được cấp quyền xem/sửa trực tiếp trên tài nguyên.
     *
     * @return list<array<string, mixed>>
     */
    public function listSharedUsers(int $resourceId): array
    {
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->fetchAll(
            "SELECT rp.id, rp.user_id, rp.permissions_json, rp.created_at, u.display_name, u.email
             FROM resource_permissions rp
             INNER JOIN users u ON u.id = rp.user_id
             WHERE rp.resource_id = :rid
               AND rp.revoked_at IS NULL
               AND (rp.expires_at IS NULL OR rp.expires_at > :now)
               AND u.deleted_at IS NULL
             ORDER BY rp.id DESC",
            ['rid' => $resourceId, 'now' => $now]
        );
    }

    /**
     * Thêm tài khoản theo email vào quyền xem riêng tư cho Địa điểm / Kế hoạch / Kỷ niệm.
     *
     * @param array<string, mixed> $actor
     */
    public function grantByEmail(array $actor, int $resourceId, string $email, string $level = 'view', ?Request $request = null): void
    {
        $res = $this->assertCanManageShare($actor, $resourceId);
        $cleanEmail = strtolower(trim($email));
        if (filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Địa chỉ email không hợp lệ.');
        }

        $target = $this->db->fetchOne(
            "SELECT id, display_name, email FROM users WHERE LOWER(email) = :e AND deleted_at IS NULL AND status = 'active' LIMIT 1",
            ['e' => $cleanEmail]
        );
        if ($target === null) {
            throw new RuntimeException('Không tìm thấy tài khoản đang hoạt động với email này (người đó cần đăng nhập hệ thống ít nhất 1 lần).');
        }
        if ((int) $target['id'] === (int) $actor['id'] || (int) $target['id'] === (int) $res['owner_id']) {
            throw new RuntimeException('Tài khoản này đã là chủ sở hữu của tài nguyên.');
        }

        $perms = $level === 'update' ? ['view', 'update'] : ['view'];
        $this->sharing->grantToUser($actor, $resourceId, (int) $target['id'], $perms, null, $request);
    }

    /**
     * Gỡ quyền xem riêng tư của một tài khoản.
     *
     * @param array<string, mixed> $actor
     */
    public function revokeUser(array $actor, int $resourceId, int $targetUserId, ?Request $request = null): void
    {
        $this->assertCanManageShare($actor, $resourceId);
        $this->sharing->revokeFromUser($actor, $resourceId, $targetUserId, $request);
    }

    /**
     * Giải mã token công khai (không cần đăng nhập) và trả về dữ liệu chỉ-đọc an toàn.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePublicToken(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32,64}$/', $token) !== 1) {
            return null;
        }

        $now = gmdate('Y-m-d H:i:s');
        $link = $this->db->fetchOne(
            'SELECT l.*, r.resource_type, r.owner_id, r.public_id AS resource_public_id, u.display_name AS owner_name
             FROM public_share_links l
             INNER JOIN resources r ON r.id = l.resource_id
             INNER JOIN users u ON u.id = r.owner_id
             WHERE l.token = :tok
               AND l.revoked_at IS NULL
               AND (l.expires_at IS NULL OR l.expires_at > :now)
               AND r.deleted_at IS NULL
             LIMIT 1',
            ['tok' => $token, 'now' => $now]
        );
        if ($link === null) {
            return null;
        }

        $resourceId = (int) $link['resource_id'];
        $type = (string) $link['resource_type'];

        $payload = match ($type) {
            'place' => $this->loadPublicPlace($resourceId),
            'plan' => $this->loadPublicPlan($resourceId),
            'memory' => $this->loadPublicMemory($resourceId),
            default => null,
        };
        if ($payload === null) {
            return null;
        }

        $this->db->execute('UPDATE public_share_links SET view_count = view_count + 1 WHERE id = :id', ['id' => (int) $link['id']]);

        return [
            'token' => $token,
            'type' => $type,
            'owner_name' => (string) $link['owner_name'],
            'view_count' => ((int) $link['view_count']) + 1,
            'item' => $payload,
        ];
    }

    /**
     * Phục vụ tệp ảnh/video đính kèm trên link công khai (chỉ đúng media thuộc resource đang share public).
     *
     * @return array{path: string, mime_type: string}|null
     */
    public function resolvePublicMedia(string $token, string $mediaPublicId, bool $thumbnail = false): ?array
    {
        if (preg_match('/^[a-f0-9]{32,64}$/', $token) !== 1) {
            return null;
        }

        $now = gmdate('Y-m-d H:i:s');
        $row = $this->db->fetchOne(
            'SELECT mf.storage_path, mf.thumbnail_path, mf.mime_type
             FROM public_share_links l
             INNER JOIN resources r ON r.id = l.resource_id
             INNER JOIN media_attachments ma ON ma.resource_id = l.resource_id
             INNER JOIN media_files mf ON mf.id = ma.media_id
             WHERE l.token = :tok
               AND l.revoked_at IS NULL
               AND (l.expires_at IS NULL OR l.expires_at > :now)
               AND r.deleted_at IS NULL
               AND mf.public_id = :mpub
               AND mf.deleted_at IS NULL
             LIMIT 1',
            ['tok' => $token, 'now' => $now, 'mpub' => $mediaPublicId]
        );
        if ($row === null) {
            return null;
        }

        $rel = ($thumbnail && !empty($row['thumbnail_path'])) ? (string) $row['thumbnail_path'] : (string) $row['storage_path'];
        $cleanRel = str_replace(['..', '\\'], ['', '/'], ltrim($rel, '/'));
        $absPath = rtrim($this->privateMediaRoot, '/\\') . '/' . $cleanRel;
        if (!is_file($absPath)) {
            return null;
        }

        return [
            'path' => $absPath,
            'mime_type' => (string) $row['mime_type'],
        ];
    }

    /**
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    private function assertCanManageShare(array $actor, int $resourceId): array
    {
        $res = $this->db->fetchOne('SELECT * FROM resources WHERE id = :id AND deleted_at IS NULL LIMIT 1', ['id' => $resourceId]);
        if ($res === null) {
            throw new RuntimeException('Không tìm thấy tài nguyên.');
        }

        $actorId = (int) $actor['id'];
        $isOwner = ((int) $res['owner_id']) === $actorId;
        if (!$isOwner && !$this->authz->canResource($actor, $resourceId, 'share')) {
            throw new AuthorizationException('Chỉ chủ sở hữu hoặc người có quyền chia sẻ mới được thay đổi thiết lập này.');
        }

        return $res;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadPublicPlace(int $resourceId): ?array
    {
        $place = $this->db->fetchOne(
            'SELECT p.id, p.name, p.address_detail, p.latitude, p.longitude, p.google_maps_url, p.website_url, p.phone,
                    p.price_range, p.personal_rating, p.short_description, p.detailed_notes, p.visit_status, p.business_status,
                    c.name AS category_name, prov.name AS province_name, area.name AS area_name
             FROM places p
             LEFT JOIN place_categories c ON c.id = p.primary_category_id
             LEFT JOIN regions prov ON prov.id = p.province_region_id
             LEFT JOIN regions area ON area.id = p.area_region_id
             WHERE p.resource_id = :rid AND p.deleted_at IS NULL
             LIMIT 1',
            ['rid' => $resourceId]
        );
        if ($place === null) {
            return null;
        }

        $place['media'] = $this->db->fetchAll(
            'SELECT mf.public_id, mf.original_name, mf.mime_type, mf.width, mf.height
             FROM media_attachments ma
             INNER JOIN media_files mf ON mf.id = ma.media_id
             WHERE ma.resource_id = :rid AND mf.deleted_at IS NULL
             ORDER BY ma.sort_order ASC, mf.id DESC',
            ['rid' => $resourceId]
        );

        return $place;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadPublicPlan(int $resourceId): ?array
    {
        $plan = $this->db->fetchOne(
            'SELECT p.id, p.plan_type, p.title, p.description, p.start_date, p.start_time, p.end_date,
                    p.budget_amount, p.currency, p.transport_notes, p.status
             FROM plans p
             WHERE p.resource_id = :rid AND p.deleted_at IS NULL
             LIMIT 1',
            ['rid' => $resourceId]
        );
        if ($plan === null) {
            return null;
        }

        $plan['duration_label'] = PlanService::durationLabel($plan);
        $plan['itinerary'] = $this->db->fetchAll(
            "SELECT day_number, title, start_time, end_time, estimated_cost, notes, place_snapshot_json
             FROM plan_itinerary_items
             WHERE plan_id = :pid
             ORDER BY day_number ASC, COALESCE(start_time, '23:59:59') ASC, sort_order ASC, id ASC",
            ['pid' => (int) $plan['id']]
        );
        $plan['members_count'] = (int) (($this->db->fetchOne('SELECT COUNT(*) AS c FROM plan_members WHERE plan_id = :pid', ['pid' => (int) $plan['id']]) ?: ['c' => 1])['c'] ?? 1);

        return $plan;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadPublicMemory(int $resourceId): ?array
    {
        $memory = $this->db->fetchOne(
            'SELECT m.id, m.title, m.content, m.memory_date, m.mood, m.location_text
             FROM memories m
             WHERE m.resource_id = :rid AND m.deleted_at IS NULL
             LIMIT 1',
            ['rid' => $resourceId]
        );
        if ($memory === null) {
            return null;
        }

        $memory['media'] = $this->db->fetchAll(
            'SELECT mf.public_id, mf.original_name, mf.mime_type, mf.width, mf.height
             FROM media_attachments ma
             INNER JOIN media_files mf ON mf.id = ma.media_id
             WHERE ma.resource_id = :rid AND mf.deleted_at IS NULL
             ORDER BY ma.sort_order ASC, mf.id DESC',
            ['rid' => $resourceId]
        );

        return $memory;
    }
}
