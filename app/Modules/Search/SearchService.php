<?php

declare(strict_types=1);

namespace App\Modules\Search;

use App\Core\Database;
use App\Support\Str;

/**
 * Tìm kiếm toàn cục (Global Search & Command Palette) xuyên suốt các module.
 * BẮT BUỘC lọc theo phạm vi quyền truy cập thực tế qua bảng resources + workspace_members + resource_permissions.
 */
final class SearchService
{
    private const TYPE_URL_MAP = [
        'place' => '/places/',
        'plan' => '/plans/',
        'contact' => '/contacts',
        'birthday' => '/birthdays',
        'anniversary' => '/anniversaries',
        'event' => '/calendar',
        'task' => '/tasks',
        'expense' => '/expenses',
        'memory' => '/memories',
        'note' => '/notes',
        'wishlist' => '/wishlists',
        'collection' => '/collections',
    ];

    private const TYPE_LABEL_MAP = [
        'place' => 'Địa điểm',
        'plan' => 'Kế hoạch',
        'contact' => 'Danh bạ',
        'birthday' => 'Sinh nhật',
        'anniversary' => 'Ngày kỷ niệm',
        'event' => 'Sự kiện',
        'task' => 'Công việc',
        'expense' => 'Chi phí',
        'memory' => 'Nhật ký',
        'note' => 'Ghi chú',
        'wishlist' => 'Mong muốn',
        'collection' => 'Bộ sưu tập',
    ];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * @return list<array{public_id: string, type: string, type_label: string, title: string, workspace_name: string, url: string}>
     */
    public function search(int $userId, string $query, ?int $workspaceId = null, int $limit = 30): array
    {
        $raw = trim($query);
        if ($raw === '') {
            return [];
        }

        $norm = Str::normalizeVietnamese($raw);
        $now = gmdate('Y-m-d H:i:s');
        $safeLimit = max(1, min(50, $limit));

        // Chỉ tìm trong tài nguyên người dùng thực sự có quyền xem (loại trừ gift_ideas khỏi tìm kiếm chung để không lộ quà ẩn)
        $where = [
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            "w.status = 'active'",
            "r.resource_type <> 'gift'",
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'r.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $rows = $this->db->fetchAll(
            "SELECT DISTINCT r.public_id, r.resource_type, r.title_snapshot, w.name AS workspace_name
             FROM resources r
             INNER JOIN workspaces w ON w.id = r.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = r.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = r.id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY r.updated_at DESC
             LIMIT 300',
            $params
        );

        $results = [];
        foreach ($rows as $row) {
            $title = (string) ($row['title_snapshot'] ?? '');
            if ($title === '') {
                continue;
            }
            $normTitle = Str::normalizeVietnamese($title);
            if (!str_contains($normTitle, $norm) && !str_contains(mb_strtolower($title, 'UTF-8'), mb_strtolower($raw, 'UTF-8'))) {
                continue;
            }

            $type = (string) $row['resource_type'];
            $baseUrl = self::TYPE_URL_MAP[$type] ?? '/dashboard';
            $url = str_ends_with($baseUrl, '/') ? $baseUrl . $row['public_id'] : $baseUrl;

            $results[] = [
                'public_id' => (string) $row['public_id'],
                'type' => $type,
                'type_label' => self::TYPE_LABEL_MAP[$type] ?? $type,
                'title' => $title,
                'workspace_name' => (string) $row['workspace_name'],
                'url' => $url,
            ];

            if (count($results) >= $safeLimit) {
                break;
            }
        }

        return $results;
    }
}
