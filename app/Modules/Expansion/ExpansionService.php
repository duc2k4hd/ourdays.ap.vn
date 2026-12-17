<?php

declare(strict_types=1);

namespace App\Modules\Expansion;

use App\Core\Database;
use App\Modules\Content\ContentService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\PlaceService;
use App\Modules\Plan\PlanService;
use App\Modules\Task\TaskService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Ulid;
use RuntimeException;

/**
 * Dịch vụ cho các module mở rộng đời sống cá nhân:
 * Quick Capture Inbox (+ convert), Habits, Goals, Milestones, Important Dates,
 * Saved Links, Ideas, Life Timeline, Personal Insights & Module Manager.
 */
final class ExpansionService
{
    public const OPTIONAL_MODULES = [
        'places' => 'Địa điểm',
        'plans' => 'Kế hoạch đi chơi',
        'calendar' => 'Lịch',
        'contacts' => 'Mọi người',
        'birthdays' => 'Sinh nhật',
        'anniversaries' => 'Ngày kỷ niệm',
        'tasks' => 'Công việc',
        'expenses' => 'Chi phí chung',
        'memories' => 'Nhật ký & Kỷ niệm',
        'notes' => 'Ghi chú',
        'collections' => 'Bộ sưu tập',
        'wishlists' => 'Danh sách mong muốn',
        'gifts' => 'Ý tưởng quà tặng',
        'reminders' => 'Lời nhắc thông minh',
        'automations' => 'Tự động hóa',
        'inbox' => 'Hộp lưu nhanh (Inbox)',
        'habits' => 'Thói quen',
        'goals' => 'Mục tiêu',
        'milestones' => 'Cột mốc cuộc sống',
        'important_dates' => 'Ngày quan trọng',
        'saved_links' => 'Đường dẫn đã lưu',
        'ideas' => 'Ý tưởng',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly PlaceService $places,
        private readonly TaskService $tasks,
        private readonly PlanService $plans,
        private readonly ContentService $content
    ) {
    }

    // ==================== QUICK CAPTURE INBOX ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listInbox(int $userId): array
    {
        return $this->db->fetchAll(
            "SELECT * FROM inbox_items WHERE user_id = :uid AND status = 'open' ORDER BY id DESC LIMIT 100",
            ['uid' => $userId]
        );
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function captureInbox(array $actor, int $workspaceId, string $content, string $kind = 'note', ?string $url = null): string
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền lưu vào Inbox trong không gian này.');
        }

        $safeUrl = $this->sanitizeHttpUrl($url);
        $publicId = Ulid::generate();
        $now = gmdate('Y-m-d H:i:s');

