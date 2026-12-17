#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Điểm vào Cron duy nhất (chạy mỗi phút: * * * * *).
 * Tự điều phối toàn bộ tác vụ nền trong 1 tiến trình PHP duy nhất có khóa flock chống trùng lặp:
 *  - Mỗi phút: nhắc nhở (Notification + SmartReminder), Automation outbox, gửi thông báo, gửi hàng đợi email.
 *  - Mỗi 10 phút: khôi phục email job bị treo (queue:recover).
 *  - Hằng ngày 06:00 (theo APP_TIMEZONE): tạo email digest hằng ngày.
 *  - Chủ nhật 03:00 (theo APP_TIMEZONE): dọn email_jobs cũ hơn 90 ngày.
 */

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

use App\Core\Database;
use App\Modules\Automation\AutomationService;
use App\Modules\Email\DigestService;
use App\Modules\Email\EmailQueueService;
use App\Modules\Notification\NotificationScheduler;
use App\Modules\Plan\PlanNotificationScheduler;
use App\Modules\Reminder\SmartReminderService;
use Psr\Log\LoggerInterface;

$tempDir = $rootDir . '/storage/temp';
if (!is_dir($tempDir)) {
    @mkdir($tempDir, 0750, true);
}

$lock = fopen($tempDir . '/cron.lock', 'c+');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

$start = microtime(true);

try {
    $factory = require $rootDir . '/bootstrap/app.php';
    $app = $factory($rootDir);
    $c = $app->container();

    /** @var Database $db */
    $db = $c->get(Database::class);
    /** @var LoggerInterface $logger */
    $logger = $c->get(LoggerInterface::class);

    $summary = [];
    $totalProcessed = 0;
    $hasError = false;

    $runStep = static function (string $name, callable $fn) use (&$summary, &$totalProcessed, &$hasError, $logger): void {
        try {
            $count = (int) $fn();
            $summary[$name] = $count;
            $totalProcessed += $count;
        } catch (Throwable $e) {
            $hasError = true;
            $summary[$name] = 'error';
            $logger->error('Cron step failed: ' . $name, [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
            fwrite(STDERR, sprintf("[%s] [ERR] %s: %s\n", date('Y-m-d H:i:s'), $name, $e->getMessage()));
        }
    };

    // 1. Tác vụ chạy mỗi phút
    $runStep('notif_enqueue', static fn (): int => $c->get(NotificationScheduler::class)->enqueueDueReminders());
    $runStep('smart_reminders', static fn (): int => $c->get(SmartReminderService::class)->processDueReminders());
    $runStep('plan_reminders', static fn (): int => $c->get(PlanNotificationScheduler::class)->enqueueDuePlanEmails());
    $runStep('automations', static fn (): int => $c->get(AutomationService::class)->processOutbox());
    $runStep('notif_send', static fn (): int => array_sum($c->get(NotificationScheduler::class)->processPendingJobs()));
    $runStep('email_work', static fn (): int => array_sum($c->get(EmailQueueService::class)->processBatch(50)));

    // Giờ hiện tại theo APP_TIMEZONE (mặc định Asia/Ho_Chi_Minh)
    $minute = (int) date('i');
    $hm = date('H:i');
    $weekday = (int) date('w'); // 0 = Chủ nhật

    // 2. Mỗi 10 phút: khôi phục job email bị treo
    if ($minute % 10 === 0) {
        $runStep('queue_recover', static fn (): int => $c->get(EmailQueueService::class)->recoverStuckJobs(10));
    }

    // 3. Hằng ngày lúc 06:00: tạo email digest
    if ($hm === '06:00') {
        $runStep('digests', static fn (): int => $c->get(DigestService::class)->generateDailyDigests());
    }

    // 4. Chủ nhật lúc 03:00: dọn email_jobs cũ hơn 90 ngày
    if ($weekday === 0 && $hm === '03:00') {
        $runStep('email_cleanup', static function () use ($db): int {
            $cutoff = gmdate('Y-m-d H:i:s', time() - (90 * 86400));
            return $db->execute(
                "DELETE FROM email_jobs WHERE status IN ('accepted', 'delivered', 'cancelled') AND created_at < :c",
                ['c' => $cutoff]
            );
        });
    }

    $durationMs = (int) round((microtime(true) - $start) * 1000);
    $db->execute(
        "INSERT INTO scheduler_runs (command_name, status, processed_count, duration_ms, ran_at) VALUES (:c, :st, :cnt, :ms, :now)",
        [
            'c' => 'cron:tick',
            'st' => $hasError ? 'partial' : 'ok',
            'cnt' => $totalProcessed,
            'ms' => $durationMs,
            'now' => gmdate('Y-m-d H:i:s'),
        ]
    );

    echo sprintf(
        "[%s] cron:tick %s (%dms) %s\n",
        date('Y-m-d H:i:s'),
        $hasError ? 'PARTIAL' : 'OK',
        $durationMs,
        json_encode($summary, JSON_UNESCAPED_UNICODE)
    );
} finally {
    flock($lock, LOCK_UN);
    fclose($lock);
}
