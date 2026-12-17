<?php

declare(strict_types=1);

namespace App\Modules\Permission;

use App\Core\Database;

/**
 * Dịch vụ phân quyền tập trung (Workspace RBAC + Resource-level Access Control).
 * Luôn tuân thủ nguyên tắc Deny by Default & Least Privilege.
 */
final class AuthorizationService
{
    public const ALLOWED_RESOURCE_PERMISSIONS = [
        'view', 'update', 'delete', 'restore', 'comment', 'share', 'export',
    ];

    /** @var array<int, list<string>> */
    private array $rolePermissionsCache = [];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Kiểm tra quyền của người dùng ở cấp Workspace.
     *
     * @param array<string, mixed> $user
     */
    public function canWorkspace(array $user, int $workspaceId, string $permission): bool
    {
        if (($user['status'] ?? '') !== 'active') {
            return false;
        }

        $membership = $this->getActiveMembership((int) $user['id'], $workspaceId);
        if ($membership === null) {
            return false;
        }

        // Workspace cá nhân không hỗ trợ quản lý thành viên cấp workspace
        if ($membership['workspace_type'] === 'personal' && in_array($permission, ['manage_members', 'manage_roles', 'delete_workspace', 'transfer_ownership'], true)) {
            return false;
        }

        return in_array($permission, $this->effectiveMembershipPermissions($membership), true);
    }

    /**
     * Kiểm tra quyền của người dùng trên một tài nguyên cụ thể (bảng resources).
     *
     * @param array<string, mixed> $user
     */
    public function canResource(array $user, int $resourceId, string $permission): bool
    {
        if (($user['status'] ?? '') !== 'active') {
            return false;
        }

        $userId = (int) $user['id'];
        $resource = $this->db->fetchOne(
            'SELECT r.id, r.workspace_id, r.owner_id, r.visibility, r.deleted_at, w.status AS workspace_status, w.deleted_at AS workspace_deleted_at
             FROM resources r
             INNER JOIN workspaces w ON w.id = r.workspace_id
             WHERE r.id = :rid LIMIT 1',
            ['rid' => $resourceId]
        );

        if ($resource === null || $resource['workspace_deleted_at'] !== null || $resource['workspace_status'] !== 'active') {
            return false;
        }

        $isTrashed = $resource['deleted_at'] !== null;
        if ($isTrashed && !in_array($permission, ['restore', 'force_delete', 'view_trash'], true)) {
            return false;
        }

        $workspaceId = (int) $resource['workspace_id'];
        $isOwner = ((int) $resource['owner_id']) === $userId;
        $membership = $this->getActiveMembership($userId, $workspaceId);

        // 1. Tài nguyên riêng tư (visibility = private): chỉ chủ sở hữu hoặc người được chia sẻ trực tiếp
        if ($resource['visibility'] === 'private') {
            if ($isOwner && $membership !== null) {
                if ($permission === 'force_delete') {
                    return in_array('force_delete', $this->effectiveMembershipPermissions($membership), true);
                }
                return true;
            }
            return $this->hasDirectResourcePermission($userId, $resourceId, $permission);
        }

        // 2. Tài nguyên theo Workspace (visibility = workspace)
        if ($membership !== null) {
            $perms = $this->effectiveMembershipPermissions($membership);
            if ($permission === 'view_trash') {
                return in_array('restore', $perms, true) || in_array('force_delete', $perms, true);
            }
            if (in_array($permission, $perms, true)) {
                // Contributor chỉ được sửa dữ liệu do chính mình tạo
                if ($membership['role_code'] === 'contributor' && $permission === 'update' && !$isOwner) {
                    return false;
                }
                return true;
            }
        }

        // 3. Quyền chia sẻ trực tiếp cấp tài nguyên (ngay cả khi không phải thành viên workspace)
        return $this->hasDirectResourcePermission($userId, $resourceId, $permission);
    }

