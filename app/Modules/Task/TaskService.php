<?php

declare(strict_types=1);

namespace App\Modules\Task;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Str;

final class TaskService
{
    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listTasks(int $userId, ?int $workspaceId = null, ?string $filter = null): array
    {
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
        if ($filter === 'completed') {
            $where[] = 't.is_completed = 1';
        } elseif ($filter === 'open') {
            $where[] = 't.is_completed = 0';
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT t.*, r.public_id, w.name AS workspace_name, u.display_name AS assignee_name
             FROM tasks t
             INNER JOIN resources r ON r.id = t.resource_id
             INNER JOIN workspaces w ON w.id = t.workspace_id
             LEFT JOIN users u ON u.id = t.assignee_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = t.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = t.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY t.is_completed ASC, COALESCE(t.due_date, \'9999-12-31\') ASC, t.priority DESC, t.id DESC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int, public_id: string}
     */
    public function createTask(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo công việc trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'task', 'workspace', $title);
            $db->execute(
                'INSERT INTO tasks (resource_id, workspace_id, parent_task_id, title, normalized_title, description, status, priority, due_date, assignee_id, is_completed, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :pid, :title, :ntitle, :desc, :st, :prio, :due, :aid, 0, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'pid' => !empty($input['parent_task_id']) ? (int) $input['parent_task_id'] : null,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'st' => 'todo',
                    'prio' => max(1, min(3, (int) ($input['priority'] ?? 2))),
                    'due' => !empty($input['due_date']) ? (string) $input['due_date'] : null,
                    'aid' => !empty($input['assignee_id']) ? (int) $input['assignee_id'] : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $tid = $db->lastInsertId();
            $rRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return ['id' => $tid, 'resource_id' => $resourceId, 'public_id' => (string) ($rRow['public_id'] ?? '')];
        });

        $this->audit->log($actorId, 'task.created', 'task', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    /**
     * Đánh dấu hoàn thành / chưa hoàn thành trực tiếp ngay trên danh sách.
     *
     * @param array<string, mixed> $actor
     */
    public function toggleComplete(array $actor, string $publicId): bool
    {
        $task = $this->db->fetchOne(
            'SELECT t.id, t.resource_id, t.is_completed FROM tasks t INNER JOIN resources r ON r.id = t.resource_id WHERE r.public_id = :pub AND t.deleted_at IS NULL LIMIT 1',
            ['pub' => $publicId]
        );
        if ($task === null || !$this->authz->canResource($actor, (int) $task['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền cập nhật công việc này.');
        }

        $next = empty($task['is_completed']) ? 1 : 0;
        $now = gmdate('Y-m-d H:i:s');
        $this->db->execute(
            'UPDATE tasks SET is_completed = :done, status = :st, completed_at = :cat, updated_at = :now WHERE id = :id',
            [
                'done' => $next,
                'st' => $next === 1 ? 'done' : 'todo',
                'cat' => $next === 1 ? $now : null,
                'now' => $now,
                'id' => (int) $task['id'],
            ]
        );
        return $next === 1;
    }
}
