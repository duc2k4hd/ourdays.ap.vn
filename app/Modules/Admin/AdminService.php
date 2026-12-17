<?php

declare(strict_types=1);

namespace App\Modules\Admin;

use App\Core\Database;
use App\Core\Request;
use App\Core\Session;
use App\Modules\Permission\AuditLogger;
use App\Modules\Workspace\AuthorizationException;
use RuntimeException;

final class AdminService
{
    public function __construct(
        private readonly Database $db,
        private readonly AdminAuthorizationService $adminAuthz,
        private readonly Session $session,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Số liệu tổng quan thực tế 100% từ CSDL (không hardcode).
     *
     * @return array<string, int>
     */
    public function dashboardStats(): array
    {
        $scalar = fn (string $sql): int => (int) (($this->db->fetchOne($sql) ?: ['c' => 0])['c'] ?? 0);

        return [
            'total_users' => $scalar('SELECT COUNT(*) AS c FROM users WHERE deleted_at IS NULL'),
            'active_users' => $scalar("SELECT COUNT(*) AS c FROM users WHERE status = 'active' AND deleted_at IS NULL"),
            'locked_users' => $scalar("SELECT COUNT(*) AS c FROM users WHERE status = 'locked' AND deleted_at IS NULL"),
            'total_workspaces' => $scalar('SELECT COUNT(*) AS c FROM workspaces WHERE deleted_at IS NULL'),
            'total_places' => $scalar('SELECT COUNT(*) AS c FROM places WHERE deleted_at IS NULL'),
            'total_events' => $scalar('SELECT COUNT(*) AS c FROM calendar_events WHERE deleted_at IS NULL'),
            'total_plans' => $scalar('SELECT COUNT(*) AS c FROM plans WHERE deleted_at IS NULL'),
            'total_media_files' => $scalar('SELECT COUNT(*) AS c FROM media_files WHERE deleted_at IS NULL'),
            'total_media_bytes' => $scalar('SELECT COALESCE(SUM(size_bytes), 0) AS c FROM media_files WHERE deleted_at IS NULL'),
            'pending_jobs' => $scalar("SELECT COUNT(*) AS c FROM notification_jobs WHERE status = 'pending'"),
            'failed_jobs' => $scalar('SELECT COUNT(*) AS c FROM failed_jobs'),
            'security_alerts' => $scalar("SELECT COUNT(*) AS c FROM security_logs WHERE severity IN ('warning', 'high', 'critical')"),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listUsers(int $limit = 50): array
    {
        $safeLimit = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT id, public_id, display_name, email, status, last_login_at, created_at
             FROM users
             WHERE deleted_at IS NULL
             ORDER BY id DESC
             LIMIT {$safeLimit}"
        );
    }

    /**
     * Khóa tài khoản người dùng và thu hồi toàn bộ phiên đăng nhập ngay lập tức.
     *
     * @param array<string, mixed> $admin
     */
    public function lockUser(array $admin, string $targetPublicId, string $reason, ?Request $request = null): void
    {
        if (!$this->adminAuthz->can($admin, 'admin.users.manage')) {
            throw new AuthorizationException('Bạn không có quyền khóa tài khoản người dùng.');
        }

        $target = $this->db->fetchOne('SELECT id, status FROM users WHERE public_id = :pub AND deleted_at IS NULL LIMIT 1', ['pub' => $targetPublicId]);
        if ($target === null) {
            throw new RuntimeException('Không tìm thấy tài khoản.');
        }
        $targetId = (int) $target['id'];
        if ($targetId === (int) $admin['id']) {
            throw new AuthorizationException('Không thể tự khóa tài khoản quản trị của chính mình.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "UPDATE users SET status = 'locked', locked_reason = :r, locked_at = :now, updated_at = :now WHERE id = :id",
            ['r' => mb_substr(trim($reason), 0, 255, 'UTF-8'), 'now' => $now, 'id' => $targetId]
        );
        $revoked = $this->session->revokeAllForUser($targetId);

        $this->audit->log((int) $admin['id'], 'admin.user_locked', 'user', $targetId, null, 'success', $request, [
            'reason' => $reason,
            'revoked_sessions' => $revoked,
        ]);
    }

    /**
     * @param array<string, mixed> $admin
     */
    public function unlockUser(array $admin, string $targetPublicId, ?Request $request = null): void
    {
        if (!$this->adminAuthz->can($admin, 'admin.users.manage')) {
            throw new AuthorizationException('Bạn không có quyền mở khóa tài khoản.');
        }

        $target = $this->db->fetchOne('SELECT id FROM users WHERE public_id = :pub AND deleted_at IS NULL LIMIT 1', ['pub' => $targetPublicId]);
        if ($target === null) {
            throw new RuntimeException('Không tìm thấy tài khoản.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            "UPDATE users SET status = 'active', locked_reason = NULL, locked_at = NULL, updated_at = :now WHERE id = :id",
            ['now' => $now, 'id' => (int) $target['id']]
        );
        $this->audit->log((int) $admin['id'], 'admin.user_unlocked', 'user', (int) $target['id'], null, 'success', $request);
    }

    /**
     * Gán vai trò quản trị (chỉ Super Admin, chặn tự nâng quyền).
     *
     * @param array<string, mixed> $admin
     */
    public function assignAdminRole(array $admin, int $targetUserId, string $roleCode, ?Request $request = null): void
    {
        if (!$this->adminAuthz->canAssignAdminRole($admin, $targetUserId, $roleCode)) {
            $this->audit->security((int) $admin['id'], 'admin.role_escalation_denied', 'high', $request, [
                'target_user_id' => $targetUserId,
                'role' => $roleCode,
            ]);
            throw new AuthorizationException('Bạn không có quyền gán vai trò quản trị này.');
        }

        $role = $this->db->fetchOne('SELECT id FROM admin_roles WHERE code = :c LIMIT 1', ['c' => $roleCode]);
        if ($role === null) {
            throw new RuntimeException('Vai trò quản trị không tồn tại.');
        }

        $exists = $this->db->fetchOne('SELECT id FROM admin_user_roles WHERE user_id = :u AND admin_role_id = :r', ['u' => $targetUserId, 'r' => (int) $role['id']]);
        if ($exists === null) {
            $this->db->execute(
                'INSERT INTO admin_user_roles (user_id, admin_role_id, assigned_by, created_at) VALUES (:u, :r, :by, :now)',
                ['u' => $targetUserId, 'r' => (int) $role['id'], 'by' => (int) $admin['id'], 'now' => gmdate('Y-m-d H:i:s')]
            );
        }

        $this->audit->log((int) $admin['id'], 'admin.role_assigned', 'user', $targetUserId, null, 'success', $request, ['role' => $roleCode]);
    }

    /**
     * Trả danh sách cấu hình hệ thống: KHÔNG BAO GIỜ trả plaintext cho trường is_secret = 1.
     *
     * @return list<array<string, mixed>>
     */
    public function listSettings(): array
    {
        $rows = $this->db->fetchAll('SELECT setting_key, setting_value, is_secret, description, updated_at FROM system_settings ORDER BY setting_key ASC');
        foreach ($rows as &$r) {
            if (!empty($r['is_secret'])) {
                $r['setting_value'] = '••••••••';
            }
        }
        unset($r);
        return $rows;
    }

    /**
     * @param array<string, mixed> $admin
     */
    public function updateSetting(array $admin, string $key, string $value, ?Request $request = null): void
    {
        if (!$this->adminAuthz->can($admin, 'admin.settings.manage')) {
            throw new AuthorizationException('Bạn không có quyền thay đổi cấu hình hệ thống.');
        }

        $row = $this->db->fetchOne('SELECT id, is_secret FROM system_settings WHERE setting_key = :k LIMIT 1', ['k' => $key]);
        if ($row === null) {
            throw new RuntimeException('Khóa cấu hình không tồn tại.');
        }

        $this->db->execute(
            'UPDATE system_settings SET setting_value = :v, updated_by = :by, updated_at = :now WHERE id = :id',
            ['v' => $value, 'by' => (int) $admin['id'], 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $row['id']]
        );
        $this->audit->log((int) $admin['id'], 'admin.setting_updated', 'system_setting', (int) $row['id'], null, 'success', $request, [
            'setting_key' => $key,
            'is_secret' => !empty($row['is_secret']),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentAuditLogs(int $limit = 50): array
    {
        $safe = max(1, min(200, $limit));
        return $this->db->fetchAll(
            "SELECT al.*, u.display_name AS actor_name
             FROM audit_logs al
             LEFT JOIN users u ON u.id = al.actor_id
             ORDER BY al.id DESC
             LIMIT {$safe}"
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentSecurityLogs(int $limit = 50): array
    {
        $safe = max(1, min(200, $limit));
        return $this->db->fetchAll("SELECT * FROM security_logs ORDER BY id DESC LIMIT {$safe}");
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentFailedJobs(int $limit = 50): array
    {
        $safe = max(1, min(200, $limit));
        return $this->db->fetchAll("SELECT * FROM failed_jobs ORDER BY id DESC LIMIT {$safe}");
    }
}
