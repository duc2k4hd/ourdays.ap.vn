<?php

declare(strict_types=1);

namespace App\Modules\Workspace;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Support\Str;
use App\Support\Ulid;
use RuntimeException;

/**
 * Quản lý lời mời vào Workspace hoặc chia sẻ từng tài nguyên lẻ.
 * Token ngẫu nhiên 32 bytes, chỉ lưu dạng SHA-256 hash, dùng 1 lần, có thời hạn.
 */
final class InvitationService
{
    private const DEFAULT_TTL_SECONDS = 604800; // 7 ngày

    public function __construct(
        private readonly Database $db,
        private readonly WorkspaceRepository $repo,
        private readonly AuthorizationService $authz,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $actor
     * @return array{public_id: string, token: string, expires_at: string}
     */
    public function inviteToWorkspace(
        array $actor,
        int $workspaceId,
        string $inviteeEmail,
        string $roleCode,
        ?Request $request = null,
        int $ttlSeconds = self::DEFAULT_TTL_SECONDS
    ): array {
        $actorId = (int) $actor['id'];
        if (!$this->authz->canAssignRole($actor, $workspaceId, $roleCode)) {
            $this->audit->security($actorId, 'invitation.workspace_denied', 'warning', $request, ['workspace_id' => $workspaceId, 'role' => $roleCode]);
            throw new AuthorizationException('Bạn không có quyền mời thành viên với vai trò này.');
        }

        $role = $this->repo->findSystemRole($roleCode);
        if ($role === null) {
            throw new RuntimeException('Vai trò không tồn tại.');
        }

        $normalizedEmail = strtolower(trim($inviteeEmail));
        $rawToken = Str::randomHex(32);
        $tokenHash = hash('sha256', $rawToken);
        $publicId = Ulid::generate();
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttlSeconds);

        $this->db->execute(
            'INSERT INTO workspace_invitations (public_id, workspace_id, resource_id, inviter_id, invitee_email, role_id, token_hash, status, expires_at, created_at)
             VALUES (:pub, :wid, NULL, :inviter, :email, :rid, :hash, :status, :exp, :now)',
            [
                'pub' => $publicId,
                'wid' => $workspaceId,
                'inviter' => $actorId,
                'email' => $normalizedEmail,
                'rid' => (int) $role['id'],
                'hash' => $tokenHash,
                'status' => 'pending',
                'exp' => $expiresAt,
                'now' => $now,
            ]
        );

        $this->audit->log($actorId, 'invitation.created', 'workspace', $workspaceId, $workspaceId, 'success', $request, ['role' => $roleCode]);

        return [
            'public_id' => $publicId,
            'token' => $rawToken,
            'expires_at' => $expiresAt,
        ];
    }

