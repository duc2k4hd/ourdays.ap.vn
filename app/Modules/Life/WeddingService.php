<?php

declare(strict_types=1);

namespace App\Modules\Life;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\Money;
use App\Support\Str;
use RuntimeException;

/**
 * Sổ Đám Cưới:
 *  - invited_me: Những người đã mời đám cưới mình (ghi nhận ngày, địa điểm, tiền mừng, trạng thái đã đi / gửi mừng).
 *  - will_invite: Những người mình sẽ mời đám cưới (nhóm khách, số người đi cùng, trạng thái gửi thiệp / xác nhận, tiền mừng nhận).
 */
final class WeddingService
{
    public const ENTRY_TYPES = [
        'invited_me' => 'Đã mời đám cưới mình',
        'will_invite' => 'Sẽ mời đám cưới mình',
    ];

    public const GROUPS = [
        'family' => 'Gia đình / Họ hàng',
        'close_friend' => 'Bạn thân',
        'university' => 'Bạn đại học',
        'high_school' => 'Bạn cấp 3 / cấp 2',
        'colleague' => 'Đồng nghiệp',
        'neighbor' => 'Hàng xóm / Quê',
        'partner_side' => 'Bên người thương',
        'other' => 'Khác',
    ];

    public const INVITED_ME_STATUSES = [
        'attended' => 'Đã đi dự',
        'sent_gift' => 'Gửi mừng (không đi)',
        'upcoming' => 'Sắp tới (chưa đi)',
        'missed' => 'Chưa đi / Bận',
    ];

