<?php

declare(strict_types=1);

namespace App\Modules\Plan;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Place\PlaceRepository;
use App\Modules\Place\PlaceService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Money;
use App\Support\Str;
use RuntimeException;

final class PlanService
{
    public const PLAN_TYPES = [
        'solo' => 'Đi chơi riêng (Cá nhân)',
        'group' => 'Đi chơi cả nhóm',
    ];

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
        private readonly AuditLogger $audit,
        private readonly ?PlaceService $placeService = null
    ) {
    }

    /**
     * Tính số ngày của kế hoạch (hỗ trợ trong ngày, nhiều ngày, 1 tuần, 1 tháng...).
     *
     * @param array<string, mixed> $plan
     */
    public static function durationDays(array $plan): int
    {
        $sd = !empty($plan['start_date']) ? (string) $plan['start_date'] : '';
        $ed = !empty($plan['end_date']) ? (string) $plan['end_date'] : '';
        if ($sd === '') {
            return 1;
        }
        if ($ed === '' || $ed < $sd) {
            return 1;
        }
        try {
            $d1 = new \DateTimeImmutable($sd);
            $d2 = new \DateTimeImmutable($ed);
            return max(1, ((int) $d1->diff($d2)->days) + 1);
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * @param array<string, mixed> $plan
     */
    public static function durationLabel(array $plan): string
    {
        $days = self::durationDays($plan);
        if ($days <= 1) {
            return 'Trong ngày (1 ngày)';
        }
        if ($days === 7) {
            return '1 tuần (7 ngày)';
        }
        if ($days >= 28 && $days <= 31) {
            return "1 tháng ({$days} ngày)";
        }
        return "{$days} ngày " . ($days - 1) . ' đêm';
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
        $rawType = (string) ($input['plan_type'] ?? 'group');
        $planType = isset(self::PLAN_TYPES[$rawType]) ? $rawType : 'group';
        $rawStatus = (string) ($input['status'] ?? 'planning');
        $status = isset(self::STATUSES[$rawStatus]) ? $rawStatus : 'planning';

        $startDate = !empty($input['start_date']) ? trim((string) $input['start_date']) : null;
        $endDate = !empty($input['end_date']) ? trim((string) $input['end_date']) : $startDate;
        if ($startDate !== null && $endDate !== null && $endDate < $startDate) {
            throw new RuntimeException('Ngày kết thúc phải lớn hơn hoặc bằng ngày bắt đầu.');
        }

        $startTime = !empty($input['start_time']) ? trim((string) $input['start_time']) : null;
        if ($startTime !== null && strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        $remindBeforeDays = max(0, min(30, (int) ($input['remind_before_days'] ?? 1)));
        $remindAtStart = isset($input['remind_at_start']) ? (!empty($input['remind_at_start']) ? 1 : 0) : 1;

        $visibility = $planType === 'solo' ? 'private' : 'workspace';
        $budget = isset($input['budget_amount']) && trim((string) $input['budget_amount']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['budget_amount']))
            : null;
        $now = gmdate('Y-m-d H:i:s');

        $rawMemberIds = isset($input['member_user_ids']) && is_array($input['member_user_ids'])
            ? array_values(array_unique(array_filter(array_map('intval', $input['member_user_ids']), static fn (int $id): bool => $id > 0 && $id !== $actorId)))
            : [];

        $pubId = $this->db->transaction(function (Database $db) use (
            $workspaceId, $actorId, $title, $planType, $visibility, $status, $startDate, $startTime, $endDate, $remindBeforeDays, $remindAtStart, $budget, $input, $rawMemberIds, $now
        ): string {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'plan', $visibility, $title);
            $db->execute(
                'INSERT INTO plans (resource_id, workspace_id, plan_type, title, normalized_title, description, start_date, start_time, end_date, remind_before_days, remind_at_start, organizer_id, budget_amount, currency, transport_notes, status, version, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :ptype, :title, :ntitle, :desc, :sd, :st_time, :ed, :rbd, :ras, :org, :bud, :curr, :trans, :st, 1, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'ptype' => $planType,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'sd' => $startDate,
                    'st_time' => $startTime,
                    'ed' => $endDate,
                    'rbd' => $remindBeforeDays,
                    'ras' => $remindAtStart,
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

            // Nếu là kế hoạch nhóm: thêm các thành viên được chọn (thuộc cùng workspace)
            if ($planType === 'group' && $rawMemberIds !== []) {
                foreach ($rawMemberIds as $mid) {
                    $inWs = $db->fetchOne(
                        "SELECT id FROM workspace_members WHERE workspace_id = :wid AND user_id = :uid AND status = 'active' LIMIT 1",
                        ['wid' => $workspaceId, 'uid' => $mid]
                    );
                    if ($inWs !== null) {
                        $db->execute(
                            'INSERT INTO plan_members (plan_id, user_id, rsvp_status, responded_at) VALUES (:pid, :uid, :st, NULL)',
                            ['pid' => $planId, 'uid' => $mid, 'st' => 'invited']
                        );
                    }
                }
            }

            $resRow = $db->fetchOne('SELECT public_id FROM resources WHERE id = :id', ['id' => $resourceId]);
            return (string) ($resRow['public_id'] ?? '');
        });

        $this->audit->log($actorId, 'plan.created', 'plan', null, $workspaceId, 'success', $request, [
            'title' => $title,
            'plan_type' => $planType,
            'members_count' => count($rawMemberIds) + 1,
        ]);
        return (array) $this->findByPublicId($pubId);
    }

    /**
     * Thêm thành viên (thuộc không gian chia sẻ hoặc đã có tài khoản) vào kế hoạch nhóm.
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     */
    public function addMember(array $actor, array $plan, int $targetUserId): void
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền thêm thành viên vào kế hoạch này.');
        }

        $workspaceId = (int) $plan['workspace_id'];
        $inWs = $this->db->fetchOne(
            "SELECT id FROM workspace_members WHERE workspace_id = :wid AND user_id = :uid AND status = 'active' LIMIT 1",
            ['wid' => $workspaceId, 'uid' => $targetUserId]
        );
        if ($inWs === null) {
            throw new RuntimeException('Thành viên phải đang hoạt động trong cùng không gian chia sẻ.');
        }

        $planId = (int) $plan['id'];
        $exists = $this->db->fetchOne('SELECT id FROM plan_members WHERE plan_id = :pid AND user_id = :uid', ['pid' => $planId, 'uid' => $targetUserId]);
        if ($exists === null) {
            $this->db->execute(
                'INSERT INTO plan_members (plan_id, user_id, rsvp_status, responded_at) VALUES (:pid, :uid, :st, NULL)',
                ['pid' => $planId, 'uid' => $targetUserId, 'st' => 'invited']
            );
        }

        // Nếu kế hoạch trước đó là solo, tự chuyển sang group + workspace visibility
        if (($plan['plan_type'] ?? 'solo') !== 'group') {
            $this->db->execute("UPDATE plans SET plan_type = 'group', updated_at = :now WHERE id = :id", ['now' => gmdate('Y-m-d H:i:s'), 'id' => $planId]);
            $this->db->execute("UPDATE resources SET visibility = 'workspace', updated_at = :now WHERE id = :rid", ['now' => gmdate('Y-m-d H:i:s'), 'rid' => (int) $plan['resource_id']]);
        }
    }

    /**
     * Thêm mục lịch trình. Hỗ trợ:
     *  - Chọn địa điểm có sẵn (place_public_id)
     *  - Thêm địa điểm mới hoàn toàn (place_mode = 'new') -> tự tạo địa điểm đủ dữ liệu trong hệ thống (bảng places) rồi gắn vào lịch trình
     *  - Hoạt động tự do (không gắn địa điểm)
     *
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $plan
     * @param array<string, mixed> $input
     */
    public function addItineraryItem(array $actor, array $plan, array $input, ?Request $request = null): int
    {
        if (!$this->authz->canResource($actor, (int) $plan['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền chỉnh sửa lịch trình kế hoạch này.');
        }

        $placeId = null;
        $snapshotJson = null;
        $title = trim((string) ($input['title'] ?? ''));
        $placeMode = (string) ($input['place_mode'] ?? 'existing');

        if ($placeMode === 'new' && !empty($input['new_place_name'])) {
            if ($this->placeService === null) {
                throw new RuntimeException('Dịch vụ tạo địa điểm chưa sẵn sàng.');
            }
            $newPlaceData = [
                'name' => trim((string) $input['new_place_name']),
                'primary_category_id' => !empty($input['new_place_category_id']) ? (int) $input['new_place_category_id'] : null,
                'province_region_id' => !empty($input['new_place_province_id']) ? (int) $input['new_place_province_id'] : null,
                'area_region_id' => !empty($input['new_place_area_id']) ? (int) $input['new_place_area_id'] : null,
                'address_detail' => !empty($input['new_place_address']) ? trim((string) $input['new_place_address']) : null,
                'latitude' => !empty($input['new_place_latitude']) ? trim((string) $input['new_place_latitude']) : null,
                'longitude' => !empty($input['new_place_longitude']) ? trim((string) $input['new_place_longitude']) : null,
                'google_maps_url' => !empty($input['new_place_google_maps_url']) ? trim((string) $input['new_place_google_maps_url']) : null,
                'phone' => !empty($input['new_place_phone']) ? trim((string) $input['new_place_phone']) : null,
                'price_range' => !empty($input['new_place_price_range']) ? (string) $input['new_place_price_range'] : null,
                'short_description' => !empty($input['new_place_short_description']) ? trim((string) $input['new_place_short_description']) : null,
                'detailed_notes' => !empty($input['new_place_notes']) ? trim((string) $input['new_place_notes']) : null,
                'visit_status' => 'planned',
                'business_status' => 'open',
                'visibility' => ($plan['plan_type'] ?? 'solo') === 'group' ? 'workspace' : 'private',
            ];
            $createdPlace = $this->placeService->create($actor, (int) $plan['workspace_id'], $newPlaceData, $request);
            $placeId = (int) $createdPlace['id'];
            if ($title === '') {
                $title = (string) $createdPlace['name'];
            }
            $snapshotJson = (string) json_encode([
                'name' => $createdPlace['name'],
                'address_detail' => $createdPlace['address_detail'] ?? null,
                'latitude' => $createdPlace['latitude'] ?? null,
                'longitude' => $createdPlace['longitude'] ?? null,
            ], JSON_UNESCAPED_UNICODE);
        } elseif (!empty($input['place_public_id']) && is_string($input['place_public_id'])) {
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
            throw new RuntimeException('Tiêu đề mốc lịch trình hoặc tên địa điểm không được để trống.');
        }

        $planId = (int) $plan['id'];
        $dayNum = max(1, min(365, (int) ($input['day_number'] ?? 1)));
        $maxSort = $this->db->fetchOne('SELECT MAX(sort_order) AS m FROM plan_itinerary_items WHERE plan_id = :pid AND day_number = :d', ['pid' => $planId, 'd' => $dayNum]);
        $nextOrder = ((int) ($maxSort['m'] ?? 0)) + 1;

        $cost = isset($input['estimated_cost']) && trim((string) $input['estimated_cost']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['estimated_cost']))
            : null;

        $startTime = !empty($input['start_time']) ? trim((string) $input['start_time']) : null;
        if ($startTime !== null && strlen($startTime) === 5) {
            $startTime .= ':00';
        }
        $endTime = !empty($input['end_time']) ? trim((string) $input['end_time']) : null;
        if ($endTime !== null && strlen($endTime) === 5) {
            $endTime .= ':00';
        }

        $this->db->execute(
            'INSERT INTO plan_itinerary_items (plan_id, day_number, title, place_id, place_snapshot_json, start_time, end_time, estimated_cost, notes, sort_order, created_at)
             VALUES (:pid, :day, :title, :plid, :snap, :st, :et, :cost, :notes, :ord, :now)',
            [
                'pid' => $planId,
                'day' => $dayNum,
                'title' => $title,
                'plid' => $placeId,
                'snap' => $snapshotJson,
                'st' => $startTime,
                'et' => $endTime,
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
            'SELECT pi.*, pr.public_id AS place_public_id
             FROM plan_itinerary_items pi
             LEFT JOIN places pl ON pl.id = pi.place_id AND pl.deleted_at IS NULL
             LEFT JOIN resources pr ON pr.id = pl.resource_id AND pr.deleted_at IS NULL
             WHERE pi.plan_id = :pid
             ORDER BY pi.day_number ASC, COALESCE(pi.start_time, \'23:59:59\') ASC, pi.sort_order ASC, pi.id ASC',
            ['pid' => $planId]
        );
        $checklists = $this->db->fetchAll(
            'SELECT pc.*, u.display_name AS assignee_name FROM plan_checklists pc LEFT JOIN users u ON u.id = pc.assignee_id WHERE pc.plan_id = :pid ORDER BY pc.is_completed ASC, pc.id ASC',
            ['pid' => $planId]
        );
        $members = $this->db->fetchAll(
            'SELECT pm.*, u.display_name, u.email FROM plan_members pm INNER JOIN users u ON u.id = pm.user_id WHERE pm.plan_id = :pid ORDER BY pm.id ASC',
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
