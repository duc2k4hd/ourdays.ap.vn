<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Support\Ulid;
use RuntimeException;

final class WorkspaceService
{
    public function __construct(
        private readonly Database $db,
        private readonly WorkspaceRepository $repo,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Tự động tạo Không gian cá nhân (Personal Workspace) khi người dùng đăng nhập lần đầu.
     * Chạy được an toàn bên trong transaction của AuthService.
     */
    public function ensurePersonalWorkspace(int $userId): int
    {
        $existing = $this->repo->findPersonalForUser($userId);
        if ($existing !== null) {
            return (int) $existing['id'];
        }

        $ownerRole = $this->repo->findSystemRole('owner');
        if ($ownerRole === null) {
            throw new RuntimeException('Thiếu vai trò hệ thống owner trong CSDL.');
        }

        return $this->db->transaction(function (Database $db) use ($userId, $ownerRole): int {
            $now = gmdate('Y-m-d H:i:s');
            $db->execute(
                'INSERT INTO workspaces (public_id, type, name, description, color, owner_id, status, created_at, updated_at)
                 VALUES (:pub, :type, :name, :desc, :color, :owner, :status, :created, :updated)',
                [
                    'pub' => Ulid::generate(),
                    'type' => 'personal',
                    'name' => 'Cá nhân',
                    'desc' => 'Không gian riêng tư mặc định của bạn',
                    'color' => '#2563EB',
                    'owner' => $userId,
                    'status' => 'active',
                    'created' => $now,
                    'updated' => $now,
                ]
            );
            $workspaceId = $db->lastInsertId();

            $db->execute(
                'INSERT INTO workspace_members (workspace_id, user_id, role_id, invited_by, status, joined_at, created_at, updated_at)
                 VALUES (:wid, :uid, :rid, NULL, :status, :joined, :created, :updated)',
                [
                    'wid' => $workspaceId,
                    'uid' => $userId,
                    'rid' => (int) $ownerRole['id'],
                    'status' => 'active',
                    'joined' => $now,
                    'created' => $now,
                    'updated' => $now,
                ]
            );

            $db->execute(
                'UPDATE user_settings SET default_workspace_id = :wid, updated_at = :now WHERE user_id = :uid AND default_workspace_id IS NULL',
                ['wid' => $workspaceId, 'now' => $now, 'uid' => $userId]
            );

            return $workspaceId;
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array{name: string, description?: ?string, color?: ?string, icon?: ?string} $input
     * @return array<string, mixed>
     */
    public function createSharedWorkspace(array $actor, array $input, ?Request $request = null): array
    {
        $ownerRole = $this->repo->findSystemRole('owner');
        if ($ownerRole === null) {
            throw new RuntimeException('Thiếu vai trò hệ thống owner.');
        }

        $actorId = (int) $actor['id'];
        $publicId = Ulid::generate();
        $now = gmdate('Y-m-d H:i:s');

        $workspaceId = $this->db->transaction(function (Database $db) use ($actorId, $ownerRole, $input, $publicId, $now): int {
            $db->execute(
                'INSERT INTO workspaces (public_id, type, name, description, icon, color, owner_id, status, created_at, updated_at)
                 VALUES (:pub, :type, :name, :desc, :icon, :color, :owner, :status, :created, :updated)',
                [
                    'pub' => $publicId,
                    'type' => 'shared',
                    'name' => $input['name'],
                    'desc' => $input['description'] ?? null,
                    'icon' => $input['icon'] ?? null,
                    'color' => $input['color'] ?? '#2563EB',
                    'owner' => $actorId,
                    'status' => 'active',
                    'created' => $now,
                    'updated' => $now,
                ]
            );
            $wid = $db->lastInsertId();

            $db->execute(
                'INSERT INTO workspace_members (workspace_id, user_id, role_id, invited_by, status, joined_at, created_at, updated_at)
                 VALUES (:wid, :uid, :rid, NULL, :status, :joined, :created, :updated)',
                [
                    'wid' => $wid,
                    'uid' => $actorId,
                    'rid' => (int) $ownerRole['id'],
                    'status' => 'active',
                    'joined' => $now,
                    'created' => $now,
                    'updated' => $now,
                ]
            );

            return $wid;
        });

        $this->audit->log($actorId, 'workspace.create', 'workspace', $workspaceId, $workspaceId, 'success', $request, ['name' => $input['name']]);

        $created = $this->repo->findByPublicId($publicId);
        if ($created === null) {
            throw new RuntimeException('Không thể tải không gian vừa tạo.');
        }
        return $created;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array{name?: string, description?: ?string, color?: ?string} $input
     */
    public function updateWorkspace(array $actor, int $workspaceId, array $input, ?Request $request = null): void
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'manage_settings')) {
            $this->audit->security((int) $actor['id'], 'workspace.update_denied', 'warning', $request, ['workspace_id' => $workspaceId]);
            throw new AuthorizationException('Bạn không có quyền chỉnh sửa cấu hình không gian này.');
        }

        $sets = ['updated_at = :now'];
        $params = ['id' => $workspaceId, 'now' => gmdate('Y-m-d H:i:s')];
        foreach (['name', 'description', 'color'] as $col) {
            if (array_key_exists($col, $input)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $input[$col];
            }
        }

        $this->db->execute('UPDATE workspaces SET ' . implode(', ', $sets) . ' WHERE id = :id', $params);
        $this->audit->log((int) $actor['id'], 'workspace.update', 'workspace', $workspaceId, $workspaceId, 'success', $request);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function updateMemberRole(array $actor, int $workspaceId, int $targetUserId, string $newRoleCode, ?Request $request = null): void
    {
        $actorId = (int) $actor['id'];
        if ($actorId === $targetUserId) {
            $this->audit->security($actorId, 'workspace.self_role_escalation_attempt', 'high', $request, ['workspace_id' => $workspaceId, 'role' => $newRoleCode]);
            throw new AuthorizationException('Bạn không thể tự thay đổi vai trò của chính mình.');
        }

        if (!$this->authz->canAssignRole($actor, $workspaceId, $newRoleCode)) {
            $this->audit->security($actorId, 'workspace.role_escalation_denied', 'high', $request, ['workspace_id' => $workspaceId, 'target_user_id' => $targetUserId, 'role' => $newRoleCode]);
            throw new AuthorizationException('Bạn không có quyền cấp vai trò này (không thể cấp quyền ngang bằng hoặc cao hơn quyền hiện tại).');
        }

        $actorMembership = $this->authz->getActiveMembership($actorId, $workspaceId);
        $targetMembership = $this->authz->getActiveMembership($targetUserId, $workspaceId);
        if ($actorMembership === null || $targetMembership === null) {
            throw new RuntimeException('Thành viên không tồn tại trong không gian này.');
        }

        if ((int) $actorMembership['priority_level'] <= (int) $targetMembership['priority_level']) {
            $this->audit->security($actorId, 'workspace.peer_role_modify_denied', 'high', $request, ['workspace_id' => $workspaceId, 'target_user_id' => $targetUserId]);
            throw new AuthorizationException('Không thể thay đổi vai trò của thành viên có cấp ngang bằng hoặc cao hơn bạn.');
        }

        $role = $this->repo->findSystemRole($newRoleCode);
        if ($role === null) {
            throw new RuntimeException('Vai trò không hợp lệ.');
        }

        $this->db->execute(
            'UPDATE workspace_members SET role_id = :rid, updated_at = :now WHERE workspace_id = :wid AND user_id = :uid AND status = :status',
            ['rid' => (int) $role['id'], 'now' => gmdate('Y-m-d H:i:s'), 'wid' => $workspaceId, 'uid' => $targetUserId, 'status' => 'active']
        );

        $this->authz->invalidateUserPermissions($targetUserId);
        $this->audit->log($actorId, 'workspace.member_role_updated', 'workspace_member', $targetUserId, $workspaceId, 'success', $request, ['new_role' => $newRoleCode]);
    }

    /**
     * Xóa thành viên khỏi workspace và thu hồi quyền ngay lập tức.
     *
     * @param array<string, mixed> $actor
     */
    public function removeMember(array $actor, int $workspaceId, int $targetUserId, ?Request $request = null): void
    {
        $actorId = (int) $actor['id'];
        $isSelfLeave = ($actorId === $targetUserId);

        $targetMembership = $this->authz->getActiveMembership($targetUserId, $workspaceId);
        if ($targetMembership === null) {
            throw new RuntimeException('Thành viên không tồn tại trong không gian này.');
        }

        if ($targetMembership['role_code'] === 'owner') {
            throw new AuthorizationException('Không thể xóa chủ sở hữu không gian. Vui lòng chuyển quyền sở hữu trước.');
        }

        if (!$isSelfLeave) {
            if (!$this->authz->canWorkspace($actor, $workspaceId, 'manage_members')) {
                throw new AuthorizationException('Bạn không có quyền xóa thành viên.');
            }
            $actorMembership = $this->authz->getActiveMembership($actorId, $workspaceId);
            if ($actorMembership === null || (int) $actorMembership['priority_level'] <= (int) $targetMembership['priority_level']) {
                throw new AuthorizationException('Không thể xóa thành viên có vai trò ngang bằng hoặc cao hơn bạn.');
            }
        }

        $this->db->execute(
            'UPDATE workspace_members SET status = :removed, updated_at = :now WHERE workspace_id = :wid AND user_id = :uid AND status = :active',
            ['removed' => 'removed', 'now' => gmdate('Y-m-d H:i:s'), 'wid' => $workspaceId, 'uid' => $targetUserId, 'active' => 'active']
        );

        $this->authz->invalidateUserPermissions($targetUserId);
        $this->audit->log($actorId, $isSelfLeave ? 'workspace.member_left' : 'workspace.member_removed', 'workspace_member', $targetUserId, $workspaceId, 'success', $request);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function transferOwnership(array $actor, int $workspaceId, int $newOwnerId, ?Request $request = null): void
    {
        $actorId = (int) $actor['id'];
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'transfer_ownership')) {
            throw new AuthorizationException('Chỉ chủ sở hữu mới được chuyển quyền sở hữu.');
        }

        $targetMembership = $this->authz->getActiveMembership($newOwnerId, $workspaceId);
        if ($targetMembership === null) {
            throw new RuntimeException('Người nhận quyền sở hữu phải là thành viên đang hoạt động của không gian.');
        }

        $ownerRole = $this->repo->findSystemRole('owner');
        $managerRole = $this->repo->findSystemRole('manager');
        if ($ownerRole === null || $managerRole === null) {
            throw new RuntimeException('Thiếu vai trò hệ thống.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $newOwnerId, $ownerRole, $managerRole, $now): void {
            $db->execute('UPDATE workspaces SET owner_id = :new_owner, updated_at = :now WHERE id = :wid', ['new_owner' => $newOwnerId, 'now' => $now, 'wid' => $workspaceId]);
            $db->execute('UPDATE workspace_members SET role_id = :rid, updated_at = :now WHERE workspace_id = :wid AND user_id = :uid', ['rid' => (int) $ownerRole['id'], 'now' => $now, 'wid' => $workspaceId, 'uid' => $newOwnerId]);
            $db->execute('UPDATE workspace_members SET role_id = :rid, updated_at = :now WHERE workspace_id = :wid AND user_id = :uid', ['rid' => (int) $managerRole['id'], 'now' => $now, 'wid' => $workspaceId, 'uid' => $actorId]);
        });

        $this->authz->invalidateUserPermissions($actorId);
        $this->authz->invalidateUserPermissions($newOwnerId);
        $this->audit->log($actorId, 'workspace.ownership_transferred', 'workspace', $workspaceId, $workspaceId, 'success', $request, ['new_owner_id' => $newOwnerId]);
    }
}
