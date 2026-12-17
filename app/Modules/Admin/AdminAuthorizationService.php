<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Database;

/**
 * Kiểm soát phân quyền riêng cho khu vực quản trị /admin (tách biệt hoàn toàn khỏi Workspace RBAC).
 */
final class AdminAuthorizationService
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @param array<string, mixed> $user
     */
    public function isAdmin(array $user): bool
    {
        if (($user['status'] ?? '') !== 'active') {
            return false;
        }
        $row = $this->db->fetchOne(
            'SELECT id FROM admin_user_roles WHERE user_id = :uid LIMIT 1',
            ['uid' => (int) $user['id']]
        );
        return $row !== null;
    }

    /**
     * @param array<string, mixed> $user
     */
    public function can(array $user, string $permissionCode): bool
    {
        if (($user['status'] ?? '') !== 'active') {
            return false;
        }
        $row = $this->db->fetchOne(
            'SELECT arp.permission_code
             FROM admin_user_roles aur
             INNER JOIN admin_role_permissions arp ON arp.admin_role_id = aur.admin_role_id
             WHERE aur.user_id = :uid AND arp.permission_code = :perm
             LIMIT 1',
            ['uid' => (int) $user['id'], 'perm' => $permissionCode]
        );
        return $row !== null;
    }

    public function maxPriorityLevel(int $userId): int
    {
        $row = $this->db->fetchOne(
            'SELECT MAX(ar.priority_level) AS max_prio
             FROM admin_user_roles aur
             INNER JOIN admin_roles ar ON ar.id = aur.admin_role_id
             WHERE aur.user_id = :uid',
            ['uid' => $userId]
        );
        return (int) ($row['max_prio'] ?? 0);
    }

    /**
     * Chống nâng quyền Admin: chỉ Super Admin mới có quyền gán vai trò quản trị,
     * và không ai được tự nâng cấp vai trò của chính mình.
     *
     * @param array<string, mixed> $actor
     */
    public function canAssignAdminRole(array $actor, int $targetUserId, string $targetRoleCode): bool
    {
        $actorId = (int) $actor['id'];
        if ($actorId === $targetUserId || !$this->can($actor, 'admin.roles.manage')) {
            return false;
        }

        $targetRole = $this->db->fetchOne('SELECT priority_level FROM admin_roles WHERE code = :c LIMIT 1', ['c' => $targetRoleCode]);
        if ($targetRole === null) {
            return false;
        }

        return $this->maxPriorityLevel($actorId) >= (int) $targetRole['priority_level'];
    }
}
