<?php

declare(strict_types=1);

namespace App\Modules\Email;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Calendar\CalendarService;
use App\Modules\Life\LifeService;
use App\Modules\Task\TaskService;

/**
 * Tổng hợp bản tin thông minh: Daily Digest, Weekly Digest, Weekend Planner & Monthly Digest.
 * Không gửi nếu không có nội dung hữu ích (trừ khi người dùng bật daily_digest_always = 1).
 */
final class DigestService
{
    public function __construct(
        private readonly Database $db,
        private readonly EmailQueueService $emailQueue,
        private readonly CalendarService $calendar,
        private readonly LifeService $life,
        private readonly TaskService $tasks,
        private readonly Config $config
    ) {
    }

    /**
     * Sinh Daily Digest cho toàn bộ người dùng đang hoạt động (có idempotency key theo ngày).
     */
    public function generateDailyDigests(?string $dateYmd = null): int
    {
        $users = $this->db->fetchAll("SELECT * FROM users WHERE status = 'active' AND deleted_at IS NULL");
        $appUrl = rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/');
        $queued = 0;

        foreach ($users as $user) {
            $userId = (int) $user['id'];
            $email = $this->emailQueue->resolveVerifiedRecipientEmail($user);
            if ($email === null) {
                continue;
            }

            $pref = $this->db->fetchOne('SELECT * FROM email_preferences WHERE user_id = :uid LIMIT 1', ['uid' => $userId]);
            if ($pref !== null && (empty($pref['email_enabled']) || empty($pref['daily_digest_enabled']))) {
                continue;
            }

            $tz = (string) ($user['timezone'] ?? 'Asia/Ho_Chi_Minh');
            $today = $dateYmd ?? (new \DateTimeImmutable('now', new \DateTimeZone($tz)))->format('Y-m-d');

            $events = $this->calendar->aggregateEvents($userId, $today, $today, null, $tz);
            $openTasks = $this->tasks->listTasks($userId, null, 'open');
            $todayBirthdays = array_values(array_filter(
                $this->life->listBirthdays($userId, null, $tz),
                static fn (array $b): bool => (int) $b['days_until'] === 0
            ));

            $parts = [];
            if ($todayBirthdays !== []) {
                $parts[] = count($todayBirthdays) . ' sinh nhật hôm nay';
            }
            if ($events !== []) {
                $parts[] = count($events) . ' sự kiện';
            }
            if ($openTasks !== []) {
                $parts[] = count($openTasks) . ' công việc đang mở';
            }

            // Không gửi nếu không có nội dung hữu ích (trừ khi user bật daily_digest_always)
            $always = $pref !== null && !empty($pref['daily_digest_always']);
            if ($parts === [] && !$always) {
                continue;
            }

            $summary = $parts !== [] ? implode(', ', $parts) : 'Hôm nay bạn không có sự kiện hay công việc nào cần xử lý.';
            $jobId = $this->emailQueue->enqueue(
                idempotencyKey: "digest:daily:{$userId}:{$today}",
                recipientEmail: $email,
                templateKey: 'daily_digest',
                variables: [
                    'user.name' => (string) $user['display_name'],
                    'event.date' => $today,
                    'digest.summary' => $summary,
                    'action.url' => $appUrl . '/today',
                ],
                recipientUserId: $userId,
                module: 'digest',
                category: 'daily_digest'
            );

            if ($jobId !== null) {
                $queued++;
            }
        }

        return $queued;
    }
}
