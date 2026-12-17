<?php

declare(strict_types=1);

namespace App\Modules\Plan;

use App\Core\Config;
use App\Core\Database;
use App\Modules\Email\EmailQueueService;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Lập lịch gửi email thông báo kế hoạch đi chơi (chỉ chạy qua Cron -> đẩy vào email_jobs, không bao giờ gửi trực tiếp trong request web):
 *  1. Thông báo sắp đến ngày đi chơi (theo remind_before_days) đến toàn bộ thành viên trong nhóm (chưa từ chối).
 *  2. Thông báo khi đến giờ khởi hành kế hoạch và khi đến giờ từng mốc lịch trình trong ngày / nhiều ngày (1 tuần, 1 tháng...).
 */
final class PlanNotificationScheduler
{
    public function __construct(
        private readonly Database $db,
        private readonly EmailQueueService $emailQueue,
        private readonly Config $config
    ) {
    }

    public function enqueueDuePlanEmails(?DateTimeImmutable $nowOverride = null): int
    {
        $tzName = (string) $this->config->get('app.timezone', 'Asia/Ho_Chi_Minh');
        $tz = new DateTimeZone($tzName);
        $nowLocal = $nowOverride !== null ? $nowOverride->setTimezone($tz) : new DateTimeImmutable('now', $tz);
        $todayStr = $nowLocal->format('Y-m-d');
        $currentHour = (int) $nowLocal->format('G');
        $appUrl = rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/');

        $plans = $this->db->fetchAll(
            "SELECT p.*, r.public_id
             FROM plans p
             INNER JOIN resources r ON r.id = p.resource_id
             WHERE p.deleted_at IS NULL
               AND r.deleted_at IS NULL
               AND p.start_date IS NOT NULL
               AND p.status NOT IN ('cancelled', 'completed', 'postponed')"
        );

        $queued = 0;

        foreach ($plans as $plan) {
            $planId = (int) $plan['id'];
            $startDate = (string) $plan['start_date'];
            $endDate = !empty($plan['end_date']) ? (string) $plan['end_date'] : $startDate;

            // Bỏ qua các kế hoạch đã kết thúc từ hôm qua trở về trước
            if ($endDate < $todayStr) {
                continue;
            }

            $members = $this->db->fetchAll(
                "SELECT pm.user_id, pm.rsvp_status, u.email, u.display_name
                 FROM plan_members pm
                 INNER JOIN users u ON u.id = pm.user_id
                 WHERE pm.plan_id = :pid
                   AND pm.rsvp_status != 'declined'
                   AND u.deleted_at IS NULL
                   AND u.status = 'active'",
                ['pid' => $planId]
            );
            if ($members === []) {
                continue;
            }

            $typeLabel = PlanService::PLAN_TYPES[(string) ($plan['plan_type'] ?? 'solo')] ?? 'Kế hoạch đi chơi';
            $durationLabel = PlanService::durationLabel($plan);
            $planUrl = $appUrl . '/plans/' . (string) $plan['public_id'];
            $planStartTime = !empty($plan['start_time']) ? substr((string) $plan['start_time'], 0, 5) : '08:00';

            // 1. Nhắc sắp đến ngày đi chơi (gửi từ 07:00 sáng trở đi khi đúng số ngày nhắc trước)
            $remindDays = (int) ($plan['remind_before_days'] ?? 1);
            if ($remindDays > 0 && $startDate > $todayStr && $currentHour >= 7) {
                $todayDate = new DateTimeImmutable($todayStr, $tz);
                $tripStart = new DateTimeImmutable($startDate, $tz);
                $daysRemaining = (int) $todayDate->diff($tripStart)->days;

                if ($daysRemaining === $remindDays) {
                    $firstItems = $this->db->fetchAll(
                        'SELECT title FROM plan_itinerary_items WHERE plan_id = :pid ORDER BY day_number ASC, sort_order ASC LIMIT 3',
                        ['pid' => $planId]
                    );
                    $summary = $firstItems !== []
                        ? implode(', ', array_map(static fn (array $r): string => (string) $r['title'], $firstItems))
                        : ((string) ($plan['description'] ?? 'Xem chi tiết trong lịch trình'));

                    foreach ($members as $m) {
                        $uid = (int) $m['user_id'];
                        $ikey = "plan_upcoming:{$planId}:{$startDate}:d{$daysRemaining}:u{$uid}";
                        $jobId = $this->emailQueue->enqueue(
                            $ikey,
                            (string) $m['email'],
                            'plan_upcoming_reminder',
                            [
                                'user.name' => (string) $m['display_name'],
                                'plan.title' => (string) $plan['title'],
                                'plan.type_label' => $typeLabel,
                                'plan.duration_label' => $durationLabel,
                                'plan.days_remaining' => (string) $daysRemaining,
                                'plan.start_date' => $startDate,
                                'plan.end_date' => $endDate,
                                'plan.start_time' => $planStartTime,
                                'plan.summary' => $summary,
                                'action.url' => $planUrl,
                            ],
                            $uid,
                            (int) $plan['resource_id'],
                            'plans',
                            'reminder',
                            null,
                            null,
                            null,
                            2
                        );
                        if ($jobId !== null) {
                            $queued++;
                        }
                    }
                }
            }

            // 2. Nhắc khi đến giờ đi chơi (giờ khởi hành kế hoạch)
            if (!empty($plan['remind_at_start']) && $startDate === $todayStr) {
                $planStartDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$startDate} {$planStartTime}", $tz);
                if ($planStartDt !== false && $this->isWithinTriggerWindow($nowLocal, $planStartDt, 15)) {
                    foreach ($members as $m) {
                        $uid = (int) $m['user_id'];
                        $ikey = "plan_start:{$planId}:{$startDate}:{$planStartTime}:u{$uid}";
                        $jobId = $this->emailQueue->enqueue(
                            $ikey,
                            (string) $m['email'],
                            'plan_start_now',
                            [
                                'user.name' => (string) $m['display_name'],
                                'plan.title' => (string) $plan['title'],
                                'plan.type_label' => $typeLabel,
                                'plan.item_title' => 'Khởi hành: ' . (string) $plan['title'],
                                'plan.start_date' => $startDate,
                                'plan.start_time' => $planStartTime,
                                'plan.location' => (string) ($plan['transport_notes'] ?: 'Xem lịch trình chi tiết'),
                                'action.url' => $planUrl,
                            ],
                            $uid,
                            (int) $plan['resource_id'],
                            'plans',
                            'reminder',
                            null,
                            null,
                            null,
                            1
                        );
                        if ($jobId !== null) {
                            $queued++;
                        }
                    }
                }
            }

            // 3. Nhắc khi đến giờ từng mốc lịch trình (hỗ trợ cả kế hoạch nhiều ngày / 1 tuần / 1 tháng)
            if (!empty($plan['remind_at_start'])) {
                $items = $this->db->fetchAll(
                    'SELECT id, day_number, title, start_time, place_snapshot_json FROM plan_itinerary_items WHERE plan_id = :pid AND start_time IS NOT NULL',
                    ['pid' => $planId]
                );
                $baseDate = new DateTimeImmutable($startDate, $tz);

                foreach ($items as $item) {
                    $dayOffset = max(0, ((int) $item['day_number']) - 1);
                    $itemDate = $baseDate->modify("+{$dayOffset} days")->format('Y-m-d');
                    if ($itemDate !== $todayStr) {
                        continue;
                    }

                    $itemTime = substr((string) $item['start_time'], 0, 5);
                    $itemDt = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$itemDate} {$itemTime}", $tz);
                    if ($itemDt === false || !$this->isWithinTriggerWindow($nowLocal, $itemDt, 15)) {
                        continue;
                    }

                    $location = 'Xem trong lịch trình';
                    if (!empty($item['place_snapshot_json'])) {
                        $snap = json_decode((string) $item['place_snapshot_json'], true);
                        if (is_array($snap)) {
                            $locParts = array_filter([
                                (string) ($snap['name'] ?? ''),
                                (string) ($snap['address_detail'] ?? ''),
                            ]);
                            if ($locParts !== []) {
                                $location = implode(' — ', $locParts);
                            }
                        }
                    }

                    foreach ($members as $m) {
                        $uid = (int) $m['user_id'];
                        $ikey = "plan_item:{$planId}:{$item['id']}:{$itemDate}:{$itemTime}:u{$uid}";
                        $jobId = $this->emailQueue->enqueue(
                            $ikey,
                            (string) $m['email'],
                            'plan_start_now',
                            [
                                'user.name' => (string) $m['display_name'],
                                'plan.title' => (string) $plan['title'],
                                'plan.type_label' => $typeLabel,
                                'plan.item_title' => 'Ngày ' . (int) $item['day_number'] . ': ' . (string) $item['title'],
                                'plan.start_date' => $itemDate,
                                'plan.start_time' => $itemTime,
                                'plan.location' => $location,
                                'action.url' => $planUrl,
                            ],
                            $uid,
                            (int) $plan['resource_id'],
                            'plans',
                            'reminder',
                            null,
                            null,
                            null,
                            1
                        );
                        if ($jobId !== null) {
                            $queued++;
                        }
                    }
                }
            }
        }

        return $queued;
    }

    private function isWithinTriggerWindow(DateTimeImmutable $now, DateTimeImmutable $target, int $windowMinutes): bool
    {
        $diff = $now->getTimestamp() - $target->getTimestamp();
        return $diff >= 0 && $diff <= ($windowMinutes * 60);
    }
}
