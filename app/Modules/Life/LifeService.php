<?php

declare(strict_types=1);

namespace App\Modules\Life;

use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Modules\Permission\AuthorizationService;
use App\Modules\Workspace\AuthorizationException;
use App\Modules\Workspace\ResourceSharingService;
use App\Support\DateMath;
use App\Support\Str;

/**
 * Dịch vụ nghiệp vụ cho Danh bạ (Contacts), Sinh nhật (Birthdays) và Ngày kỷ niệm (Anniversaries).
 * Mọi thao tác đều thực thi kiểm tra quyền phía máy chủ và khóa ngoại tổng hợp qua bảng resources.
 */
final class LifeService
{
    public const RELATIONSHIP_GROUPS = [
        'family' => 'Gia đình',
        'parents' => 'Bố mẹ',
        'siblings' => 'Anh chị em',
        'grandparents' => 'Ông bà',
        'relatives' => 'Họ hàng',
        'friend' => 'Bạn bè',
        'best_friend' => 'Bạn thân',
        'partner' => 'Người yêu',
        'colleague' => 'Đồng nghiệp',
        'acquaintance' => 'Người quen',
        'other' => 'Khác',
    ];

    public const ANNIVERSARY_CATEGORIES = [
        'relationship' => 'Tình cảm / Mối quan hệ',
        'wedding' => 'Ngày cưới',
        'graduation' => 'Tốt nghiệp',
        'work' => 'Công việc / Sự nghiệp',
        'travel' => 'Du lịch',
        'milestone' => 'Cột mốc cá nhân',
        'other' => 'Ngày quan trọng khác',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly ResourceSharingService $sharing,
        private readonly AuditLogger $audit
    ) {
    }

    // ==================== CONTACTS ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listContacts(int $userId, ?int $workspaceId = null, ?string $group = null, ?string $q = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'c.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'c.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }
        if ($group !== null && $group !== '') {
            $where[] = 'c.relationship_group = :grp';
            $params['grp'] = $group;
        }
        if ($q !== null && trim($q) !== '') {
            $where[] = '(c.normalized_name LIKE :q OR c.nickname LIKE :q2)';
            $like = '%' . Str::normalizeVietnamese($q) . '%';
            $params['q'] = $like;
            $params['q2'] = '%' . trim($q) . '%';
        }

