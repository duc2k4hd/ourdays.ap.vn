<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Support\Ulid;
use RuntimeException;

/**
 * Dịch vụ chia sẻ từng đối tượng tài nguyên riêng lẻ (Resource-level Access Control).
 */
final class ResourceSharingService
{
    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Đăng ký một tài nguyên mới vào bảng resources (dùng chung cho mọi module nghiệp vụ).
     */
    public function registerResource(
        int $workspaceId,
        int $ownerId,
        string $resourceType,
        string $visibility = 'workspace',
        ?string $titleSnapshot = null
    ): int {
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'INSERT INTO resources (public_id, workspace_id, resource_type, owner_id, visibility, title_snapshot, created_at, updated_at)
             VALUES (:pub, :wid, :type, :owner, :vis, :title, :created, :updated)',
            [
                'pub' => Ulid::generate(),
                'wid' => $workspaceId,
                'type' => $resourceType,
                'owner' => $ownerId,
                'vis' => $visibility,
                'title' => $titleSnapshot !== null ? mb_substr($titleSnapshot, 0, 180, 'UTF-8') : null,
                'created' => $now,
                'updated' => $now,
            ]
        );
        return $this->db->lastInsertId();
    }

    /**
     * Cấp quyền truy cập trực tiếp trên một tài nguyên cụ thể cho một người dùng khác.
     *
     * @param array<string, mixed> $actor
     * @param list<string> $permissions
     */
    public function grantToUser(
        array $actor,
        int $resourceId,
        int $targetUserId,
        array $permissions,
        ?string $expiresAt = null,
        ?Request $request = null
    ): int {
        $actorId = (int) $actor['id'];
        if (!$this->authz->canResource($actor, $resourceId, 'share')) {
            $this->audit->security($actorId, 'resource.share_denied', 'warning', $request, ['resource_id' => $resourceId]);
            throw new AuthorizationException('Bạn không có quyền chia sẻ tài nguyên này.');
        }

        // Lọc quyền theo danh sách cho phép và đảm bảo actor có chính quyền đó (chống leo thang quyền)
        $cleanPerms = [];
        foreach (array_unique($permissions) as $perm) {
            if (!in_array($perm, AuthorizationService::ALLOWED_RESOURCE_PERMISSIONS, true)) {
                continue;
            }
            if (!$this->authz->canResource($actor, $resourceId, $perm)) {
                throw new AuthorizationException("Bạn không thể cấp quyền '{$perm}' cao hơn quyền hiện tại của mình.");
            }
            $cleanPerms[] = $perm;
        }

        if ($cleanPerms === []) {
            throw new RuntimeException('Phải chọn ít nhất một quyền hợp lệ để chia sẻ.');
        }

        // Luôn kèm quyền view nếu có các quyền khác
        if (!in_array('view', $cleanPerms, true)) {
            $cleanPerms[] = 'view';
        }

        $now = gmdate('Y-m-d H:i:s');
        $permId = $this->db->transaction(function (Database $db) use ($resourceId, $targetUserId, $cleanPerms, $actorId, $expiresAt, $now): int {
            // Thu hồi bản ghi cũ (nếu có) để duy trì 1 bản ghi active duy nhất
            $db->execute(
                'UPDATE resource_permissions SET revoked_at = :now, updated_at = :now WHERE resource_id = :rid AND user_id = :uid AND revoked_at IS NULL',
                ['now' => $now, 'rid' => $resourceId, 'uid' => $targetUserId]
            );

            $db->execute(
                'INSERT INTO resource_permissions (resource_id, user_id, permissions_json, granted_by, expires_at, created_at, updated_at)
                 VALUES (:rid, :uid, :perms, :by, :exp, :created, :updated)',
                [
                    'rid' => $resourceId,
                    'uid' => $targetUserId,
                    'perms' => (string) json_encode(array_values($cleanPerms)),
                    'by' => $actorId,
                    'exp' => $expiresAt,
                    'created' => $now,
                    'updated' => $now,
                ]
            );
            return $db->lastInsertId();
        });

        $this->authz->invalidateUserPermissions($targetUserId);
        $this->audit->log($actorId, 'resource.permission_granted', 'resource', $resourceId, null, 'success', $request, [
            'target_user_id' => $targetUserId,
            'permissions' => $cleanPerms,
        ]);

        return $permId;
    }

    /**
     * Thu hồi quyền truy cập trực tiếp trên tài nguyên ngay lập tức.
     *
     * @param array<string, mixed> $actor
     */
    public function revokeFromUser(array $actor, int $resourceId, int $targetUserId, ?Request $request = null): void
    {
        $actorId = (int) $actor['id'];
        if (!$this->authz->canResource($actor, $resourceId, 'share')) {
            throw new AuthorizationException('Bạn không có quyền thu hồi chia sẻ tài nguyên này.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE resource_permissions SET revoked_at = :now, updated_at = :now WHERE resource_id = :rid AND user_id = :uid AND revoked_at IS NULL',
            ['now' => $now, 'rid' => $resourceId, 'uid' => $targetUserId]
        );

        $this->authz->invalidateUserPermissions($targetUserId);
        $this->audit->log($actorId, 'resource.permission_revoked', 'resource', $resourceId, null, 'success', $request, [
            'target_user_id' => $targetUserId,
        ]);
    }
}
