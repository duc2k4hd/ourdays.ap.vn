<?php

declare(strict_types=1);

namespace App\Modules\Reminder;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Email\EmailQueueService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\User\UserRepository;
use App\Modules\Workspace\AuthorizationException;
use App\Support\Ulid;
use DateTimeImmutable;

/**
 * Trung tâm Quản lý Lời nhắc Thông minh (/reminders):
 * Hỗ trợ lời nhắc độc lập hoặc gắn tài nguyên, lặp lại, Snooze, Mark Done, Pause/Resume, Skip Next.
 */
final class SmartReminderService
{
    public const RECURRENCE_TYPES = [
        'once' => 'Một lần',
        'daily' => 'Hằng ngày',
        'weekdays' => 'Các ngày làm việc (T2–T6)',
        'weekly' => 'Hằng tuần',
        'monthly' => 'Hằng tháng',
        'yearly' => 'Hằng năm',
    ];

    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly EmailQueueService $emailQueue,
        private readonly UserRepository $users,
        private readonly Config $config
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId, ?string $bucket = null): array
    {
        $now = gmdate('Y-m-d H:i:s');
        $where = ['user_id = :uid', 'deleted_at IS NULL'];
        $params = ['uid' => $userId];

        if ($bucket === 'overdue') {
            $where[] = "status = 'active' AND next_trigger_at < :now";
            $params['now'] = $now;
        } elseif ($bucket === 'upcoming') {
            $where[] = "status = 'active' AND next_trigger_at >= :now";
            $params['now'] = $now;
        } elseif ($bucket === 'completed') {
            $where[] = "status = 'done'";
        }

        return $this->db->fetchAll(
            'SELECT * FROM smart_reminders WHERE ' . implode(' AND ', $where) . ' ORDER BY COALESCE(next_trigger_at, remind_at) ASC',
            $params
        );
    }

    /**
     * @param array<string, mixed> $actor
     * @param array<string, mixed> $input
     * @return array{id: int, public_id: string}
     */
    public function create(array $actor, int $workspaceId, array $input): array
    {
        if (!$this->authz->canWorkspace($actor, $workspaceId, 'create')) {
            throw new AuthorizationException('Bạn không có quyền tạo lời nhắc trong không gian này.');
        }

        $publicId = Ulid::generate();
        $now = gmdate('Y-m-d H:i:s');
        $remindAt = (string) $input['remind_at'];
        $rec = isset(self::RECURRENCE_TYPES[$input['recurrence_type'] ?? '']) ? (string) $input['recurrence_type'] : 'once';

        $this->db->execute(
            'INSERT INTO smart_reminders (public_id, workspace_id, user_id, resource_type, resource_id, title, notes, remind_at, timezone, recurrence_type, channels_json, priority, status, next_trigger_at, created_at, updated_at)
             VALUES (:pub, :wid, :uid, :rtype, :rid, :title, :notes, :rat, :tz, :rec, :ch, :prio, :st, :next, :c, :u)',
            [
                'pub' => $publicId,
                'wid' => $workspaceId,
                'uid' => (int) $actor['id'],
                'rtype' => !empty($input['resource_type']) ? (string) $input['resource_type'] : null,
                'rid' => !empty($input['resource_id']) ? (int) $input['resource_id'] : null,
                'title' => trim((string) $input['title']),
                'notes' => !empty($input['notes']) ? trim((string) $input['notes']) : null,
                'rat' => $remindAt,
                'tz' => (string) ($actor['timezone'] ?? 'Asia/Ho_Chi_Minh'),
                'rec' => $rec,
                'ch' => json_encode($input['channels'] ?? ['in_app', 'email']),
                'prio' => max(1, min(3, (int) ($input['priority'] ?? 2))),
                'st' => 'active',
                'next' => $remindAt,
                'c' => $now,
                'u' => $now,
            ]
        );

        return ['id' => $this->db->lastInsertId(), 'public_id' => $publicId];
    }

    public function snooze(int $userId, string $publicId, int $minutes): bool
    {
        $next = gmdate('Y-m-d H:i:s', time() + (max(5, $minutes) * 60));
        return $this->db->execute(
            "UPDATE smart_reminders SET snoozed_until = :n, next_trigger_at = :n2, status = 'active', updated_at = :now WHERE public_id = :pub AND user_id = :uid AND deleted_at IS NULL",
            ['n' => $next, 'n2' => $next, 'now' => gmdate('Y-m-d H:i:s'), 'pub' => $publicId, 'uid' => $userId]
        ) > 0;
    }

    public function markDone(int $userId, string $publicId): bool
    {
        return $this->db->execute(
            "UPDATE smart_reminders SET status = 'done', next_trigger_at = NULL, updated_at = :now WHERE public_id = :pub AND user_id = :uid AND deleted_at IS NULL",
            ['now' => gmdate('Y-m-d H:i:s'), 'pub' => $publicId, 'uid' => $userId]
        ) > 0;
    }

    public function togglePause(int $userId, string $publicId): bool
    {
        $row = $this->db->fetchOne('SELECT status FROM smart_reminders WHERE public_id = :pub AND user_id = :uid AND deleted_at IS NULL', ['pub' => $publicId, 'uid' => $userId]);
        if ($row === null) {
            return false;
        }
        $next = $row['status'] === 'paused' ? 'active' : 'paused';
        return $this->db->execute(
            'UPDATE smart_reminders SET status = :st, updated_at = :now WHERE public_id = :pub AND user_id = :uid',
            ['st' => $next, 'now' => gmdate('Y-m-d H:i:s'), 'pub' => $publicId, 'uid' => $userId]
        ) > 0;
    }

    /**
     * Quét smart_reminders đến hạn, đẩy email job với idempotency_key và tính chu kỳ kế tiếp.
     * Chính sách chống catch-up flood sau downtime dài: chỉ gửi 1 lần gần nhất rồi nhảy tới chu kỳ tương lai.
     */
    public function processDueReminders(?string $nowUtc = null): int
    {
        $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
        $due = $this->db->fetchAll(
            "SELECT * FROM smart_reminders WHERE status = 'active' AND deleted_at IS NULL AND next_trigger_at IS NOT NULL AND next_trigger_at <= :now LIMIT 200",
            ['now' => $now]
        );

        $appUrl = rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/');
        $processed = 0;

        foreach ($due as $rem) {
            $user = $this->users->findActiveById((int) $rem['user_id']);
            if ($user !== null) {
                $email = $this->emailQueue->resolveVerifiedRecipientEmail($user);
                if ($email !== null) {
                    $triggerBucket = substr((string) $rem['next_trigger_at'], 0, 16);
                    $this->emailQueue->enqueue(
                        idempotencyKey: sprintf('srem:%d:%s', (int) $rem['id'], $triggerBucket),
                        recipientEmail: $email,
                        templateKey: 'smart_reminder',
                        variables: [
                            'user.name' => (string) $user['display_name'],
                            'event.title' => (string) $rem['title'],
                            'event.date' => (string) $rem['next_trigger_at'],
                            'action.url' => $appUrl . '/reminders',
                        ],
                        recipientUserId: (int) $user['id'],
                        resourceId: $rem['resource_id'] !== null ? (int) $rem['resource_id'] : null,
                        module: 'reminders',
                        category: 'reminder'
                    );
                }
            }

            $nextTrigger = $this->computeNextOccurrence((string) $rem['next_trigger_at'], (string) $rem['recurrence_type'], $now);
            $nextStatus = $nextTrigger === null ? 'done' : 'active';
            $this->db->execute(
                'UPDATE smart_reminders SET last_sent_at = :now, next_trigger_at = :next, status = :st, updated_at = :now2 WHERE id = :id',
                ['now' => $now, 'next' => $nextTrigger, 'st' => $nextStatus, 'now2' => $now, 'id' => (int) $rem['id']]
            );
            $processed++;
        }

        return $processed;
    }

    private function computeNextOccurrence(string $currentTrigger, string $recurrenceType, string $nowUtc): ?string
    {
        if ($recurrenceType === 'once') {
            return null;
        }
        $dt = new DateTimeImmutable($currentTrigger . ' UTC');
        $now = new DateTimeImmutable($nowUtc . ' UTC');

        // Nhảy qua các mốc quá khứ nếu scheduler vừa downtime dài (không gửi hàng loạt catch-up)
        $safety = 0;
        do {
            $dt = match ($recurrenceType) {
                'daily' => $dt->modify('+1 day'),
                'weekdays' => $dt->format('N') >= 5 ? $dt->modify('next monday ' . $dt->format('H:i:s')) : $dt->modify('+1 day'),
                'weekly' => $dt->modify('+1 week'),
                'monthly' => $dt->modify('+1 month'),
                'yearly' => $dt->modify('+1 year'),
                default => null,
            };
            if ($dt === null) {
                return null;
            }
            $safety++;
        } while ($dt <= $now && $safety < 500);

        return $dt->format('Y-m-d H:i:s');
    }
}
