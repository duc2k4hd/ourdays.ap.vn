<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Database;

final class WorkspaceRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT w.id, w.public_id, w.type, w.name, w.description, w.icon, w.color, w.owner_id, w.status, w.created_at,
                    wr.code AS role_code, wr.name AS role_name, wr.priority_level
             FROM workspaces w
             INNER JOIN workspace_members wm ON wm.workspace_id = w.id
             INNER JOIN workspace_roles wr ON wr.id = wm.role_id
             WHERE wm.user_id = :uid AND wm.status = :mstatus AND w.status = :wstatus AND w.deleted_at IS NULL
             ORDER BY CASE WHEN w.type = \'personal\' THEN 0 ELSE 1 END, w.name ASC',
            ['uid' => $userId, 'mstatus' => 'active', 'wstatus' => 'active']
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM workspaces WHERE public_id = :pub AND deleted_at IS NULL LIMIT 1',
            ['pub' => $publicId]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPersonalForUser(int $userId): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM workspaces WHERE owner_id = :uid AND type = :type AND deleted_at IS NULL LIMIT 1',
            ['uid' => $userId, 'type' => 'personal']
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findSystemRole(string $code): ?array
    {
        return $this->db->fetchOne(
            'SELECT * FROM workspace_roles WHERE workspace_id IS NULL AND code = :code LIMIT 1',
            ['code' => $code]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listMembers(int $workspaceId): array
    {
        return $this->db->fetchAll(
            'SELECT wm.id, wm.user_id, wm.status, wm.joined_at,
                    u.public_id AS user_public_id, u.display_name, u.email, u.google_avatar_url,
                    wr.code AS role_code, wr.name AS role_name, wr.priority_level
             FROM workspace_members wm
             INNER JOIN users u ON u.id = wm.user_id
             INNER JOIN workspace_roles wr ON wr.id = wm.role_id
             WHERE wm.workspace_id = :wid AND wm.status = :status
             ORDER BY wr.priority_level DESC, u.display_name ASC',
            ['wid' => $workspaceId, 'status' => 'active']
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPendingInvitationsForWorkspace(int $workspaceId): array
    {
        return $this->db->fetchAll(
            'SELECT wi.id, wi.public_id, wi.invitee_email, wi.status, wi.expires_at, wi.created_at,
                    wr.code AS role_code, wr.name AS role_name,
                    u.display_name AS inviter_name
             FROM workspace_invitations wi
             LEFT JOIN workspace_roles wr ON wr.id = wi.role_id
             INNER JOIN users u ON u.id = wi.inviter_id
             WHERE wi.workspace_id = :wid AND wi.resource_id IS NULL AND wi.status = :status
             ORDER BY wi.created_at DESC',
            ['wid' => $workspaceId, 'status' => 'pending']
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPendingInvitationsForEmail(string $email): array
    {
        return $this->db->fetchAll(
            'SELECT wi.id, wi.public_id, wi.workspace_id, wi.resource_id, wi.invitee_email, wi.permissions_json, wi.expires_at, wi.created_at,
                    w.name AS workspace_name, r.title_snapshot AS resource_title, r.resource_type,
                    wr.name AS role_name, u.display_name AS inviter_name
             FROM workspace_invitations wi
             LEFT JOIN workspaces w ON w.id = wi.workspace_id
             LEFT JOIN resources r ON r.id = wi.resource_id
             LEFT JOIN workspace_roles wr ON wr.id = wi.role_id
             INNER JOIN users u ON u.id = wi.inviter_id
             WHERE LOWER(wi.invitee_email) = :email AND wi.status = :status AND wi.expires_at > :now
             ORDER BY wi.created_at DESC',
            ['email' => strtolower(trim($email)), 'status' => 'pending', 'now' => gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listResourcesSharedWithUser(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT r.id, r.public_id, r.resource_type, r.title_snapshot, r.workspace_id,
                    w.name AS workspace_name, u.display_name AS owner_name,
                    rp.permissions_json, rp.expires_at, rp.created_at AS shared_at
             FROM resource_permissions rp
             INNER JOIN resources r ON r.id = rp.resource_id
             INNER JOIN workspaces w ON w.id = r.workspace_id
             INNER JOIN users u ON u.id = r.owner_id
             WHERE rp.user_id = :uid AND rp.revoked_at IS NULL
               AND (rp.expires_at IS NULL OR rp.expires_at > :now)
               AND r.deleted_at IS NULL AND w.deleted_at IS NULL
             ORDER BY rp.created_at DESC',
            ['uid' => $userId, 'now' => gmdate('Y-m-d H:i:s')]
        );
    }
}
