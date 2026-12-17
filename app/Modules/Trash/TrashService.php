<?php

declare(strict_types=1);

namespace App\Modules\Trash;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use RuntimeException;

/**
 * Quản lý Thùng rác (Soft Delete), Khôi phục và Xóa vĩnh viễn.
 * Quyền 'restore' và quyền 'force_delete' được kiểm tra ĐỘC LẬP nhau.
 */
final class TrashService
{
    private const TABLE_BY_TYPE = [
        'place' => 'places',
        'contact' => 'contacts',
        'birthday' => 'birthdays',
        'anniversary' => 'anniversaries',
        'event' => 'calendar_events',
        'plan' => 'plans',
        'task' => 'tasks',
        'expense' => 'expenses',
        'memory' => 'memories',
        'note' => 'notes',
        'wishlist' => 'wishlist_items',
        'gift' => 'gift_ideas',
        'collection' => 'collections',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @return list<array<string, mixed>>
     */
    public function listTrashed(array $actor, ?int $workspaceId = null): array
    {
        $userId = (int) $actor['id'];
        $where = ['r.deleted_at IS NOT NULL', 'w.deleted_at IS NULL'];
        $params = ['uid' => $userId];
        if ($workspaceId !== null) {
            $where[] = 'r.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $rows = $this->db->fetchAll(
            "SELECT r.id, r.public_id, r.resource_type, r.title_snapshot, r.workspace_id, r.deleted_at, w.name AS workspace_name
             FROM resources r
             INNER JOIN workspaces w ON w.id = r.workspace_id
             INNER JOIN workspace_members wm ON wm.workspace_id = r.workspace_id AND wm.user_id = :uid AND wm.status = 'active'
             WHERE " . implode(' AND ', $where) . '
             ORDER BY r.deleted_at DESC
             LIMIT 100',
            $params
        );

        $visible = [];
        foreach ($rows as $row) {
            $rid = (int) $row['id'];
            $canRestore = $this->authz->canResource($actor, $rid, 'restore');
            $canForceDelete = $this->authz->canResource($actor, $rid, 'force_delete');
            if ($canRestore || $canForceDelete) {
                $row['can_restore'] = $canRestore;
                $row['can_force_delete'] = $canForceDelete;
                $visible[] = $row;
            }
        }
        return $visible;
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function restore(array $actor, string $resourcePublicId, ?Request $request = null): void
    {
        $res = $this->db->fetchOne('SELECT * FROM resources WHERE public_id = :pub AND deleted_at IS NOT NULL LIMIT 1', ['pub' => $resourcePublicId]);
        if ($res === null) {
            throw new RuntimeException('Không tìm thấy tài nguyên trong thùng rác.');
        }

        $rid = (int) $res['id'];
        if (!$this->authz->canResource($actor, $rid, 'restore')) {
            throw new AuthorizationException('Bạn không có quyền khôi phục tài nguyên này.');
        }

        $table = self::TABLE_BY_TYPE[(string) $res['resource_type']] ?? null;
        $now = gmdate('Y-m-d H:i:s');

        $this->db->transaction(function (Database $db) use ($rid, $table, $now): void {
            $db->execute('UPDATE resources SET deleted_at = NULL, updated_at = :now WHERE id = :id', ['now' => $now, 'id' => $rid]);
            if ($table !== null) {
                $db->execute("UPDATE {$table} SET deleted_at = NULL, updated_at = :now WHERE resource_id = :rid", ['now' => $now, 'rid' => $rid]);
            }
        });

        $this->audit->log((int) $actor['id'], 'trash.restored', (string) $res['resource_type'], $rid, (int) $res['workspace_id'], 'success', $request);
    }

    /**
     * Xóa vĩnh viễn tài nguyên — yêu cầu quyền độc lập 'force_delete' (chỉ Owner).
     *
     * @param array<string, mixed> $actor
     */
    public function forceDelete(array $actor, string $resourcePublicId, ?Request $request = null): void
    {
        $res = $this->db->fetchOne('SELECT * FROM resources WHERE public_id = :pub AND deleted_at IS NOT NULL LIMIT 1', ['pub' => $resourcePublicId]);
        if ($res === null) {
            throw new RuntimeException('Không tìm thấy tài nguyên trong thùng rác.');
        }

        $rid = (int) $res['id'];
        if (!$this->authz->canResource($actor, $rid, 'force_delete')) {
            $this->audit->security((int) $actor['id'], 'trash.force_delete_denied', 'warning', $request, ['resource_id' => $rid]);
            throw new AuthorizationException('Chỉ chủ sở hữu không gian mới có quyền xóa vĩnh viễn tài nguyên.');
        }

        $this->db->execute('DELETE FROM resources WHERE id = :id', ['id' => $rid]);
        $this->audit->log((int) $actor['id'], 'trash.force_deleted', (string) $res['resource_type'], $rid, (int) $res['workspace_id'], 'success', $request);
    }
}
