<?php

declare(strict_types=1);

namespace App\Modules\Content;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\ConflictException;
use App\Modules\Plan\PlanService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Money;
use App\Support\Str;
use RuntimeException;

final class ContentService
{
    public const WISHLIST_STATUSES = [
        'not_started' => 'Chưa bắt đầu',
        'in_progress' => 'Đang thực hiện',
        'completed' => 'Hoàn thành',
        'postponed' => 'Tạm hoãn',
        'cancelled' => 'Đã hủy',
    ];

    public const GIFT_STATUSES = [
        'idea' => 'Ý tưởng',
        'considering' => 'Đang cân nhắc',
        'prepared' => 'Đã chuẩn bị',
        'gifted' => 'Đã tặng',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly PlanService $plans,
        private readonly AuditLogger $audit
    ) {
    }

    // ==================== MEMORIES & ON THIS DAY ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listMemories(int $userId, ?int $workspaceId = null, bool $onThisDayOnly = false, ?string $todayYmd = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'm.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'm.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }
        if ($onThisDayOnly) {
            $ref = $todayYmd ?? date('Y-m-d');
            $where[] = 'm.memory_month = :mm AND m.memory_day = :md AND m.memory_date < :ref_date';
            $params['mm'] = (int) substr($ref, 5, 2);
            $params['md'] = (int) substr($ref, 8, 2);
            $params['ref_date'] = $ref;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT m.*, r.public_id, r.visibility, r.owner_id, w.name AS workspace_name
             FROM memories m
             INNER JOIN resources r ON r.id = m.resource_id
             INNER JOIN workspaces w ON w.id = m.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = m.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = m.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY m.memory_date DESC, m.id DESC',
            $params
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findMemoryByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT m.*, r.public_id, r.owner_id, r.visibility, w.name AS workspace_name
             FROM memories m
             INNER JOIN resources r ON r.id = m.resource_id
             INNER JOIN workspaces w ON w.id = m.workspace_id
             WHERE r.public_id = :pub AND m.deleted_at IS NULL AND r.deleted_at IS NULL
             LIMIT 1',
            ['pub' => $publicId]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMediaForResource(int $resourceId): array
    {
        return $this->db->fetchAll(
            'SELECT mf.id, mf.public_id, mf.original_name, mf.mime_type, mf.width, mf.height, ma.attachment_role
             FROM media_attachments ma
             INNER JOIN media_files mf ON mf.id = ma.media_id
             WHERE ma.resource_id = :rid AND mf.deleted_at IS NULL
             ORDER BY ma.sort_order ASC, mf.id DESC',
            ['rid' => $resourceId]
        );
    }

    /**
     * Nhật ký mặc định visibility = 'private' để không tự động hiển thị với người khác trong workspace chung.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createMemory(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo kỷ niệm trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $date = (string) ($input['memory_date'] ?? date('Y-m-d'));
        $rawVis = (string) ($input['visibility'] ?? 'private');
        $visibility = in_array($rawVis, ['private', 'workspace'], true) ? $rawVis : 'private';
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $date, $visibility, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'memory', $visibility, $title);
            $db->execute(
                'INSERT INTO memories (resource_id, workspace_id, title, normalized_title, content, memory_date, memory_month, memory_day, mood, location_text, related_people, is_favorite, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :title, :ntitle, :content, :mdate, :mm, :md, :mood, :loc, :people, 0, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'content' => !empty($input['content']) ? trim((string) $input['content']) : null,
                    'mdate' => $date,
                    'mm' => (int) substr($date, 5, 2),
                    'md' => (int) substr($date, 8, 2),
                    'mood' => !empty($input['mood']) ? trim((string) $input['mood']) : null,
                    'loc' => !empty($input['location_text']) ? trim((string) $input['location_text']) : null,
                    'people' => !empty($input['related_people']) ? trim((string) $input['related_people']) : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'memory.created', 'memory', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    // ==================== NOTES (MARKDOWN + VERSIONING + OPTIMISTIC LOCK) ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listNotes(int $userId, ?int $workspaceId = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'n.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'n.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT n.*, r.public_id, w.name AS workspace_name
             FROM notes n
             INNER JOIN resources r ON r.id = n.resource_id
             INNER JOIN workspaces w ON w.id = n.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = n.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = n.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY n.is_pinned DESC, n.updated_at DESC, n.id DESC',
            $params
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findNoteByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT n.*, r.public_id, r.owner_id, r.visibility, w.name AS workspace_name
             FROM notes n
             INNER JOIN resources r ON r.id = n.resource_id
             INNER JOIN workspaces w ON w.id = n.workspace_id
             WHERE r.public_id = :pub AND n.deleted_at IS NULL AND r.deleted_at IS NULL
             LIMIT 1',
            ['pub' => $publicId]
        );
    }

    /**
     * Tạo một resource ẩn cho ảnh chèn trong ghi chú để kiểm soát quyền xem theo workspace.
     *
     * @param array<string, mixed> $actor
     */
    public function registerNoteInlineMediaResource(array $actor, int $workspaceId): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tải ảnh trong không gian này.');
        }
        return $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'note_media', 'workspace', 'Ảnh ghi chú');
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int, public_id: string, version: int}
     */
    public function createNote(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo ghi chú.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $md = (string) ($input['content_markdown'] ?? '');
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $md, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'note', 'workspace', $title);
            $db->execute(
                'INSERT INTO notes (resource_id, workspace_id, title, normalized_title, content_markdown, folder_name, is_pinned, is_favorite, version, created_by, updated_by, created_at, updated_at)
                 VALUES (:rid, :wid, :title, :ntitle, :md, :folder, :pin, 0, 1, :uid, :uid2, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'md' => $md,
                    'folder' => !empty($input['folder_name']) ? trim((string) $input['folder_name']) : null,
                    'pin' => !empty($input['is_pinned']) ? 1 : 0,
                    'uid' => $actorId,
                    'uid2' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $nid = $db->lastInsertId();

            $db->execute(
                'INSERT INTO note_versions (note_id, version_number, title, content_markdown, edited_by, created_at)
                 VALUES (:nid, 1, :title, :md, :uid, :now)',
                ['nid' => $nid, 'title' => $title, 'md' => $md, 'uid' => $actorId, 'now' => $now]
            );

            $rRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return ['id' => $nid, 'resource_id' => $resourceId, 'public_id' => (string) ($rRow['public_id'] ?? ''), 'version' => 1];
        });

        $this->audit->log($actorId, 'note.created', 'note', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    /**
     * Cập nhật ghi chú có Optimistic Locking (không ghi đè thay đổi của người khác) & lưu lịch sử phiên bản.
     *
     * @param array<string, mixed> $actor
     */
    public function updateNote(array $actor, string $publicId, string $title, string $markdown, int $expectedVersion, ?Request $request = null): int
    {
        $note = $this->db->fetchOne(
            'SELECT n.* FROM notes n INNER JOIN resources r ON r.id = n.resource_id WHERE r.public_id = :pub AND n.deleted_at IS NULL LIMIT 1',
            ['pub' => $publicId]
        );
        if ($note === null || !$this->authz->canResource($actor, (int) $note['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền chỉnh sửa ghi chú này.');
        }

        if ((int) $note['version'] !== $expectedVersion) {
            throw new ConflictException('Ghi chú đã được người khác chỉnh sửa trước đó. Vui lòng tải lại để tránh mất dữ liệu.');
        }

        $actorId = (int) $actor['id'];
        $cleanTitle = trim($title);
        $newVersion = $expectedVersion + 1;
        $now = gmdate('Y-m-d H:i:s');

        $this->db->transaction(function (Database $db) use ($note, $cleanTitle, $markdown, $expectedVersion, $newVersion, $actorId, $now): void {
            $updated = $db->execute(
                'UPDATE notes SET title = :t, normalized_title = :nt, content_markdown = :md, version = :nv, updated_by = :uid, updated_at = :now
                 WHERE id = :id AND version = :ev',
                [
                    't' => $cleanTitle,
                    'nt' => Str::normalizeVietnamese($cleanTitle),
                    'md' => $markdown,
                    'nv' => $newVersion,
                    'uid' => $actorId,
                    'now' => $now,
                    'id' => (int) $note['id'],
                    'ev' => $expectedVersion,
                ]
            );
            if ($updated !== 1) {
                throw new ConflictException('Xung đột cập nhật đồng thời.');
            }

            $db->execute(
                'INSERT INTO note_versions (note_id, version_number, title, content_markdown, edited_by, created_at)
                 VALUES (:nid, :v, :t, :md, :uid, :now)',
                ['nid' => (int) $note['id'], 'v' => $newVersion, 't' => $cleanTitle, 'md' => $markdown, 'uid' => $actorId, 'now' => $now]
            );
            $db->execute('UPDATE resources SET title_snapshot = :t, updated_at = :now WHERE id = :rid', ['t' => $cleanTitle, 'now' => $now, 'rid' => (int) $note['resource_id']]);
        });

        $this->audit->log($actorId, 'note.updated', 'note', (int) $note['resource_id'], (int) $note['workspace_id'], 'success', $request);
        return $newVersion;
    }

    // ==================== WISHLIST & CONVERT TO PLAN ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listWishlist(int $userId, ?int $workspaceId = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'wi.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'wi.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT wi.*, r.public_id, w.name AS workspace_name
             FROM wishlist_items wi
             INNER JOIN resources r ON r.id = wi.resource_id
             INNER JOIN workspaces w ON w.id = wi.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = wi.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = wi.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY wi.priority DESC, wi.id DESC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int, public_id: string}
     */
    public function createWishlistItem(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm mục mong muốn.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $cost = isset($input['estimated_cost']) && trim((string) $input['estimated_cost']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['estimated_cost']))
            : null;
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $cost, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'wishlist', 'workspace', $title);
            $db->execute(
                'INSERT INTO wishlist_items (resource_id, workspace_id, title, normalized_title, category, description, priority, deadline, estimated_cost, progress, status, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :nt, :cat, :desc, :prio, :dead, :cost, 0, :st, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    't' => $title,
                    'nt' => Str::normalizeVietnamese($title),
                    'cat' => !empty($input['category']) ? trim((string) $input['category']) : 'experience',
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'prio' => max(1, min(3, (int) ($input['priority'] ?? 2))),
                    'dead' => !empty($input['deadline']) ? (string) $input['deadline'] : null,
                    'cost' => $cost,
                    'st' => 'not_started',
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $id = $db->lastInsertId();
            $rRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return ['id' => $id, 'resource_id' => $resourceId, 'public_id' => (string) ($rRow['public_id'] ?? '')];
        });

        $this->audit->log($actorId, 'wishlist.created', 'wishlist', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    /**
     * Chuyển trực tiếp một mục Wishlist thành Kế hoạch thực tế.
     *
     * @param array<string, mixed> $actor
     * @return array<string, mixed>
     */
    public function convertWishlistToPlan(array $actor, string $wishlistPublicId, ?Request $request = null): array
    {
        $item = $this->db->fetchOne(
            'SELECT wi.* FROM wishlist_items wi INNER JOIN resources r ON r.id = wi.resource_id WHERE r.public_id = :pub AND wi.deleted_at IS NULL LIMIT 1',
            ['pub' => $wishlistPublicId]
        );
        if ($item === null || !$this->authz->canResource($actor, (int) $item['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền chuyển mục mong muốn này thành kế hoạch.');
        }

        $plan = $this->plans->createPlan($actor, (int) $item['workspace_id'], [
            'title' => (string) $item['title'],
            'description' => $item['description'],
            'budget_amount' => $item['estimated_cost'],
            'status' => 'planning',
        ], $request);

        $this->db->execute(
            'UPDATE wishlist_items SET linked_plan_id = :plid, status = :st, updated_at = :now WHERE id = :id',
            ['plid' => (int) $plan['id'], 'st' => 'in_progress', 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $item['id']]
        );

        return $plan;
    }

    // ==================== GIFT IDEAS (ẨN KHỎI NGƯỜI NHẬN) ====================

    /**
     * Tuyệt đối ẩn ý tưởng quà tặng khỏi hidden_from_user_id (trừ khi chính họ là người tạo).
     *
     * @return list<array<string, mixed>>
     */
    public function listGiftIdeas(int $userId, ?int $workspaceId = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'g.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '(g.hidden_from_user_id IS NULL OR g.hidden_from_user_id <> :u_hide OR r.owner_id = :u_own)',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u_hide' => $userId, 'u_own' => $userId, 'u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'g.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT g.*, r.public_id, w.name AS workspace_name
             FROM gift_ideas g
             INNER JOIN resources r ON r.id = g.resource_id
             INNER JOIN workspaces w ON w.id = g.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = g.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = g.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY g.id DESC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createGiftIdea(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm ý tưởng quà tặng.');
        }

        $actorId = (int) $actor['id'];
        $name = trim((string) $input['gift_name']);
        $recipient = trim((string) $input['recipient_name']);
        $hiddenFrom = !empty($input['hidden_from_user_id']) ? (int) $input['hidden_from_user_id'] : null;
        $rawVis = (string) ($input['visibility'] ?? 'workspace');
        $visibility = in_array($rawVis, ['private', 'workspace'], true) ? $rawVis : 'workspace';
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $name, $recipient, $hiddenFrom, $visibility, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'gift', $visibility, $name);
            $db->execute(
                'INSERT INTO gift_ideas (resource_id, workspace_id, gift_name, recipient_name, hidden_from_user_id, occasion, price_range, notes, planned_date, status, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :gname, :rec, :hide, :occ, :price, :notes, :pdate, :st, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'gname' => $name,
                    'rec' => $recipient,
                    'hide' => $hiddenFrom,
                    'occ' => !empty($input['occasion']) ? trim((string) $input['occasion']) : null,
                    'price' => !empty($input['price_range']) ? trim((string) $input['price_range']) : null,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'pdate' => !empty($input['planned_date']) ? (string) $input['planned_date'] : null,
                    'st' => 'idea',
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'gift.created', 'gift', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    // ==================== COLLECTIONS (KIỂM TRA QUYỀN TỪNG MỤC CON) ====================

    /**
     * @param array<string, mixed> $actor
     * @return list<array<string, mixed>>
     */
    public function listCollections(array $actor, ?int $workspaceId = null): array
    {
        $userId = (int) $actor['id'];
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'c.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'c.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $cols = $this->db->fetchAll(
            "SELECT DISTINCT c.*, r.public_id, w.name AS workspace_name
             FROM collections c
             INNER JOIN resources r ON r.id = c.resource_id
             INNER JOIN workspaces w ON w.id = c.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = c.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = c.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY c.is_pinned DESC, c.id DESC',
            $params
        );

        foreach ($cols as &$col) {
            $col['visible_item_count'] = count($this->listAuthorizedCollectionItems($actor, (int) $col['id']));
        }
        unset($col);

        return $cols;
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{id: int, resource_id: int, public_id: string}
     */
    public function createCollection(array $actor, int $workspaceId, string $name, ?string $description = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo bộ sưu tập.');
        }

        $actorId = (int) $actor['id'];
        $cleanName = trim($name);
        $now = gmdate('Y-m-d H:i:s');

        return $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $cleanName, $description, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'collection', 'workspace', $cleanName);
            $db->execute(
                'INSERT INTO collections (resource_id, workspace_id, name, normalized_name, description, is_pinned, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :n, :nn, :d, 0, :uid, :c, :u)',
                ['rid' => $resourceId, 'wid' => $workspaceId, 'n' => $cleanName, 'nn' => Str::normalizeVietnamese($cleanName), 'd' => $description, 'uid' => $actorId, 'c' => $now, 'u' => $now]
            );
            $cid = $db->lastInsertId();
            $rRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return ['id' => $cid, 'resource_id' => $resourceId, 'public_id' => (string) ($rRow['public_id'] ?? '')];
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function addItemToCollection(array $actor, int $collectionId, int $itemResourceId): void
    {
        $col = $this->db->fetchOne('SELECT id, resource_id FROM collections WHERE id = :id AND deleted_at IS NULL', ['id' => $collectionId]);
        if ($col === null || !$this->authz->canResource($actor, (int) $col['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền thêm mục vào bộ sưu tập này.');
        }
        if (!$this->authz->canResource($actor, $itemResourceId, 'view')) {
            throw new AuthorizationException('Bạn không có quyền truy cập tài nguyên này để thêm vào bộ sưu tập.');
        }

        $exists = $this->db->fetchOne('SELECT id FROM collection_items WHERE collection_id = :cid AND resource_id = :rid', ['cid' => $collectionId, 'rid' => $itemResourceId]);
        if ($exists === null) {
            $this->db->execute(
                'INSERT INTO collection_items (collection_id, resource_id, sort_order, added_by, created_at) VALUES (:cid, :rid, 0, :uid, :now)',
                ['cid' => $collectionId, 'rid' => $itemResourceId, 'uid' => (int) $actor['id'], 'now' => gmdate('Y-m-d H:i:s')]
            );
        }
    }

    /**
     * Chỉ trả về các mục trong bộ sưu tập mà $actor thực sự có quyền 'view' trên từng tài nguyên con.
     *
     * @param array<string, mixed> $actor
     * @return list<array<string, mixed>>
     */
    public function listAuthorizedCollectionItems(array $actor, int $collectionId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT ci.resource_id, r.public_id, r.resource_type, r.title_snapshot
             FROM collection_items ci
             INNER JOIN resources r ON r.id = ci.resource_id
             WHERE ci.collection_id = :cid AND r.deleted_at IS NULL
             ORDER BY ci.sort_order ASC, ci.id DESC',
            ['cid' => $collectionId]
        );

        $visible = [];
        foreach ($rows as $row) {
            if ($this->authz->canResource($actor, (int) $row['resource_id'], 'view')) {
                $visible[] = $row;
            }
        }
        return $visible;
    }
}
