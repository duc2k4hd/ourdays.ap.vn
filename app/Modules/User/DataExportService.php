<?php

declare(strict_types=1);

namespace App\Modules\User;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;

/**
 * Xuất dữ liệu cá nhân thuộc quyền sở hữu của người dùng (Privacy by Design).
 */
final class DataExportService
{
    public function __construct(
        private readonly Database $db,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    public function exportPersonalData(array $user, ?Request $request = null): array
    {
        $uid = (int) $user['id'];

        $payload = [
            'exported_at_utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'profile' => [
                'public_id' => $user['public_id'],
                'display_name' => $user['display_name'],
                'email' => $user['email'],
                'locale' => $user['locale'],
                'timezone' => $user['timezone'],
                'created_at' => $user['created_at'],
            ],
            'places' => $this->db->fetchAll('SELECT name, address_detail, visit_status, personal_rating, short_description, detailed_notes, created_at FROM places WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'contacts' => $this->db->fetchAll('SELECT full_name, nickname, relationship_group, phone, email, hobbies, notes FROM contacts WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'birthdays' => $this->db->fetchAll('SELECT person_name, calendar_type, birth_day, birth_month, birth_year, notes FROM birthdays WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'anniversaries' => $this->db->fetchAll('SELECT title, start_date, count_mode, description FROM anniversaries WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'memories' => $this->db->fetchAll('SELECT title, memory_date, content, location_text FROM memories WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'notes' => $this->db->fetchAll('SELECT title, content_markdown, version, updated_at FROM notes WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
            'tasks' => $this->db->fetchAll('SELECT title, due_date, is_completed, created_at FROM tasks WHERE created_by = :uid AND deleted_at IS NULL', ['uid' => $uid]),
        ];

        $this->audit->log($uid, 'user.data_exported', 'user', $uid, null, 'success', $request);
        return $payload;
    }
}
