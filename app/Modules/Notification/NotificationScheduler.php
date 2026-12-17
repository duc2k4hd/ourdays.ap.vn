<?php

declare(strict_types=1);

namespace App\Modules\Notification;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Email\EmailQueueService;
use App\Modules\Permission\AuthorizationService;
use App\Modules\User\UserRepository;
use App\Support\Ulid;
use Throwable;

/**
 * Bộ lập lịch & hàng đợi thông báo an toàn:
 * - Idempotency key chống gửi trùng lặp tuyệt đối
 * - Nếu sự kiện riêng tư -> gửi cho chủ sở hữu (& người được chia sẻ trực tiếp)
 * - Nếu sự kiện trong nhóm chung (workspace) -> gửi cho toàn bộ thành viên đang hoạt động trong nhóm
 * - Đẩy song song in-app (notification_jobs) và email (email_jobs qua Cron, dùng mail no-reply trong Admin/.env)
 */
final class NotificationScheduler
{
    public function __construct(
        private readonly Database $db,
        private readonly AuthorizationService $authz,
        private readonly UserRepository $users,
        private readonly ?EmailQueueService $emailQueue = null,
        private readonly ?Config $config = null
    ) {
    }

    /**
     * Quét các reminders đã tới hạn và đẩy vào notification_jobs bằng idempotency_key duy nhất.
     */
    public function enqueueDueReminders(?string $nowUtc = null): int
    {
        $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
        $due = $this->db->fetchAll(
            'SELECT rm.*, r.workspace_id, r.owner_id, r.visibility, r.resource_type, r.public_id AS resource_public_id
             FROM reminders rm
             INNER JOIN resources r ON r.id = rm.resource_id
             WHERE rm.is_enabled = 1 AND r.deleted_at IS NULL
               AND rm.next_trigger_at IS NOT NULL AND rm.next_trigger_at <= :now
             ORDER BY rm.next_trigger_at ASC
             LIMIT 200',
            ['now' => $now]
        );

        $appUrl = rtrim((string) ($this->config?->get('app.url', 'https://ourdays.ap.vn') ?? 'https://ourdays.ap.vn'), '/');
        $queued = 0;

        foreach ($due as $rm) {
            $triggerDate = substr((string) $rm['next_trigger_at'], 0, 10);
            $resourceId = (int) $rm['resource_id'];
            $recipients = $this->resolveRecipientsForReminder($rm, $now);

            $actionPath = match ((string) ($rm['resource_type'] ?? '')) {
                'birthday' => '/birthdays',
                'anniversary' => '/anniversaries',
                'plan' => '/plans/' . (string) ($rm['resource_public_id'] ?? ''),
                default => '/calendar',
            };

            foreach ($recipients as $recip) {
                $uid = (int) $recip['id'];
                $idempotencyKey = sprintf('rem:%d:%d:%s', (int) $rm['id'], $uid, $triggerDate);

                $exists = $this->db->fetchOne(
                    'SELECT id FROM notification_jobs WHERE idempotency_key = :k LIMIT 1',
                    ['k' => $idempotencyKey]
                );
                if ($exists === null) {
                    $payload = [
                        'title' => (string) $rm['title_template'],
                        'category' => 'reminder',
                        'action_url' => $actionPath,
                    ];

                    $this->db->execute(
                        'INSERT INTO notification_jobs (idempotency_key, reminder_id, resource_id, user_id, channel, payload_json, status, attempts, max_attempts, available_at, created_at, updated_at)
                         VALUES (:ikey, :rmid, :rid, :uid, :ch, :payload, :status, 0, 3, :avail, :c, :u)',
                        [
                            'ikey' => $idempotencyKey,
                            'rmid' => (int) $rm['id'],
                            'rid' => $resourceId,
                            'uid' => $uid,
                            'ch' => 'in_app',
                            'payload' => (string) json_encode($payload, JSON_UNESCAPED_UNICODE),
                            'status' => 'pending',
                            'avail' => $now,
                            'c' => $now,
                            'u' => $now,
                        ]
                    );
                    $queued++;
                }

                // Đẩy email nhắc nhở vào hàng đợi Cron (email_jobs) — gửi từ no-reply tới đúng cá nhân hoặc cả nhóm
                if ($this->emailQueue !== null && !empty($recip['email'])) {
                    $emailKey = sprintf('rem_email:%d:%d:%s', (int) $rm['id'], $uid, $triggerDate);
                    $this->emailQueue->enqueue(
                        $emailKey,
                        (string) $recip['email'],
                        'smart_reminder',
                        [
                            'user.name' => (string) ($recip['display_name'] ?? 'Bạn'),
                            'event.title' => (string) $rm['title_template'],
                            'event.date' => $triggerDate,
                            'action.url' => $appUrl . $actionPath,
                        ],
                        $uid,
                        $resourceId,
                        (string) ($rm['resource_type'] ?: 'reminder'),
                        'reminder',
                        null,
                        null,
                        null,
                        2
                    );
                }
            }

            // Tính lịch kế tiếp (hằng năm) để không quét lặp lại ngày hôm nay
            $nextYear = (new \DateTimeImmutable((string) $rm['next_trigger_at'] . ' UTC'))->modify('+1 year')->format('Y-m-d H:i:s');
            $this->db->execute('UPDATE reminders SET next_trigger_at = :next, updated_at = :now WHERE id = :id', [
                'next' => $nextYear,
                'now' => $now,
                'id' => (int) $rm['id'],
            ]);
        }

        return $queued;
    }