        return $this->db->fetchAll(
            "SELECT DISTINCT c.*, r.public_id, w.name AS workspace_name
             FROM contacts c
             INNER JOIN resources r ON r.id = c.resource_id
             INNER JOIN workspaces w ON w.id = c.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = c.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = c.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY c.normalized_name ASC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createContact(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm liên hệ trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $name = trim((string) $input['full_name']);
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $name, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'contact', 'workspace', $name);
            $db->execute(
                'INSERT INTO contacts (resource_id, workspace_id, created_by, full_name, normalized_name, nickname, relationship_group, phone, email, hobbies, notes, created_at, updated_at)
                 VALUES (:rid, :wid, :uid, :name, :nname, :nick, :grp, :phone, :email, :hob, :notes, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'uid' => $actorId,
                    'name' => $name,
                    'nname' => Str::normalizeVietnamese($name),
                    'nick' => !empty($input['nickname']) ? trim((string) $input['nickname']) : null,
                    'grp' => isset(self::RELATIONSHIP_GROUPS[$input['relationship_group'] ?? '']) ? $input['relationship_group'] : 'friend',
                    'phone' => !empty($input['phone']) ? trim((string) $input['phone']) : null,
                    'email' => !empty($input['email']) ? trim((string) $input['email']) : null,
                    'hob' => !empty($input['hobbies']) ? trim((string) $input['hobbies']) : null,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'contact.created', 'contact', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    // ==================== BIRTHDAYS ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listBirthdays(int $userId, ?int $workspaceId = null, string $timezone = 'Asia/Ho_Chi_Minh'): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'b.deleted_at IS NULL',
            'b.is_active = 1',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'b.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $rows = $this->db->fetchAll(
            "SELECT DISTINCT b.*, r.public_id, w.name AS workspace_name, mf.public_id AS avatar_media_public_id
             FROM birthdays b
             INNER JOIN resources r ON r.id = b.resource_id
             INNER JOIN workspaces w ON w.id = b.workspace_id
             LEFT JOIN media_files mf ON mf.id = b.avatar_media_id AND mf.deleted_at IS NULL
             LEFT JOIN workspace_members wm ON wm.workspace_id = b.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = b.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where),
            $params
        );

        foreach ($rows as &$b) {
            $calc = DateMath::nextBirthday(
                (int) $b['birth_day'],
                (int) $b['birth_month'],
                $b['birth_year'] !== null ? (int) $b['birth_year'] : null,
                (string) $b['calendar_type'],
                !empty($b['is_lunar_leap_month']),
                (string) $b['leap_day_policy'],
                null,
                $timezone
            );
            $b['next_date'] = $calc['next_date'];
            $b['days_until'] = $calc['days_until'];
            $b['turning_age'] = $calc['turning_age'];
        }
        unset($b);

        usort($rows, static fn (array $a, array $b): int => $a['days_until'] <=> $b['days_until']);
        return $rows;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createBirthday(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm sinh nhật trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $name = trim((string) $input['person_name']);
        $day = max(1, min(31, (int) $input['birth_day']));
        $month = max(1, min(12, (int) $input['birth_month']));
        $year = !empty($input['birth_year']) ? (int) $input['birth_year'] : null;
        $calType = ($input['calendar_type'] ?? 'solar') === 'lunar' ? 'lunar' : 'solar';
        $isLeap = !empty($input['is_lunar_leap_month']) ? 1 : 0;
        $leapPolicy = ($input['leap_day_policy'] ?? 'feb_28') === 'mar_01' ? 'mar_01' : 'feb_28';
        $now = gmdate('Y-m-d H:i:s');

        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $name, $day, $month, $year, $calType, $isLeap, $leapPolicy, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'birthday', 'workspace', 'Sinh nhật ' . $name);
            $db->execute(
                'INSERT INTO birthdays (resource_id, workspace_id, contact_id, person_name, nickname, normalized_name, relationship_group, phone, calendar_type, birth_day, birth_month, birth_year, is_lunar_leap_month, leap_day_policy, gift_ideas_text, notes, is_active, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :cid, :name, :nick, :nname, :grp, :phone, :cal, :d, :m, :y, :leap, :policy, :gift, :notes, 1, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'cid' => !empty($input['contact_id']) ? (int) $input['contact_id'] : null,
                    'name' => $name,
                    'nick' => !empty($input['nickname']) ? trim((string) $input['nickname']) : null,
                    'nname' => Str::normalizeVietnamese($name),
                    'grp' => isset(self::RELATIONSHIP_GROUPS[$input['relationship_group'] ?? '']) ? $input['relationship_group'] : 'friend',
                    'phone' => !empty($input['phone']) ? trim((string) $input['phone']) : null,
                    'cal' => $calType,
                    'd' => $day,
                    'm' => $month,
                    'y' => $year,
                    'leap' => $isLeap,
                    'policy' => $leapPolicy,
                    'gift' => !empty($input['gift_ideas_text']) ? trim((string) $input['gift_ideas_text']) : null,
                    'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            $bid = $db->lastInsertId();

            // Tự động tạo các mốc nhắc nhở mặc định (7 ngày, 1 ngày, đúng ngày) hoặc theo lựa chọn
            $offsets = is_array($input['reminder_offsets'] ?? null) ? $input['reminder_offsets'] : [7, 1, 0];
            $nextCalc = DateMath::nextBirthday($day, $month, $year, $calType, $isLeap === 1, $leapPolicy);
            foreach (array_unique($offsets) as $off) {
                $offInt = max(0, min(60, (int) $off));
                $triggerDate = (new \DateTimeImmutable($nextCalc['next_date']))->modify("-{$offInt} days")->format('Y-m-d');
                $db->execute(
                    'INSERT INTO reminders (resource_id, user_id, offset_days, notify_time, title_template, channels_json, is_enabled, next_trigger_at, created_at, updated_at)
                     VALUES (:rid, :uid, :off, :ntime, :title, :ch, 1, :trig, :c, :u)',
                    [
                        'rid' => $resourceId,
                        'uid' => $actorId,
                        'off' => $offInt,
                        'ntime' => '08:00:00',
                        'title' => $offInt === 0 ? "Hôm nay là sinh nhật {$name}" : "Còn {$offInt} ngày tới sinh nhật {$name}",
                        'ch' => '["in_app"]',
                        'trig' => $triggerDate . ' 01:00:00', // 08:00 GMT+7 = 01:00 UTC
                        'c' => $now,
                        'u' => $now,
                    ]
                );
            }

            return ['id' => $bid, 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'birthday.created', 'birthday', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }

    public function setBirthdayAvatar(int $birthdayId, int $mediaId): void
    {
        $this->db->execute(
            'UPDATE birthdays SET avatar_media_id = :mid, updated_at = :now WHERE id = :id',
            ['mid' => $mediaId, 'now' => gmdate('Y-m-d H:i:s'), 'id' => $birthdayId]
        );
    }

    // ==================== ANNIVERSARIES ====================

    /**
     * @return list<array<string, mixed>>
     */
    public function listAnniversaries(int $userId, ?int $workspaceId = null, string $timezone = 'Asia/Ho_Chi_Minh'): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = [
            'a.deleted_at IS NULL',
            'r.deleted_at IS NULL',
            'w.deleted_at IS NULL',
            '( (wm.id IS NOT NULL AND (r.visibility = \'workspace\' OR r.owner_id = :u1)) OR rp.id IS NOT NULL )',
        ];
        $params = ['u1' => $userId, 'u2' => $userId, 'u3' => $userId, 'now_rp' => $now];

        if ($workspaceId !== null) {
            $where[] = 'a.workspace_id = :wid';
            $params['wid'] = $workspaceId;
        }

        $rows = $this->db->fetchAll(
            "SELECT DISTINCT a.*, r.public_id, w.name AS workspace_name
             FROM anniversaries a
             INNER JOIN resources r ON r.id = a.resource_id
             INNER JOIN workspaces w ON w.id = a.workspace_id
             LEFT JOIN workspace_members wm ON wm.workspace_id = a.workspace_id AND wm.user_id = :u2 AND wm.status = 'active'
             LEFT JOIN resource_permissions rp ON rp.resource_id = a.resource_id AND rp.user_id = :u3 AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now_rp)
             WHERE " . implode(' AND ', $where) . '
             ORDER BY a.start_date ASC',
            $params
        );

        foreach ($rows as &$a) {
            $milestones = json_decode((string) ($a['milestones_json'] ?? ''), true);
            $stats = DateMath::anniversaryStats(
                (string) $a['start_date'],
                (string) $a['count_mode'],
                is_array($milestones) && $milestones !== [] ? $milestones : DateMath::DEFAULT_MILESTONES,
                null,
                $timezone
            );
            $a['stats'] = $stats;
        }
        unset($a);

        return $rows;
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, resource_id: int}
     */
    public function createAnniversary(array $actor, int $workspaceId, array $input, ?Request $request = null): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền thêm ngày kỷ niệm trong không gian này.');
        }

        $actorId = (int) $actor['id'];
        $title = trim((string) $input['title']);
        $countMode = ($input['count_mode'] ?? 'one_based') === 'zero_based' ? 'zero_based' : 'one_based';
        $now = gmdate('Y-m-d H:i:s');

        $rawCat = (string) ($input['category'] ?? 'relationship');
        $rawRepeat = (string) ($input['repeat_cycle'] ?? 'yearly');
        $res = $this->db->transaction(function (Database $db) use ($workspaceId, $actorId, $title, $countMode, $rawCat, $rawRepeat, $input, $now): array {
            $resourceId = $this->sharing->registerResource($workspaceId, $actorId, 'anniversary', 'workspace', $title);
            $db->execute(
                'INSERT INTO anniversaries (resource_id, workspace_id, title, normalized_title, category, start_date, calendar_type, count_mode, repeat_cycle, milestones_json, description, related_people, status, created_by, created_at, updated_at)
                 VALUES (:rid, :wid, :title, :ntitle, :cat, :sdate, :cal, :cmode, :rep, :mile, :desc, :people, :st, :uid, :c, :u)',
                [
                    'rid' => $resourceId,
                    'wid' => $workspaceId,
                    'title' => $title,
                    'ntitle' => Str::normalizeVietnamese($title),
                    'cat' => isset(self::ANNIVERSARY_CATEGORIES[$rawCat]) ? $rawCat : 'relationship',
                    'sdate' => (string) $input['start_date'],
                    'cal' => ($input['calendar_type'] ?? 'solar') === 'lunar' ? 'lunar' : 'solar',
                    'cmode' => $countMode,
                    'rep' => in_array($rawRepeat, ['none', 'monthly', 'yearly'], true) ? $rawRepeat : 'yearly',
                    'mile' => json_encode(DateMath::DEFAULT_MILESTONES),
                    'desc' => !empty($input['description']) ? trim((string) $input['description']) : null,
                    'people' => !empty($input['related_people']) ? trim((string) $input['related_people']) : null,
                    'st' => 'active',
                    'uid' => $actorId,
                    'c' => $now,
                    'u' => $now,
                ]
            );
            return ['id' => $db->lastInsertId(), 'resource_id' => $resourceId];
        });

        $this->audit->log($actorId, 'anniversary.created', 'anniversary', $res['resource_id'], $workspaceId, 'success', $request);
        return $res;
    }
}
