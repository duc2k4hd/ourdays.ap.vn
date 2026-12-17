<?php

declare(strict_types=1);

namespace App\Modules\Plan;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\PlaceRepository;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Money;
use App\Support\Str;
use RuntimeException;

final class PlanService
{
    public const STATUSES = [
        'idea' => 'Ý tưởng',
        'planning' => 'Đang lên kế hoạch',
        'pending_confirmation' => 'Chờ xác nhận',
        'confirmed' => 'Đã xác nhận',
        'in_progress' => 'Đang thực hiện',
        'completed' => 'Hoàn thành',
        'postponed' => 'Hoãn',
        'cancelled' => 'Hủy',
    ];

    public const RSVP_STATUSES = [
        'invited' => 'Đã mời',
        'accepted' => 'Đồng ý',
        'maybe' => 'Có thể tham gia',
        'declined' => 'Từ chối',
        'pending' => 'Chưa phản hồi',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly PlaceRepository $places,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listPlans(int $userId, ?int $workspaceId = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'p.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];
        if ($workspaceId !== null) {
            $where[] = 'p.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT p.*, r.public_id, w.name AS workspace_name, u.display_name AS organizer_name
             FROM plans p
             INNER JOIN resources r ON r.id = p.resource_id
             INNER JOIN workspaces w ON w.id = p.workspace_id
             INNER JOIN users u ON u.id = p.organizer_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = p.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = p.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY COALESCE(p.start_date, p.created_at) DESC, p.id DESC',
            $params
        );
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT p.*, r.public_id, r.owner_id, r.visibility, w.name AS workspace_name, u.display_name AS organizer_name
             FROM plans p
             INNER JOIN resources r ON r.id = p.resource_id
             INNER JOIN workspaces w ON w.id = p.workspace_id
             INNER JOIN users u ON u.id = p.organizer_id
             WHERE r.public_id = :pub AND p.deleted_at IS NULL AND r.deleted_at IS NULL
             LIMIT 1',
            ['pub' => $publicId]
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    public function createPlan(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo kế hoạch trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $rawStatus = (string) ($input['status'] ?? 'planning');
        $status = isset(self::STATUSES[$rawStatus]) ? $rawStatus : 'planning';
        $budget = isset($input['budget_amount']) && trim((string) $input['budget_amount']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['budget_amount']))
            : null;
        $now = gmdate('Y-m-d H:i:s');

        $pubId = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $status, $budget, $input, $now): string {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'plan', 'workspace', $title);
            $db->execute(
                'INSERT INTO plans (resource_id, workspace_id, title, normalized_title, description, start_date, end_date, organizer_id, budget_amount, currency, transport_notes, status, version, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :title, :ntitle, :desc, :sd, :ed, :org, :bud, :curr, :trans, :st, 1, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'sd' => !empty($input['start_date']) ? (string) $input['start_date'] : null,
                    'ed' => !empty($input['end_date']) ? (string) $input['end_date'] : null,
                    'org' => $actorId,
                    'bud' => $budget,
                    'curr' => 'VND',
                    'trans' => !empty($input['transport_notes']) ? trim((string) $input['transport_notes']) : null,
                    'st' => $status,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $planId = $db->lastInsertId();

            // Người tổ chức mặc định xác nhận tham gia
            $db->execute(
                'INSERT INTO plan_members (plan_id, user_id, rsvp_status, responded_at) VALUES (:pid, :uid, :st, :now)',
                ['pid' => $planId, 'uid' => $actorId, 'st' => 'accepted', 'now' => $now]
            );

            $resRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return (string) ($resRow['public_id'] ?? '');
        });