    public const WILL_INVITE_STATUSES = [
        'planned' => 'Dự kiến mời',
        'card_sent' => 'Đã gửi thiệp',
        'confirmed' => 'Xác nhận tham dự',
        'declined' => 'Bận không đi được',
    ];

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
    public function listEntries(int $userId, ?int $workspaceId = null, ?string $entryType = null, ?string $query = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'we.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            "( (wm.id IS NOT NULL AND (r.visibility = 'workspace' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )",
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'we.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }
        if ($entryType !== null && isset(self::ENTRY_TYPES[$entryType])) {
            $where[] = 'we.entry_type = :etype';
            $params['etype'] = $entryType;
        }
        if ($query !== null && trim($query) !== '') {
            $norm = '%' . Str::normalizeVietnamese(trim($query)) . '%';
            $where[] = '(we.normalized_name LIKE :q1 OR we.notes LIKE :q2 OR we.location_text LIKE :q3)';
            $params['q1'] = $norm;
            $params['q2'] = '%' . trim($query) . '%';
            $params['q3'] = '%' . trim($query) . '%';
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT we.*, r.public_id, w.name AS workspace_name
             FROM wedding_entries we
             INNER JOIN resources r ON r.id = we.resource_id
             INNER JOIN workspaces w ON w.id = we.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = we.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = we.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY COALESCE(we.wedding_date, we.created_at) DESC, we.id DESC',
            $params
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function summaryStats(int $userId, ?int $workspaceId = null): array
    {
        $all = $this->listEntries($userId, $workspaceId, null, null);
        $stats = [
            'invited_me_count' => 0,
            'invited_me_total_gift' => 0.0,
            'will_invite_count' => 0,
            'will_invite_total_guests' => 0,
            'will_invite_cards_sent' => 0,
            'will_invite_confirmed' => 0,
            'will_invite_total_gift' => 0.0,
        ];

        foreach ($all as $row) {
            $gift = $row['gift_amount'] !== null ? (float) $row['gift_amount'] : 0.0;
            if (($row['entry_type'] ?? '') === 'will_invite') {
                $stats['will_invite_count']++;
                $stats['will_invite_total_guests'] += max(1, (int) ($row['guest_count'] ?? 1));
                if (in_array((string) $row['status'], ['card_sent', 'confirmed'], true)) {
                    $stats['will_invite_cards_sent']++;
                }
                if ((string) $row['status'] === 'confirmed') {
                    $stats['will_invite_confirmed']++;
                }
                $stats['will_invite_total_gift'] += $gift;
            } else {
                $stats['invited_me_count']++;
                $stats['invited_me_total_gift'] += $gift;
            }
        }

        return $stats;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createEntry(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm vào sổ đám cưới.');
        }

        $actorId = (int) $actor['id'];
        $type = isset(self::ENTRY_TYPES[$input['entry_type'] ?? '']) ? (string) $input['entry_type'] : 'invited_me';
        $name = trim((string) ($input['person_name'] ?? ''));
        if ($name === '') {
            throw new RuntimeException('Vui lòng nhập tên người mời / khách mời.');
        }

        $group = isset(self::GROUPS[$input['relationship_group'] ?? '']) ? (string) $input['relationship_group'] : 'friend';
        $allowedStatuses = $type === 'will_invite' ? self::WILL_INVITE_STATUSES : self::INVITED_ME_STATUSES;
        $defaultStatus = $type === 'will_invite' ? 'planned' : 'attended';
        $status = isset($allowedStatuses[$input['status'] ?? '']) ? (string) $input['status'] : $defaultStatus;

        $gift = isset($input['gift_amount']) && trim((string) $input['gift_amount']) !== ''
            ? Money::fromMinorUnits(Money::toMinorUnits((string) $input['gift_amount']))
            : null;
        $guestCount = max(1, min(20, (int) ($input['guest_count'] ?? 1)));
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use (
            $workspaceId, $actorId, $type, $name, $group, $status, $gift, $guestCount, $input, $now
        ): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'wedding', 'workspace', 'Đám cưới: ' . $name);
            $db->execute(
                'INSERT INTO wedding_entries (
                    resource_id, workspace_id, entry_type, person_name, normalized_name, relationship_group,
                    phone, wedding_date, location_text, status, gift_amount, guest_count, notes,
                    created_by, created_at, updated_at
                 ) VALUES (
                    :rid, :wid, :etype, :name, :nname, :grp,
                    :phone, :wdate, :loc, :st, :gift, :gcnt, :notes,
                    :uid, :c, :u
                 )',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'etype' => $type,
                    'name' => $name,
                    'nname' => Str::normalizeVietnamese($name),
                    'grp' => $group,
                    'phone' => !empty($input['phone']) ? trim((string) $input['phone']) : null,
                    'wdate' => !empty($input['wedding_date']) ? trim((string) $input['wedding_date']) : null,
                    'loc' => !empty($input['location_text']) ? trim((string) $input['location_text']) : null,
                    'st' => $status,
                    'gift' => $gift,
                    'gcnt' => $guestCount,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'wedding.created', 'wedding', $res['resource_id'], $workspaceId, 'success', $request, [
            'entry_type' => $type,
            'person_name' => $name,
        ]);
        return $res;
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function updateStatus(array $actor, string $publicId, string $status, ?string $giftAmount = null, ?Request $request = null): void
    {
        $row = $this->findByPublicId($publicId);
        if ($row === null || !$this->authz->canResource($actor, (int) $row['resource_id'], 'update')) {
            throw new AuthorizationException('Bạn không có quyền cập nhật mục này.');
        }

        $allowed = ($row['entry_type'] ?? '') === 'will_invite' ? self::WILL_INVITE_STATUSES : self::INVITED_ME_STATUSES;
        if (!isset($allowed[$status])) {
            throw new RuntimeException('Trạng thái không hợp lệ.');
        }

        $params = [
            'st' => $status,
            'now' => gmdate('Y-m-d H:i:s'),
            'id' => (int) $row['id'],
        ];
        $sql = 'UPDATE wedding_entries SET status = :st, updated_at = :now';
        if ($giftAmount !== null && trim($giftAmount) !== '') {
            $sql .= ', gift_amount = :gift';
            $params['gift'] = Money::fromMinorUnits(Money::toMinorUnits($giftAmount));
        }
        $sql .= ' WHERE id = :id';
        $this->db->execute($sql, $params);
    }

    /**
     * Sao chép nhanh 1 người từ danh sách "Đã mời mình" sang "Sẽ mời đám cưới mình".
     *
     * @param array<string, mixed> $actor
     */
    public function copyToWillInvite(array $actor, string $publicId, ?Request $request = null): void
    {
        $row = $this->findByPublicId($publicId);
        if ($row === null || !$this->authz->canResource($actor, (int) $row['resource_id'], 'view')) {
            throw new AuthorizationException('Không tìm thấy bản ghi đám cưới.');
        }

        $noteParts = ['Đã mời đám cưới mình'];
        if (!empty($row['wedding_date'])) {
            $noteParts[] = 'ngày ' . $row['wedding_date'];
        }
        if (!empty($row['gift_amount'])) {
            $noteParts[] = 'đã mừng ' . number_format((float) $row['gift_amount'], 0, ',', '.') . '₫';
        }
        if (!empty($row['notes'])) {
            $noteParts[] = (string) $row['notes'];
        }

        $this->createEntry($actor, (int) $row['workspace_id'], [
            'entry_type' => 'will_invite',
            'person_name' => (string) $row['person_name'],
            'relationship_group' => (string) $row['relationship_group'],
            'phone' => $row['phone'] ?? null,
            'status' => 'planned',
            'guest_count' => 1,
            'notes' => implode(' · ', $noteParts),
        ], $request);
    }

    /**
     * @param array<string, mixed> $actor
     */
    public function deleteEntry(array $actor, string $publicId, ?Request $request = null): void
    {
        $row = $this->findByPublicId($publicId);
        if ($row === null || !$this->authz->canResource($actor, (int) $row['resource_id'], 'delete')) {
            throw new AuthorizationException('Bạn không có quyền xóa mục này.');
        }

        $now = gmdate('Y-m-d H:i:s');
        $this->db->transaction(static function (Database $db) use ($row, $now): void {
            $db->execute('UPDATE wedding_entries SET deleted_at = :now, updated_at = :now2 WHERE id = :id', ['now' => $now, 'now2' => $now, 'id' => (int) $row['id']]);
            $db->execute('UPDATE resources SET deleted_at = :now, updated_at = :now2 WHERE id = :rid', ['now' => $now, 'now2' => $now, 'rid' => (int) $row['resource_id']]);
        });
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findByPublicId(string $publicId): ?array
    {
        return $this->db->fetchOne(
            'SELECT we.*, r.public_id
             FROM wedding_entries we
             INNER JOIN resources r ON r.id = we.resource_id
             WHERE r.public_id = :pub AND we.deleted_at IS NULL AND r.deleted_at IS NULL
             LIMIT 1',
            ['pub' => $publicId]
        );
    }
}