        $this->db->execute(
            'INSERT INTO inbox_items (public_id, workspace_id, user_id, content, item_kind, url, status, created_at, updated_at)
             VALUES (:pub, :wid, :uid, :c, :k, :u, :st, :cr, :up)',
            [
                'pub' => $publicId,
                'wid' => $workspaceId,
                'uid' => (int) $actor['id'],
                'c' => mb_substr(trim($content), 0, 500, 'UTF-8'),
                'k' => in_array($kind, ['place', 'task', 'note', 'plan', 'link', 'idea'], true) ? $kind : 'note',
                'u' => $safeUrl,
                'st' => 'open',
                'cr' => $now,
                'up' => $now,
            ]
        );
        return $publicId;
    }

    /**
     * Chuyển nhanh một mục Inbox thành Địa điểm, Công việc, Ghi chú hoặc Kế hoạch.
     *
     * @param array<string, mixed> $actor
     */
    public function convertInboxItem(array $actor, string $publicId, string $targetType): string
    {
        $item = $this->db->fetchOne(
            "SELECT * FROM inbox_items WHERE public_id = :pub AND user_id = :uid AND status = 'open' LIMIT 1",
            ['pub' => $publicId, 'uid' => (int) $actor['id']]
        );
        if ($item === null) {
            throw new RuntimeException('Không tìm thấy mục Inbox hợp lệ.');
        }

        $wsId = (int) $item['workspace_id'];
        $text = (string) $item['content'];

        $createdPublicId = match ($targetType) {
            'place' => (string) $this->places->create($actor, $wsId, ['name' => mb_substr($text, 0, 180, 'UTF-8'), 'google_maps_url' => $item['url']])['public_id'],
            'task' => $this->tasks->createTask($actor, $wsId, ['title' => mb_substr($text, 0, 200, 'UTF-8')])['public_id'],
            'note' => $this->content->createNote($actor, $wsId, ['title' => mb_substr($text, 0, 120, 'UTF-8'), 'content_markdown' => $text])['public_id'],
            'plan' => (string) $this->plans->createPlan($actor, $wsId, ['title' => mb_substr($text, 0, 180, 'UTF-8')])['public_id'],
            default => throw new RuntimeException('Loại chuyển đổi không hỗ trợ.'),
        };

        $this->db->execute(
            "UPDATE inbox_items SET status = 'converted', converted_to_type = :t, converted_to_id = :cid, updated_at = :now WHERE id = :id",
            ['t' => $targetType, 'cid' => $createdPublicId, 'now' => gmdate('Y-m-d H:i:s'), 'id' => (int) $item['id']]
        );

        return $createdPublicId;
    }

    // ==================== HABITS, GOALS, MILESTONES, IMPORTANT DATES, LINKS, IDEAS ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listScoped(string $table, int $userId, ?int $workspaceId = null): array
    {
        if (!in_array($table, ['habits', 'goals', 'milestones', 'important_dates', 'saved_links', 'ideas'], true)) {
            return [];
        }
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            't.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 't.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT t.*, r.public_id, w.name AS workspace_name
             FROM {$table} t
             INNER JOIN resources r ON r.id = t.resource_id
             INNER JOIN workspaces w ON w.id = t.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = t.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = t.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY t.id DESC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function createHabit(array $actor, int $workspaceId, string $title, string $frequency = 'daily'): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền tạo thói quen.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $title, $frequency, $now): int {
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'habit', 'workspace', $title);
            $db->execute(
                'INSERT INTO habits (resource_id, workspace_id, title, frequency, is_active, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :f, 1, :uid, :c, :u)',
                ['rid' => $rid, 'wid' => $workspaceId, 't' => trim($title), 'f' => $frequency, 'uid' => (int) $actor['id'], 'c' => $now, 'u' => $now]
            );
            return $db->lastInsertId();
        });
    }

    public function logHabitToday(int $userId, int $habitId, ?string $dateYmd = null): void
    {
        $today = $dateYmd ?? date('Y-m-d');
        $exists = $this->db->fetchOne('SELECT id FROM habit_entries WHERE habit_id = :h AND user_id = :u AND entry_date = :d', ['h' => $habitId, 'u' => $userId, 'd' => $today]);
        if ($exists === null) {
            $this->db->execute(
                'INSERT INTO habit_entries (habit_id, user_id, entry_date, created_at) VALUES (:h, :u, :d, :now)',
                ['h' => $habitId, 'u' => $userId, 'd' => $today, 'now' => gmdate('Y-m-d H:i:s')]
            );
        }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function createGoal(array $actor, int $workspaceId, array $input): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền tạo mục tiêu.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $input, $now): int {
            $title = trim((string) $input['title']);
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'goal', 'workspace', $title);
            $db->execute(
                'INSERT INTO goals (resource_id, workspace_id, title, horizon, target_date, progress, status, notes, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :h, :td, :p, :st, :n, :uid, :c, :u)',
                [
                    'rid' => $rid, 'wid' => $workspaceId, 't' => $title,
                    'h' => (string) ($input['horizon'] ?? 'yearly'),
                    'td' => !empty($input['target_date']) ? (string) $input['target_date'] : null,
                    'p' => max(0, min(100, (int) ($input['progress'] ?? 0))),
                    'st' => 'in_progress',
                    'n' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => (int) $actor['id'], 'c' => $now, 'u' => $now,
                ]
            );
            return $db->lastInsertId();
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function createMilestone(array $actor, int $workspaceId, array $input): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền tạo cột mốc.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $input, $now): int {
            $title = trim((string) $input['title']);
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'milestone', 'workspace', $title);
            $db->execute(
                'INSERT INTO milestones (resource_id, workspace_id, title, category, milestone_date, notes, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :cat, :dt, :n, :uid, :c, :u)',
                [
                    'rid' => $rid, 'wid' => $workspaceId, 't' => $title,
                    'cat' => (string) ($input['category'] ?? 'personal'),
                    'dt' => (string) ($input['milestone_date'] ?? date('Y-m-d')),
                    'n' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => (int) $actor['id'], 'c' => $now, 'u' => $now,
                ]
            );
            return $db->lastInsertId();
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     */
    public function createImportantDate(array $actor, int $workspaceId, array $input): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền tạo ngày quan trọng.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $input, $now): int {
            $title = trim((string) $input['title']);
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'important_date', 'workspace', $title);
            $db->execute(
                'INSERT INTO important_dates (resource_id, workspace_id, title, category, event_date, repeat_yearly, notes, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :cat, :dt, :rep, :n, :uid, :c, :u)',
                [
                    'rid' => $rid, 'wid' => $workspaceId, 't' => $title,
                    'cat' => (string) ($input['category'] ?? 'renewal'),
                    'dt' => (string) ($input['event_date'] ?? date('Y-m-d')),
                    'rep' => !empty($input['repeat_yearly']) ? 1 : 0,
                    'n' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => (int) $actor['id'], 'c' => $now, 'u' => $now,
                ]
            );
            return $db->lastInsertId();
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function createSavedLink(array $actor, int $workspaceId, string $title, string $url, string $category = 'reference', ?string $notes = null): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền lưu đường dẫn.');
        }
        $safeUrl = $this->sanitizeHttpUrl($url);
        if ($safeUrl === null) {
            throw new RuntimeException('URL chỉ chấp nhận giao thức http:// hoặc https://.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $title, $safeUrl, $category, $notes, $now): int {
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'saved_link', 'workspace', $title);
            $db->execute(
                'INSERT INTO saved_links (resource_id, workspace_id, title, url, category, notes, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :u, :cat, :n, :uid, :c, :up)',
                ['rid' => $rid, 'wid' => $workspaceId, 't' => trim($title), 'u' => $safeUrl, 'cat' => $category, 'n' => $notes, 'uid' => (int) $actor['id'], 'c' => $now, 'up' => $now]
            );
            return $db->lastInsertId();
        });
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function createIdea(array $actor, int $workspaceId, string $title, string $category = 'outing', ?string $notes = null): int
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Không có quyền tạo ý tưởng.');
        }
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->transaction(function (Database $db) use ($workspaceId, $actor, $title, $category, $notes, $now): int {
            $rid = $this->sharing->registerResource($workspaceId, (int) $actor['id'], 'idea', 'workspace', $title);
            $db->execute(
                'INSERT INTO ideas (resource_id, workspace_id, title, category, notes, status, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :t, :cat, :n, :st, :uid, :c, :u)',
                ['rid' => $rid, 'wid' => $workspaceId, 't' => trim($title), 'cat' => $category, 'n' => $notes, 'st' => 'open', 'uid' => (int) $actor['id'], 'c' => $now, 'u' => $now]
            );
            return $db->lastInsertId();
        });
    }

    // ==================== LIFE TIMELINE & PERSONAL INSIGHTS ====================

    /**
     * Dòng thời gian cuộc sống tổng hợp từ kỷ niệm, cột mốc và chuyến đi trong phạm vi quyền.
     *
     * @return list<array{date: string, type: string, title: string}>
     */
    public function buildLifeTimeline(int $userId, ?int $workspaceId = null): array
    {
        $entries = [];
        foreach ($this->content->listMemories($userId, $workspaceId) as $m) {
            $entries[] = ['date' => (string) $m['memory_date'], 'type' => 'Kỷ niệm', 'title' => (string) $m['title']];
        }
        foreach ($this->listScoped('milestones', $userId, $workspaceId) as $ms) {
            $entries[] = ['date' => (string) $ms['milestone_date'], 'type' => 'Cột mốc', 'title' => (string) $ms['title']];
        }
        foreach ($this->plans->listPlans($userId, $workspaceId) as $pl) {
            if (!empty($pl['start_date'])) {
                $entries[] = ['date' => (string) $pl['start_date'], 'type' => 'Kế hoạch', 'title' => (string) $pl['title']];
            }
        }
        usort($entries, static fn (array $a, array $b): int => strcmp($b['date'], $a['date']));
        return array_slice($entries, 0, 100);
    }

    /**
     * Thống kê thực tế từ dữ liệu người dùng có quyền truy cập (không suy diễn sức khỏe/tính cách).
     *
     * @return array<string, int>
     */
    public function personalInsights(int $userId, ?int $workspaceId = null): array
    {
        $wsFilter = $workspaceId !== null ? ' AND workspace_id = :wid' : '';
        $params = ['uid' => $userId];
        if ($workspaceId !== null) {
            $params['wid'] = $workspaceId;
        }
        $count = fn (string $sql): int => (int) (($this->db->fetchOne($sql, $params) ?: ['c' => 0])['c'] ?? 0);

        return [
            'places_saved' => $count("SELECT COUNT(*) AS c FROM places WHERE created_by = :uid AND deleted_at IS NULL{$wsFilter}"),
            'places_visited' => $count("SELECT COUNT(*) AS c FROM places WHERE created_by = :uid AND visit_count > 0 AND deleted_at IS NULL{$wsFilter}"),
            'plans_total' => $count("SELECT COUNT(*) AS c FROM plans WHERE created_by = :uid AND deleted_at IS NULL{$wsFilter}"),
            'memories_saved' => $count("SELECT COUNT(*) AS c FROM memories WHERE created_by = :uid AND deleted_at IS NULL{$wsFilter}"),
            'tasks_completed' => $count("SELECT COUNT(*) AS c FROM tasks WHERE created_by = :uid AND is_completed = 1 AND deleted_at IS NULL{$wsFilter}"),
            'goals_total' => $count("SELECT COUNT(*) AS c FROM goals WHERE created_by = :uid AND deleted_at IS NULL{$wsFilter}"),
            'milestones_total' => $count("SELECT COUNT(*) AS c FROM milestones WHERE created_by = :uid AND deleted_at IS NULL{$wsFilter}"),
        ];
    }

    // ==================== MODULE MANAGER ====================

    /**
     * @return list<string>
     */
    public function getEnabledModules(int $userId): array
    {
        $row = $this->db->fetchOne('SELECT enabled_modules_json FROM user_module_preferences WHERE user_id = :u LIMIT 1', ['u' => $userId]);
        if ($row === null) {
            return array_keys(self::OPTIONAL_MODULES);
        }
        $decoded = json_decode((string) $row['enabled_modules_json'], true);
        return is_array($decoded) ? array_values($decoded) : array_keys(self::OPTIONAL_MODULES);
    }

    /**
     * @param list<string> $moduleKeys
     */
    public function saveEnabledModules(int $userId, array $moduleKeys, string $defaultHome = '/dashboard'): void
    {
        $valid = array_values(array_intersect($moduleKeys, array_keys(self::OPTIONAL_MODULES)));
        $safeHome = in_array($defaultHome, ['/dashboard', '/today', '/places', '/calendar', '/inbox'], true) ? $defaultHome : '/dashboard';
        $now = gmdate('Y-m-d H:i:s');

        $exists = $this->db->fetchOne('SELECT user_id FROM user_module_preferences WHERE user_id = :u', ['u' => $userId]);
        if ($exists !== null) {
            $this->db->execute(
                'UPDATE user_module_preferences SET enabled_modules_json = :m, default_home_route = :h, updated_at = :now WHERE user_id = :u',
                ['m' => json_encode($valid), 'h' => $safeHome, 'now' => $now, 'u' => $userId]
            );
        } else {
            $this->db->execute(
                'INSERT INTO user_module_preferences (user_id, enabled_modules_json, default_home_route, updated_at) VALUES (:u, :m, :h, :now)',
                ['u' => $userId, 'm' => json_encode($valid), 'h' => $safeHome, 'now' => $now]
            );
        }
    }

    private function sanitizeHttpUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }
        $trimmed = trim($url);
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        return mb_substr($trimmed, 0, 500, 'UTF-8');
    }
}