    /**
     * Chống nâng quyền (Anti-Privilege Escalation):
     * Actor chỉ được gán vai trò có priority_level thấp hơn mình và tập quyền là tập con của quyền mình.
     *
     * @param array<string, mixed> $actor
     * @param list<string> $customPermissions
     */
    public function canAssignRole(array $actor, int $workspaceId, string $targetRoleCode, array $customPermissions = []): bool
    {
        if (!$this->canWorkspace($actor, $workspaceId, 'manage_roles') && !$this->canWorkspace($actor, $workspaceId, 'manage_members')) {
            return false;
        }

        $actorMembership = $this->getActiveMembership((int) $actor['id'], $workspaceId);
        if ($actorMembership === null) {
            return false;
        }

        $targetRole = $this->db->fetchOne(
            'SELECT id, code, priority_level FROM workspace_roles WHERE code = :code AND (workspace_id IS NULL OR workspace_id = :wid) LIMIT 1',
            ['code' => $targetRoleCode, 'wid' => $workspaceId]
        );
        if ($targetRole === null) {
            return false;
        }

        $actorPriority = (int) $actorMembership['priority_level'];
        $targetPriority = (int) $targetRole['priority_level'];

        // Không được gán vai trò ngang bằng hoặc cao hơn mình (owner chỉ có thể chuyển qua transferOwnership)
        if ($actorPriority <= $targetPriority) {
            return false;
        }

        $actorPerms = $this->effectiveMembershipPermissions($actorMembership);
        $targetPerms = $this->getRolePermissions((int) $targetRole['id']);
        $combined = array_values(array_unique(array_merge($targetPerms, $customPermissions)));

        foreach ($combined as $perm) {
            if (!in_array($perm, $actorPerms, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Lấy danh sách ID các workspace đang hoạt động mà người dùng là thành viên.
     *
     * @return list<int>
     */
    public function accessibleWorkspaceIds(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT w.id
             FROM workspaces w
             INNER JOIN workspace_members wm ON wm.workspace_id = w.id
             WHERE wm.user_id = :uid AND wm.status = :mstatus AND w.status = :wstatus AND w.deleted_at IS NULL',
            ['uid' => $userId, 'mstatus' => 'active', 'wstatus' => 'active']
        );

        return array_map(static fn (array $r): int => (int) $r['id'], $rows);
    }

    /**
     * Vô hiệu hóa tức thời mọi cache quyền của người dùng khi thay đổi hoặc thu hồi quyền.
     */
    public function invalidateUserPermissions(int $userId): void
    {
        $this->db->execute(
            'UPDATE users SET permission_version = permission_version + 1, updated_at = :now WHERE id = :id',
            ['now' => gmdate('Y-m-d H:i:s'), 'id' => $userId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getActiveMembership(int $userId, int $workspaceId): ?array
    {
        return $this->db->fetchOne(
            'SELECT wm.id, wm.workspace_id, wm.user_id, wm.role_id, wm.custom_permissions_json,
                    wr.code AS role_code, wr.priority_level, w.type AS workspace_type, w.owner_id
             FROM workspace_members wm
             INNER JOIN workspace_roles wr ON wr.id = wm.role_id
             INNER JOIN workspaces w ON w.id = wm.workspace_id
             WHERE wm.user_id = :uid AND wm.workspace_id = :wid
               AND wm.status = :mstatus AND w.status = :wstatus AND w.deleted_at IS NULL
             LIMIT 1',
            ['uid' => $userId, 'wid' => $workspaceId, 'mstatus' => 'active', 'wstatus' => 'active']
        );
    }

    /**
     * @param array<string, mixed> $membership
     * @return list<string>
     */
    private function effectiveMembershipPermissions(array $membership): array
    {
        $base = $this->getRolePermissions((int) $membership['role_id']);
        $customRaw = $membership['custom_permissions_json'] ?? null;
        if (!is_string($customRaw) || $customRaw === '') {
            return $base;
        }
        $custom = json_decode($customRaw, true);
        if (!is_array($custom)) {
            return $base;
        }
        $grant = is_array($custom['grant'] ?? null) ? $custom['grant'] : [];
        $deny = is_array($custom['deny'] ?? null) ? $custom['deny'] : [];

        $merged = array_values(array_unique(array_merge($base, $grant)));
        return array_values(array_diff($merged, $deny));
    }

    /**
     * @return list<string>
     */
    private function getRolePermissions(int $roleId): array
    {
        if (isset($this->rolePermissionsCache[$roleId])) {
            return $this->rolePermissionsCache[$roleId];
        }

        $rows = $this->db->fetchAll(
            'SELECT p.code
             FROM permissions p
             INNER JOIN workspace_role_permissions wrp ON wrp.permission_id = p.id
             WHERE wrp.role_id = :rid',
            ['rid' => $roleId]
        );

        $codes = array_map(static fn (array $r): string => (string) $r['code'], $rows);
        $this->rolePermissionsCache[$roleId] = $codes;
        return $codes;
    }

    private function hasDirectResourcePermission(int $userId, int $resourceId, string $permission): bool
    {
        $row = $this->db->fetchOne(
            'SELECT permissions_json, expires_at
             FROM resource_permissions
             WHERE resource_id = :rid AND user_id = :uid AND revoked_at IS NULL
             ORDER BY id DESC LIMIT 1',
            ['rid' => $resourceId, 'uid' => $userId]
        );

        if ($row === null) {
            return false;
        }

        if (!empty($row['expires_at'])) {
            $exp = strtotime((string) $row['expires_at'] . ' UTC');
            if ($exp !== false && $exp <= time()) {
                return false;
            }
        }

        $perms = json_decode((string) $row['permissions_json'], true);
        if (!is_array($perms)) {
            return false;
        }

        return in_array($permission, $perms, true);
    }
}
