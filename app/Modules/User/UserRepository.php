<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Core\Database;

final class UserRepository
{
    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findById(int $id): ?array
    {
        return $this->db->fetchOne(
            'SELECT u.*, s.place_default_view, s.sidebar_collapsed, s.anniversary_count_mode, s.leap_day_birthday_policy, s.dashboard_layout_json
             FROM users u
             LEFT JOIN user_settings s ON s.user_id = u.id
             WHERE u.id = :id AND u.deleted_at IS NULL
             LIMIT 1',
            ['id' => $id]
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findActiveById(int $id): ?array
    {
        $user = $this->findById($id);
        if ($user === null || $user['status'] !== 'active') {
            return null;
        }
        return $user;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByIdentity(string $provider, string $subject): ?array
    {
        return $this->db->fetchOne(
            'SELECT u.*
             FROM users u
             INNER JOIN user_identities ui ON ui.user_id = u.id
             WHERE ui.provider = :provider AND ui.provider_subject = :sub AND u.deleted_at IS NULL
             LIMIT 1',
            ['provider' => $provider, 'sub' => $subject]
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateProfile(int $userId, array $data): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $sets = ['updated_at = :updated_at'];
        $params = ['id' => $userId, 'updated_at' => $now];

        $allowed = ['display_name', 'is_display_name_custom', 'locale', 'timezone', 'theme'];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $data[$col];
            }
        }

        $sql = 'UPDATE users SET ' . implode(', ', $sets) . ' WHERE id = :id AND deleted_at IS NULL';
        $this->db->execute($sql, $params);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function updateSettings(int $userId, array $data): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $sets = ['updated_at = :updated_at'];
        $params = ['uid' => $userId, 'updated_at' => $now];

        $allowed = ['place_default_view', 'sidebar_collapsed', 'anniversary_count_mode', 'leap_day_birthday_policy', 'dashboard_layout_json'];
        foreach ($allowed as $col) {
            if (array_key_exists($col, $data)) {
                $sets[] = "{$col} = :{$col}";
                $params[$col] = $data[$col];
            }
        }

        $sql = 'UPDATE user_settings SET ' . implode(', ', $sets) . ' WHERE user_id = :uid';
        $this->db->execute($sql, $params);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listActiveSessions(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT id, ip_address, device_label, last_activity_at, expires_at, created_at
             FROM user_sessions
             WHERE user_id = :uid AND revoked_at IS NULL AND expires_at > :now
             ORDER BY last_activity_at DESC',
            ['uid' => $userId, 'now' => gmdate('Y-m-d H:i:s')]
        );
    }

    public function revokeSession(int $userId, string $sessionHash): bool
    {
        $affected = $this->db->execute(
            'UPDATE user_sessions SET revoked_at = :now WHERE id = :id AND user_id = :uid AND revoked_at IS NULL',
            ['now' => gmdate('Y-m-d H:i:s'), 'id' => $sessionHash, 'uid' => $userId]
        );
        return $affected > 0;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function recentLoginHistory(int $userId, int $limit = 15): array
    {
        $safeLimit = max(1, min(50, $limit));
        return $this->db->fetchAll(
            "SELECT provider, ip_address, user_agent, status, failure_reason, created_at
             FROM login_history
             WHERE user_id = :uid
             ORDER BY id DESC
             LIMIT {$safeLimit}",
            ['uid' => $userId]
        );
    }
}