    /**
     * Xác định danh sách người nhận:
     * - Nếu sự kiện ở không gian chung (visibility = 'workspace'): gửi tới toàn bộ thành viên active của nhóm.
     * - Nếu sự kiện riêng tư (visibility = 'private'): gửi cho chủ sở hữu + người được chia sẻ trực tiếp.
     *
     * @param array<string, mixed> $rm
     * @return list<array{id: int, email: string, display_name: string}>
     */
    private function resolveRecipientsForReminder(array $rm, string $nowUtc): array
    {
        $resourceId = (int) $rm['resource_id'];
        $workspaceId = (int) ($rm['workspace_id'] ?? 0);
        $visibility = (string) ($rm['visibility'] ?? 'private');

        $byId = [];
        if ($visibility === 'workspace' && $workspaceId > 0) {
            $rows = $this->db->fetchAll(
                "SELECT u.id, u.email, u.display_name
                 FROM workspace_members wm
                 INNER JOIN users u ON u.id = wm.user_id
                 WHERE wm.workspace_id = :wid AND wm.status = 'active' AND u.deleted_at IS NULL AND u.status = 'active'",
                ['wid' => $workspaceId]
            );
            foreach ($rows as $r) {
                $byId[(int) $r['id']] = ['id' => (int) $r['id'], 'email' => (string) $r['email'], 'display_name' => (string) $r['display_name']];
            }
        } else {
            $ownerIds = array_unique(array_filter([(int) ($rm['owner_id'] ?? 0), (int) ($rm['user_id'] ?? 0)]));
            foreach ($ownerIds as $oid) {
                $u = $this->db->fetchOne("SELECT id, email, display_name FROM users WHERE id = :id AND deleted_at IS NULL AND status = 'active' LIMIT 1", ['id' => $oid]);
                if ($u !== null) {
                    $byId[(int) $u['id']] = ['id' => (int) $u['id'], 'email' => (string) $u['email'], 'display_name' => (string) $u['display_name']];
                }
            }
        }

        // Bổ sung các tài khoản được chia sẻ trực tiếp trên tài nguyên (resource_permissions)
        $sharedRows = $this->db->fetchAll(
            "SELECT u.id, u.email, u.display_name
             FROM resource_permissions rp
             INNER JOIN users u ON u.id = rp.user_id
             WHERE rp.resource_id = :rid AND rp.revoked_at IS NULL AND (rp.expires_at IS NULL OR rp.expires_at > :now)
               AND u.deleted_at IS NULL AND u.status = 'active'",
            ['rid' => $resourceId, 'now' => $nowUtc]
        );
        foreach ($sharedRows as $sr) {
            $byId[(int) $sr['id']] = ['id' => (int) $sr['id'], 'email' => (string) $sr['email'], 'display_name' => (string) $sr['display_name']];
        }

        return array_values($byId);
    }