    /**
     * Chấp nhận lời mời bằng token (hoặc public_id khi người nhận đã đăng nhập đúng email đã xác minh).
     *
     * @param array<string, mixed> $user
     */
    public function acceptByToken(string $rawToken, array $user, ?Request $request = null): void
    {
        if (empty($user['email']) || empty($user['email_verified_at'])) {
            throw new AuthorizationException('Email tài khoản của bạn chưa được xác minh nên không thể chấp nhận lời mời.');
        }

        $tokenHash = hash('sha256', $rawToken);
        $inv = $this->db->fetchOne(
            'SELECT * FROM workspace_invitations WHERE token_hash = :hash LIMIT 1',
            ['hash' => $tokenHash]
        );

        if ($inv === null) {
            throw new RuntimeException('Lời mời không tồn tại hoặc không hợp lệ.');
        }

        $this->processAcceptance($inv, $user, $request);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function acceptByPublicId(string $publicId, array $user, ?Request $request = null): void
    {
        if (empty($user['email']) || empty($user['email_verified_at'])) {
            throw new AuthorizationException('Email tài khoản chưa được xác minh.');
        }

        $inv = $this->db->fetchOne(
            'SELECT * FROM workspace_invitations WHERE public_id = :pub LIMIT 1',
            ['pub' => $publicId]
        );

        if ($inv === null) {
            throw new RuntimeException('Lời mời không tồn tại.');
        }

        $this->processAcceptance($inv, $user, $request);
    }

    /**
     * @param array<string, mixed> $user
     */
    public function declineByPublicId(string $publicId, array $user, ?Request $request = null): void
    {
        $inv = $this->db->fetchOne('SELECT * FROM workspace_invitations WHERE public_id = :pub LIMIT 1', ['pub' => $publicId]);
        if ($inv === null) {
            throw new RuntimeException('Lời mời không tồn tại.');
        }

        if (strtolower((string) ($user['email'] ?? '')) !== strtolower((string) $inv['invitee_email'])) {
            throw new AuthorizationException('Lời mời này không dành cho tài khoản của bạn.');
        }

        $this->db->execute(
            'UPDATE workspace_invitations SET status = :status, responded_at = :now WHERE id = :id AND status = :pending',
            ['status' => 'declined', 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $inv['id'], 'pending' => 'pending']
        );
        $this->audit->log((int) $user['id'], 'invitation.declined', 'invitation', (int) $inv['id'], $inv['workspace_id'] ? (int) $inv['workspace_id'] : null, 'success', $request);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function revokeByPublicId(string $publicId, array $actor, ?Request $request = null): void
    {
        $inv = $this->db->fetchOne('SELECT * FROM workspace_invitations WHERE public_id = :pub LIMIT 1', ['pub' => $publicId]);
        if ($inv === null) {
            throw new RuntimeException('Lời mời không tồn tại.');
        }

        $workspaceId = $inv['workspace_id'] ? (int) $inv['workspace_id'] : null;
        if ($workspaceId !== null && !$this->authz->canWorkspace($actor, $workspaceId, 'manage_members')) {
            throw new AuthorizationException('Bạn không có quyền hủy lời mời này.');
        }

        $this->db->execute(
            'UPDATE workspace_invitations SET status = :status, responded_at = :now WHERE id = :id AND status = :pending',
            ['status' => 'revoked', 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $inv['id'], 'pending' => 'pending']
        );
        $this->audit->log((int) $actor['id'], 'invitation.revoked', 'invitation', (int) $inv['id'], $workspaceId, 'success', $request);
    }

    /**
     * @param array<string, mixed> $inv
     * @param array<string, mixed> $user
     */
    private function processAcceptance(array $inv, array $user, ?Request $request): void
    {
        $userId = (int) $user['id'];
        $userEmail = strtolower(trim((string) $user['email']));
        $inviteeEmail = strtolower(trim((string) $inv['invitee_email']));

        if (!hash_equals($inviteeEmail, $userEmail)) {
            $this->audit->security($userId, 'invitation.email_mismatch', 'high', $request, ['invitation_id' => (int) $inv['id']]);
            throw new AuthorizationException('Lời mời này không dành cho tài khoản hiện tại của bạn.');
        }

        if ($inv['status'] !== 'pending') {
            throw new RuntimeException('Lời mời đã được sử dụng hoặc đã bị hủy.');
        }

        $exp = strtotime((string) $inv['expires_at'] . ' UTC');
        if ($exp === false || $exp <= time()) {
            $this->db->execute('UPDATE workspace_invitations SET status = :s WHERE id = :id', ['s' => 'expired', 'id' => (int) $inv['id']]);
            throw new RuntimeException('Lời mời đã hết hạn.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(function (Database $db) use ($inv, $userId, $now): void {
            // Đánh dấu đã dùng một lần có kiểm tra điều kiện nguyên tử
            $updated = $db->execute(
                'UPDATE workspace_invitations SET status = :accepted, invitee_user_id = :uid, responded_at = :now
                 WHERE id = :id AND status = :pending',
                ['accepted' => 'accepted', 'uid' => $userId, 'now' => $now, 'id' => (int) $inv['id'], 'pending' => 'pending']
            );
            if ($updated !== 1) {
                throw new RuntimeException('Lời mời đã được xử lý trước đó.');
            }

            if ($inv['workspace_id'] !== null && $inv['resource_id'] === null) {
                $existing = $db->fetchOne(
                    'SELECT id FROM workspace_members WHERE workspace_id = :wid AND user_id = :uid LIMIT 1',
                    ['wid' => (int) $inv['workspace_id'], 'uid' => $userId]
                );
                if ($existing !== null) {
                    $db->execute(
                        'UPDATE workspace_members SET role_id = :rid, status = :active, updated_at = :now WHERE id = :id',
                        ['rid' => (int) $inv['role_id'], 'active' => 'active', 'now' => $now, 'id' => (int) $existing['id']]
                    );
                } else {
                    $db->execute(
                        'INSERT INTO workspace_members (workspace_id, user_id, role_id, invited_by, status, joined_at, created_at, updated_at)
                         VALUES (:wid, :uid, :rid, :inviter, :active, :joined, :created, :updated)',
                        [
                            'wid' => (int) $inv['workspace_id'],
                            'uid' => $userId,
                            'rid' => (int) $inv['role_id'],
                            'inviter' => (int) $inv['inviter_id'],
                            'active' => 'active',
                            'joined' => $now,
                            'created' => $now,
                            'updated' => $now,
                        ]
                    );
                }
            } elseif ($inv['resource_id'] !== null) {
                $db->execute(
                    'INSERT INTO resource_permissions (resource_id, user_id, permissions_json, granted_by, created_at, updated_at)
                     VALUES (:rid, :uid, :perms, :by, :created, :updated)',
                    [
                        'rid' => (int) $inv['resource_id'],
                        'uid' => $userId,
                        'perms' => (string) ($inv['permissions_json'] ?: '["view"]'),
                        'by' => (int) $inv['inviter_id'],
                        'created' => $now,
                        'updated' => $now,
                    ]
                );
            }
        });

        $this->authz->invalidateUserPermissions($userId);
        $this->audit->log($userId, 'invitation.accepted', 'invitation', (int) $inv['id'], $inv['workspace_id'] ? (int) $inv['workspace_id'] : null, 'success', $request);
    }
}
