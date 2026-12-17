<?php

declare(strict_types=1);

namespace App\Modules\Email;

use App\Contracts\EmailProviderInterface;
use App\Core\Database;
use App\Modules\Permission\AuthorizationService;
use App\Modules\User\UserRepository;
use App\Support\Ulid;
use Throwable;

/**
 * Hàng đợi gửi email chuẩn production:
 * - Idempotency key duy nhất chống gửi trùng
 * - Atomic job claiming chống 2 worker xử lý cùng 1 job
 * - Kiểm tra lại quyền truy cập, trạng thái tài khoản, email_suppressions & email_preferences NGAY TRƯỚC KHI GỬI
 * - Không đánh dấu 'delivered' chỉ vì SMTP chấp nhận (dùng 'accepted')
 * - Exponential backoff + Dead Letter Queue + Recover job bị treo
 */
final class EmailQueueService
{
    public function __construct(
        private readonly Database $db,
        private readonly EmailSettingsService $settingsService,
        private readonly EmailTemplateService $templates,
        private readonly EmailProviderInterface $provider,
        private readonly AuthorizationService $authz,
        private readonly UserRepository $users
    ) {
    }

    /**
     * Đưa email vào hàng đợi (an toàn với idempotency_key).
     *
     * @param array<string, mixed> $variables
     */
    public function enqueue(
        string $idempotencyKey,
        string $recipientEmail,
        string $templateKey,
        array $variables,
        ?int $recipientUserId = null,
        ?int $resourceId = null,
        string $module = 'system',
        string $category = 'reminder',
        ?string $scheduledAtUtc = null,
        ?string $eventId = null,
        ?int $automationRuleId = null,
        int $priority = 2
    ): ?string {
        $cleanEmail = strtolower(trim($recipientEmail));
        if (filter_var($cleanEmail, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        $exists = $this->db->fetchOne('SELECT public_id FROM email_jobs WHERE idempotency_key = :k LIMIT 1', ['k' => $idempotencyKey]);
        if ($exists !== null) {
            return null; // Chống đưa vào hàng đợi trùng lặp
        }

        $tpl = $this->templates->findByKey($templateKey);
        if ($tpl === null) {
            return null;
        }

        $now = gmdate('Y-m-d H:i:s');
        $sched = $scheduledAtUtc ?? $now;
        $status = $sched > $now ? 'scheduled' : 'pending';
        $publicId = Ulid::generate();
        $settings = $this->settingsService->getRawSettings();
        $maxAttempts = max(1, (int) ($settings['max_retries'] ?? 3));

        $this->db->execute(
            'INSERT INTO email_jobs (
                public_id, idempotency_key, event_id, automation_rule_id, module, category,
                recipient_user_id, recipient_email, template_key, resource_id, subject, variables_json,
                priority, status, attempts, max_attempts, scheduled_at, created_at, updated_at
             ) VALUES (
                :pub, :ikey, :evid, :arid, :mod, :cat,
                :uid, :email, :tkey, :rid, :subj, :vars,
                :prio, :st, 0, :max_att, :sched, :c, :u
             )',
            [
                'pub' => $publicId,
                'ikey' => $idempotencyKey,
                'evid' => $eventId,
                'arid' => $automationRuleId,
                'mod' => $module,
                'cat' => $category,
                'uid' => $recipientUserId,
                'email' => $cleanEmail,
                'tkey' => $templateKey,
                'rid' => $resourceId,
                'subj' => (string) $tpl['subject'],
                'vars' => (string) json_encode($variables, JSON_UNESCAPED_UNICODE),
                'prio' => max(1, min(5, $priority)),
                'st' => $status,
                'max_att' => $maxAttempts,
                'sched' => $sched,
                'c' => $now,
                'u' => $now,
            ]
        );

        return $publicId;
    }

    /**
     * Xử lý lô email đến hạn với atomic claiming.
     *
     * @return array{accepted: int, cancelled: int, suppressed: int, retrying: int, dead_letter: int}
     */
    public function processBatch(int $batchSize = 25, ?string $nowUtc = null): array
    {
        $stats = ['accepted' => 0, 'cancelled' => 0, 'suppressed' => 0, 'retrying' => 0, 'dead_letter' => 0];
        $settings = $this->settingsService->getRawSettings();

        if (empty($settings['is_enabled']) || !empty($settings['queue_paused'])) {
            return $stats;
        }

        $now = $nowUtc ?? gmdate('Y-m-d H:i:s');
        $this->recordHeartbeat('email_worker', $now);

        $candidates = $this->db->fetchAll(
            "SELECT id FROM email_jobs
             WHERE (status IN ('pending', 'scheduled') AND scheduled_at <= :now1)
                OR (status = 'retrying' AND next_retry_at <= :now2)
             ORDER BY priority ASC, id ASC
             LIMIT " . max(1, min(100, $batchSize)),
            ['now1' => $now, 'now2' => $now]
        );

        foreach ($candidates as $cand) {
            $jobId = (int) $cand['id'];

            // Atomic claiming: chỉ 1 worker giành được quyền xử lý job này
            $claimed = $this->db->execute(
                "UPDATE email_jobs
                 SET status = 'processing', locked_at = :now, updated_at = :now2
                 WHERE id = :id AND status IN ('pending', 'scheduled', 'retrying')",
                ['now' => $now, 'now2' => $now, 'id' => $jobId]
            );
            if ($claimed !== 1) {
                continue;
            }

            $job = $this->db->fetchOne('SELECT * FROM email_jobs WHERE id = :id LIMIT 1', ['id' => $jobId]);
            if ($job === null) {
                continue;
            }

            $outcome = $this->processSingleClaimedJob($job, $settings, $now);
            if (isset($stats[$outcome])) {
                $stats[$outcome]++;
            }
        }

        return $stats;
    }

    /**
     * Khôi phục các job bị treo ở trạng thái 'processing' quá $timeoutMinutes phút (khi worker dừng đột ngột).
     */
    public function recoverStuckJobs(int $timeoutMinutes = 10): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - ($timeoutMinutes * 60));
        $now = gmdate('Y-m-d H:i:s');
        return $this->db->execute(
            "UPDATE email_jobs
             SET status = 'retrying', locked_at = NULL, next_retry_at = :now, updated_at = :now2
             WHERE status = 'processing' AND locked_at < :cutoff",
            ['now' => $now, 'now2' => $now, 'cutoff' => $cutoff]
        );
    }

    /**
     * @param array<string, mixed> $job
     * @param array<string, mixed> $settings
     */
    private function processSingleClaimedJob(array $job, array $settings, string $now): string
    {
        $jobId = (int) $job['id'];
        $email = strtolower((string) $job['recipient_email']);
        $category = (string) $job['category'];
        $userId = $job['recipient_user_id'] !== null ? (int) $job['recipient_user_id'] : null;
        $resourceId = $job['resource_id'] !== null ? (int) $job['resource_id'] : null;

        // 1. Kiểm tra Suppression List (bỏ qua đối với email bảo mật khẩn cấp trừ khi hard bounce)
        $supp = $this->db->fetchOne('SELECT reason FROM email_suppressions WHERE email = :e LIMIT 1', ['e' => $email]);
        if ($supp !== null && ($category !== 'security' || $supp['reason'] === 'bounce')) {
            $this->finishJob($jobId, 'suppressed', null, null, 'SUPPRESSED', 'Địa chỉ nằm trong danh sách từ chối gửi: ' . $supp['reason'], $now);
            return 'suppressed';
        }

        // 2. Nếu có recipient_user_id: kiểm tra lại tài khoản active, quyền tài nguyên & email_preferences NGAY TRƯỚC KHI GỬI
        if ($userId !== null) {
            $user = $this->users->findActiveById($userId);
            if ($user === null) {
                $this->finishJob($jobId, 'cancelled', null, null, 'USER_INACTIVE', 'Tài khoản bị khóa hoặc không hoạt động.', $now);
                return 'cancelled';
            }

            if ($resourceId !== null && !$this->authz->canResource($user, $resourceId, 'view')) {
                $this->finishJob($jobId, 'cancelled', null, null, 'ACCESS_REVOKED', 'Quyền truy cập tài nguyên đã bị thu hồi hoặc tài nguyên đã bị xóa.', $now);
                return 'cancelled';
            }

            if ($category !== 'security' && !$this->isEmailCategoryEnabledForUser($userId, $category)) {
                $this->finishJob($jobId, 'cancelled', null, null, 'PREFERENCE_DISABLED', 'Người dùng đã tắt nhận email cho danh mục này.', $now);
                return 'cancelled';
            }

            // Kiểm tra lại email đích mới nhất đã xác minh của người dùng
            $resolvedEmail = $this->resolveVerifiedRecipientEmail($user);
            if ($resolvedEmail === null) {
                $this->finishJob($jobId, 'cancelled', null, null, 'EMAIL_UNVERIFIED', 'Người dùng chưa có địa chỉ email đã xác minh.', $now);
                return 'cancelled';
            }
            $email = $resolvedEmail;
        }

        // 3. Render mẫu email an toàn và gửi qua Provider
        try {
            $vars = json_decode((string) $job['variables_json'], true);
            $rendered = $this->templates->render((string) $job['template_key'], is_array($vars) ? $vars : []);
            $result = $this->provider->send($settings, $email, $rendered['subject'], $rendered['html'], $rendered['text']);

            if ($result['accepted']) {
                // Chỉ đánh dấu 'accepted' (SMTP chấp nhận), KHÔNG tự đánh dấu 'delivered'
                $this->finishJob($jobId, 'accepted', $this->provider->name(), $result['message_id'], null, null, $now);
                $this->db->execute('UPDATE email_settings SET last_success_at = :now WHERE id = :id', ['now' => $now, 'id' => (int) ($settings['id'] ?? 1)]);
                return 'accepted';
            }

            return $this->handleFailure($job, $settings, (string) ($result['error_code'] ?? 'PROVIDER_ERROR'), (string) ($result['error_message'] ?? 'Gửi thất bại'), $now);
        } catch (Throwable $e) {
            return $this->handleFailure($job, $settings, 'RENDER_OR_SEND_EXCEPTION', $e->getMessage(), $now);
        }
    }

    /**
     * @param array<string, mixed> $job
     * @param array<string, mixed> $settings
     */
    private function handleFailure(array $job, array $settings, string $code, string $message, string $now): string
    {
        $jobId = (int) $job['id'];
        $attempts = ((int) $job['attempts']) + 1;
        $maxAttempts = (int) $job['max_attempts'];
        $cleanErr = mb_substr($message, 0, 480, 'UTF-8');

        if ($attempts >= $maxAttempts) {
            $this->db->execute(
                "UPDATE email_jobs
                 SET status = 'dead_letter', attempts = :att, locked_at = NULL, processed_at = :now,
                     error_code = :code, error_message = :msg, updated_at = :now2
                 WHERE id = :id",
                ['att' => $attempts, 'now' => $now, 'code' => $code, 'msg' => $cleanErr, 'now2' => $now, 'id' => $jobId]
            );
            $this->db->execute(
                'INSERT INTO failed_jobs (job_type, payload_json, error_message, failed_at) VALUES (:t, :p, :e, :now)',
                ['t' => 'email_job', 'p' => json_encode(['email_job_id' => $jobId, 'template' => $job['template_key']]), 'e' => $cleanErr, 'now' => $now]
            );
            return 'dead_letter';
        }

        $baseBackoff = max(10, (int) ($settings['retry_backoff_seconds'] ?? 60));
        $delay = $baseBackoff * (3 ** ($attempts - 1));
        $nextRetry = gmdate('Y-m-d H:i:s', time() + $delay);

        $this->db->execute(
            "UPDATE email_jobs
             SET status = 'retrying', attempts = :att, locked_at = NULL, next_retry_at = :next,
                 error_code = :code, error_message = :msg, updated_at = :now
             WHERE id = :id",
            ['att' => $attempts, 'next' => $nextRetry, 'code' => $code, 'msg' => $cleanErr, 'now' => $now, 'id' => $jobId]
        );
        return 'retrying';
    }

    private function finishJob(int $jobId, string $status, ?string $provider, ?string $msgId, ?string $errCode, ?string $errMsg, string $now): void
    {
        $this->db->execute(
            'UPDATE email_jobs
             SET status = :st, attempts = attempts + 1, locked_at = NULL, processed_at = :now,
                 provider = :prov, provider_message_id = :mid, error_code = :ecode, error_message = :emsg, updated_at = :now2
             WHERE id = :id',
            [
                'st' => $status,
                'now' => $now,
                'prov' => $provider,
                'mid' => $msgId,
                'ecode' => $errCode,
                'emsg' => $errMsg !== null ? mb_substr($errMsg, 0, 480, 'UTF-8') : null,
                'now2' => $now,
                'id' => $jobId,
            ]
        );
    }

    private function isEmailCategoryEnabledForUser(int $userId, string $category): bool
    {
        $pref = $this->db->fetchOne('SELECT * FROM email_preferences WHERE user_id = :uid LIMIT 1', ['uid' => $userId]);
        if ($pref === null) {
            return true; // Mặc định cho phép các nhắc nhở thiết yếu
        }
        if (empty($pref['email_enabled'])) {
            return false;
        }
        if (!empty($pref['paused_until']) && strtotime((string) $pref['paused_until'] . ' UTC') > time()) {
            return false;
        }
        $cats = json_decode((string) $pref['categories_json'], true);
        if (is_array($cats) && array_key_exists($category, $cats)) {
            return (bool) $cats[$category];
        }
        return true;
    }

    /**
     * Chỉ trả về email đã được xác minh (email thông báo riêng đã xác minh hoặc email Google đã xác minh).
     *
     * @param array<string, mixed> $user
     */
    public function resolveVerifiedRecipientEmail(array $user): ?string
    {
        $pref = $this->db->fetchOne('SELECT notification_email, notification_email_verified_at FROM email_preferences WHERE user_id = :uid LIMIT 1', ['uid' => (int) $user['id']]);
        if ($pref !== null && !empty($pref['notification_email']) && !empty($pref['notification_email_verified_at'])) {
            return strtolower(trim((string) $pref['notification_email']));
        }
        if (!empty($user['email']) && !empty($user['email_verified_at'])) {
            return strtolower(trim((string) $user['email']));
        }
        return null;
    }

    private function recordHeartbeat(string $workerName, string $now): void
    {
        $exists = $this->db->fetchOne('SELECT worker_name FROM worker_heartbeats WHERE worker_name = :w', ['w' => $workerName]);
        if ($exists !== null) {
            $this->db->execute("UPDATE worker_heartbeats SET status = 'alive', last_seen_at = :now WHERE worker_name = :w", ['now' => $now, 'w' => $workerName]);
        } else {
            $this->db->execute("INSERT INTO worker_heartbeats (worker_name, status, last_seen_at) VALUES (:w, 'alive', :now)", ['w' => $workerName, 'now' => $now]);
        }
    }
}