    /**
     * Xử lý các notification_jobs đang đến hạn.
     *
     * @return array{sent: int, cancelled: int, failed: int}
     */
    public function processPendingJobs(?string $nowUtc = null, int $limit = 100): array
    {
        $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
        $jobs = $this->db->fetchAll(
            "SELECT * FROM notification_jobs
             WHERE status = 'pending' AND available_at <= :now
             ORDER BY id ASC
             LIMIT " . max(1, min(200, $limit)),
            ['now' => $now]
        );

        $sent = 0;
        $cancelled = 0;
        $failed = 0;

        foreach ($jobs as $job) {
            $jobId = (int) $job['id'];
            $userId = (int) $job['user_id'];
            $resourceId = $job['resource_id'] !== null ? (int) $job['resource_id'] : null;

            try {
                $user = $this->users->findActiveById($userId);
                if ($user === null) {
                    $this->markJobStatus($jobId, 'cancelled', 'user_inactive');
                    $cancelled++;
                    continue;
                }

                // BẮT BUỘC kiểm tra lại quyền truy cập trước khi gửi thông báo
                if ($resourceId !== null && !$this->authz->canResource($user, $resourceId, 'view')) {
                    $this->markJobStatus($jobId, 'cancelled', 'access_revoked_or_deleted');
                    $cancelled++;
                    continue;
                }

                $payload = json_decode((string) $job['payload_json'], true) ?: [];
                $this->db->transaction(function (Database $db) use ($jobId, $userId, $resourceId, $payload, $now): void {
                    $db->execute(
                        'INSERT INTO notifications (public_id, user_id, category, title, body, resource_id, action_url, is_read, created_at)
                         VALUES (:pub, :uid, :cat, :title, :body, :rid, :url, 0, :now)',
                        [
                            'pub' => Ulid::generate(),
                            'uid' => $userId,
                            'cat' => (string) ($payload['category'] ?? 'reminder'),
                            'title' => (string) ($payload['title'] ?? 'Nhắc nhở mới'),
                            'body' => isset($payload['body']) ? (string) $payload['body'] : null,
                            'rid' => $resourceId,
                            'url' => (string) ($payload['action_url'] ?? '/notifications'),
                            'now' => $now,
                        ]
                    );
                    $db->execute(
                        "UPDATE notification_jobs SET status = 'sent', attempts = attempts + 1, updated_at = :now WHERE id = :id",
                        ['now' => $now, 'id' => $jobId]
                    );
                });
                $sent++;
            } catch (Throwable $e) {
                $attempts = ((int) $job['attempts']) + 1;
                $maxAttempts = (int) $job['max_attempts'];
                if ($attempts >= $maxAttempts) {
                    $this->markJobStatus($jobId, 'failed', $e->getMessage());
                    $this->db->execute(
                        'INSERT INTO failed_jobs (job_type, payload_json, error_message, failed_at) VALUES (:t, :p, :err, :now)',
                        ['t' => 'notification_job', 'p' => (string) $job['payload_json'], 'err' => $e->getMessage(), 'now' => $now]
                    );
                } else {
                    // Exponential backoff: 60s, 300s, 900s
                    $backoffSec = 60 * (3 ** ($attempts - 1));
                    $nextTry = gmdate('Y-m-d H:i:s', time() + $backoffSec);
                    $this->db->execute(
                        'UPDATE notification_jobs SET attempts = :att, available_at = :avail, last_error = :err, updated_at = :now WHERE id = :id',
                        ['att' => $attempts, 'avail' => $nextTry, 'err' => substr($e->getMessage(), 0, 500), 'now' => $now, 'id' => $jobId]
                    );
                }
                $failed++;
            }
        }

        return ['sent' => $sent, 'cancelled' => $cancelled, 'failed' => $failed];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listForUser(int $userId, int $limit = 50): array
    {
        return $this->db->fetchAll(
            'SELECT * FROM notifications WHERE user_id = :uid ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)),
            ['uid' => $userId]
        );
    }

    public function markRead(int $userId, string $publicId): bool
    {
        return $this->db->execute(
            'UPDATE notifications SET is_read = 1, read_at = :now WHERE user_id = :uid AND public_id = :pub AND is_read = 0',
            ['now' => gmdate('Y-m-d H:i:s'), 'uid' => $userId, 'pub' => $publicId]
        ) > 0;
    }

    public function markAllRead(int $userId): int
    {
        return $this->db->execute(
            'UPDATE notifications SET is_read = 1, read_at = :now WHERE user_id = :uid AND is_read = 0',
            ['now' => gmdate('Y-m-d H:i:s'), 'uid' => $userId]
        );
    }

    private function markJobStatus(int $jobId, string $status, ?string $reason = null): void
    {
        $this->db->execute(
            'UPDATE notification_jobs SET status = :s, last_error = :err, updated_at = :now WHERE id = :id',
            ['s' => $status, 'err' => $reason !== null ? substr($reason, 0, 500) : null, 'now' => gmdate('Y-m-d H:i:s'), 'id' => $jobId]
        );
    }
}