        $this->audit->log($actorId, 'plan.created', 'plan', null, $workspaceId, 'success', $request, ['title' => $title]);
        return (array) $this->findByPublicId($pubId);
    }

    /**
     * Thêm mục lịch trình. Nếu gắn địa điểm đã lưu, chỉ lưu snapshot giới hạn (tên/địa chỉ/tọa độ),
     * tuyệt đối KHÔNG cấp quyền xem ghi chú riêng tư hay dữ liệu gốc của địa điểm cho thành viên kế hoạch.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     * @param array<string, mixed> $input
     */
    public function addItineraryItem(array $actor, array $plan, array $input): int
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền chỉnh sửa lịch trình kế hoạch này.');
        }

        $placeId = null;
        $snapshotJson = null;
        $title = trim((string) ($input['title'] ?? ''));

        if (!empty($input['place_public_id']) && is_string($input['place_public_id'])) {
            $place = $this->places->findByPublicId($input['place_public_id'], (int) $actor['id']);
            if ($place === null || !$this->authz->canResource($actor, (int) $place['resource_id'], 'view')) {
                throw new AuthorizationException('Bạn không có quyền tham chiếu địa điểm này.');
            }
            $placeId = (int) $place['id'];
            if ($title === '') {
                $title = (string) $place['name'];
            }
            // Chỉ chụp thông tin giới hạn (snapshot) -> không làm lộ detailed_notes riêng tư
            $snapshotJson = (string) json_encode([
                'name' => $place['name'],
                'address_detail' => $place['address_detail'] ?? null,
                'latitude' => $place['latitude'] ?? null,
                'longitude' => $place['longitude'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
        }

        if ($title === '') {
            throw new RuntimeException('Tiêu đề mốc lịch trình không được để trống.');
        }

        $planId = (int) $plan['id'];
        $dayNum = max(1, (int) ($input['day_number'] ?? 1));
        $maxSort = $this->db->fetchOne('SELECT MAX(sort_order) AS m FROM plan_itinerary_items WHERE plan_id = :pid AND day_number = :d', ['pid' => $planId, 'd' => $dayNum]);
        $nextOrder = ((int) ($maxSort['m'] ?? 0)) + 1;

        $cost = isset($input['estimated_cost']) && trim((string) $input['estimated_cost']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['estimated_cost']))
            : null;

        $this->db->execute(
            'INSERT INTO plan_itinerary_items (plan_id, day_number, title, place_id, place_snapshot_json, start_time, end_time, estimated_cost, notes, sort_order, created_at)
             VALUES (:pid, :day, :title, :plid, :snap, :st, :et, :cost, :notes, :ord, :now)',
            [
                'pid' => $planId,
                'day' => $dayNum,
                'title' => $title,
                'plid' => $placeId,
                'snap' => $snapshotJson,
                'st' => !empty($input['start_time']) ? (string) $input['start_time'] : null,
                'et' => !empty($input['end_time']) ? (string) $input['end_time'] : null,
                'cost' => $cost,
                'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                'ord' => $nextOrder,
                'now' => gmdate('Y-m-d H:i:s'),
            ]
        );
        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     */
    public function addChecklistItem(array $actor, array $plan, string $title, ?int $assigneeId = null): int
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền thêm checklist.');
        }

        $this->db->execute(
            'INSERT INTO plan_checklists (plan_id, title, assignee_id, is_completed, sort_order, created_at)
             VALUES (:pid, :title, :aid, 0, 0, :now)',
            ['pid' => (int) $plan['id'], 'title' => trim($title), 'aid' => $assigneeId, 'now' => gmdate('Y-m-d H:i:s')]
        );
        return $this->db->lastInsertId();
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     */
    public function setRsvp(array $actor, array $plan, string $status): void
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'view')) {
            throw new AuthorizationException('Bạn không có quyền phản hồi kế hoạch này.');
        }
        if (!isset(self::RSVP_STATUSES[$status])) {
            throw new RuntimeException('Trạng thái RSVP không hợp lệ.');
        }

        $planId = (int) $plan['id'];
        $userId = (int) $actor['id'];
        $now = gmdate('Y-m-d H:i:s');
        $exists = $this->db->fetchOne('SELECT id FROM plan_members WHERE plan_id = :pid AND user_id = :uid', ['pid' => $planId, 'uid' => $userId]);
        if ($exists !== null) {
            $this->db->execute('UPDATE plan_members SET rsvp_status = :st, responded_at = :now WHERE id = :id', ['st' => $status, 'now' => $now, 'id' => (int) $exists['id']]);
        } else {
            $this->db->execute('INSERT INTO plan_members (plan_id, user_id, rsvp_status, responded_at) VALUES (:pid, :uid, :st, :now)', ['pid' => $planId, 'uid' => $userId, 'st' => $status, 'now' => $now]);
        }
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     * @param list<string> $options
     */
    public function createPoll(array $actor, array $plan, string $question, array $options): int
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền tạo bình chọn.');
        }

        $cleanOptions = array_values(array_filter(array_map('trim', $options), static fn (string $s): bool => $s !== ''));
        if (count($cleanOptions) < 2) {
            throw new RuntimeException('Bình chọn cần ít nhất 2 lựa chọn.');
        }

        return $this->db->transaction(function (Database $db) use ($plan, $actor, $question, $cleanOptions): int {
            $db->execute(
                'INSERT INTO polls (plan_id, question, is_closed, created_by, created_at) VALUES (:pid, :q, 0, :uid, :now)',
                ['pid' => (int) $plan['id'], 'q' => trim($question), 'uid' => (int) $actor['id'], 'now' => gmdate('Y-m-d H:i:s')]
            );
            $pollId = $db->lastInsertId();
            foreach ($cleanOptions as $opt) {
                $db->execute('INSERT INTO poll_options (poll_id, label) VALUES (:pid, :lbl)', ['pid' => $pollId, 'lbl' => $opt]);
            }
            return $pollId;
        });
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     */
    public function votePoll(array $actor, array $plan, int $pollId, int $optionId): void
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'view')) {
            throw new AuthorizationException('Bạn không có quyền bình chọn trong kế hoạch này.');
        }

        $validOpt = $this->db->fetchOne(
            'SELECT po.id FROM poll_options po INNER JOIN polls p ON p.id = po.poll_id WHERE po.id = :oid AND p.id = :pid AND p.plan_id = :plid AND p.is_closed = 0',
            ['oid' => $optionId, 'pid' => $pollId, 'plid' => (int) $plan['id']]
        );
        if ($validOpt === null) {
            throw new RuntimeException('Lựa chọn bình chọn không hợp lệ hoặc đã đóng.');
        }

        $this->db->execute('DELETE FROM poll_votes WHERE poll_id = :pid AND user_id = :uid', ['pid' => $pollId, 'uid' => (int) $actor['id']]);
        $this->db->execute(
            'INSERT INTO poll_votes (poll_id, option_id, user_id, created_at) VALUES (:pid, :oid, :uid, :now)',
            ['pid' => $pollId, 'oid' => $optionId, 'uid' => (int) $actor['id'], 'now' => gmdate('Y-m-d H:i:s')]
        );
    }

    /**
     * @return array{itinerary: list<array<string, mixed>>, checklists: list<array<string, mixed>>, members: list<array<string, mixed>>, polls: list<array<string, mixed>>}
     */
    public function getPlanDetails(int $planId): array
    {
        $itinerary = $this->db->fetchAll(
            'SELECT * FROM plan_itinerary_items WHERE plan_id = :pid ORDER BY day_number ASC, sort_order ASC, id ASC',
            ['pid' => $planId]
        );
        $checklists = $this->db->fetchAll(
            'SELECT pc.*, u.display_name AS assignee_name FROM plan_checklists pc LEFT JOIN users u ON u.id = pc.assignee_id WHERE pc.plan_id = :pid ORDER BY pc.is_completed ASC, pc.id ASC',
            ['pid' => $planId]
        );
        $members = $this->db->fetchAll(
            'SELECT pm.*, u.display_name FROM plan_members pm INNER JOIN users u ON u.id = pm.user_id WHERE pm.plan_id = :pid ORDER BY pm.id ASC',
            ['pid' => $planId]
        );
        $polls = $this->db->fetchAll('SELECT * FROM polls WHERE plan_id = :pid ORDER BY id DESC', ['pid' => $planId]);
        foreach ($polls as &$poll) {
            $poll['options'] = $this->db->fetchAll(
                'SELECT po.id, po.label, COUNT(pv.user_id) AS vote_count
                 FROM poll_options po
                 LEFT JOIN poll_votes pv ON pv.option_id = po.id
                 WHERE po.poll_id = :pid
                 GROUP BY po.id, po.label
                 ORDER BY po.id ASC',
                ['pid' => (int) $poll['id']]
            );
        }
        unset($poll);

        return [
            'itinerary' => $itinerary,
            'checklists' => $checklists,
            'members' => $members,
            'polls' => $polls,
        ];
    }
}
