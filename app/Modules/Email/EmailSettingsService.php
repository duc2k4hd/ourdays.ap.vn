<?php

declare(strict_types=1);

namespace App\Modules\Email;

use App\Contracts\EmailProviderInterface;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Modules\Permission\AuditLogger;
use App\Support\Crypto;

final class EmailSettingsService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config,
        private readonly EmailProviderInterface $provider,
        private readonly EmailTemplateService $templates,
        private readonly AuditLogger $audit
    ) {
    }

    /**
     * Trả về bản ghi cấu hình nội bộ (ưu tiên giá trị Admin đã lưu trong DB,
     * tự động lấy fallback từ biến môi trường MAIL_* trong .env nếu DB chưa cấu hình).
     *
     * @return array<string, mixed>
     */
    public function getRawSettings(): array
    {
        $row = $this->db->fetchOne('SELECT * FROM email_settings ORDER BY id ASC LIMIT 1') ?? [];

        $envHost = trim((string) ($_ENV['MAIL_HOST'] ?? ''));
        $envPort = (int) ($_ENV['MAIL_PORT'] ?? 587);
        $envEnc = strtolower(trim((string) ($_ENV['MAIL_ENCRYPTION'] ?? 'tls')));
        $envUser = trim((string) ($_ENV['MAIL_USERNAME'] ?? ''));
        $envPass = (string) ($_ENV['MAIL_PASSWORD'] ?? '');
        $envFromAddr = trim((string) ($_ENV['MAIL_FROM_ADDRESS'] ?? $envUser));
        $envFromName = trim((string) ($_ENV['MAIL_FROM_NAME'] ?? (string) $this->config->get('app.name', 'My Space')));

        $dbHasHost = trim((string) ($row['smtp_host'] ?? '')) !== '';

        if (!$dbHasHost && $envHost !== '') {
            $row['smtp_host'] = $envHost;
            $row['smtp_port'] = $envPort > 0 ? $envPort : 587;
            $row['smtp_encryption'] = in_array($envEnc, ['tls', 'ssl', 'none'], true) ? $envEnc : 'tls';
            $row['smtp_auth'] = $envUser !== '' ? 1 : 0;
            // Nếu Admin chưa cấu hình DB nhưng .env đã khai báo MAIL_HOST -> tự động bật gửi qua Cron
            if (empty($row['updated_by'])) {
                $row['is_enabled'] = 1;
            }
        }
        if (trim((string) ($row['smtp_username'] ?? '')) === '' && $envUser !== '') {
            $row['smtp_username'] = $envUser;
        }
        if (trim((string) ($row['smtp_password_enc'] ?? '')) === '' && $envPass !== '') {
            $row['smtp_password_enc'] = $envPass;
        }
        if (trim((string) ($row['sender_email'] ?? '')) === '' && $envFromAddr !== '') {
            $row['sender_email'] = $envFromAddr;
        }
        if (trim((string) ($row['sender_name'] ?? '')) === '' && $envFromName !== '') {
            $row['sender_name'] = $envFromName;
        }

        return $row;
    }

    /**
     * Trả về cấu hình an toàn cho giao diện Admin (KHÔNG BAO GIỜ trả smtp_password_enc dạng plaintext).
     *
     * @return array<string, mixed>
     */
    public function getSafeSettingsForView(): array
    {
        $row = $this->getRawSettings();
        $row['has_smtp_password'] = !empty($row['smtp_password_enc']);
        unset($row['smtp_password_enc']);
        return $row;
    }

    /**
     * @param array<string, mixed> $admin
     * @param array<string, mixed> $input
     */
    public function updateSettings(array $admin, array $input, ?Request $request = null): void
    {
        $current = $this->getRawSettings();
        $appKey = (string) $this->config->get('app.key', '');
        $now = gmdate('Y-m-d H:i:s');

        $newPassEnc = (string) ($current['smtp_password_enc'] ?? '');
        if (isset($input['smtp_password']) && is_string($input['smtp_password']) && $input['smtp_password'] !== '') {
            $newPassEnc = Crypto::encrypt($input['smtp_password'], $appKey);
        }

        $this->db->execute(
            'UPDATE email_settings SET
                is_enabled = :en,
                default_provider = :prov,
                smtp_host = :host,
                smtp_port = :port,
                smtp_username = :user,
                smtp_password_enc = :pass,
                smtp_encryption = :enc,
                smtp_auth = :auth,
                smtp_timeout = :tout,
                sender_name = :sname,
                sender_email = :semail,
                reply_to_name = :rname,
                reply_to_email = :remail,
                default_notification_email = :def_em,
                system_alert_email = :sys_em,
                security_alert_email = :sec_em,
                rate_limit_per_min = :rl_m,
                rate_limit_per_hour = :rl_h,
                rate_limit_per_day = :rl_d,
                max_retries = :mret,
                retry_backoff_seconds = :rback,
                updated_by = :by,
                updated_at = :now
             WHERE id = :id',
            [
                'en' => !empty($input['is_enabled']) ? 1 : 0,
                'prov' => (string) ($input['default_provider'] ?? 'smtp'),
                'host' => trim((string) ($input['smtp_host'] ?? '')),
                'port' => max(1, min(65535, (int) ($input['smtp_port'] ?? 587))),
                'user' => trim((string) ($input['smtp_username'] ?? '')),
                'pass' => $newPassEnc,
                'enc' => in_array(($input['smtp_encryption'] ?? 'tls'), ['tls', 'ssl', 'none'], true) ? $input['smtp_encryption'] : 'tls',
                'auth' => !empty($input['smtp_auth']) ? 1 : 0,
                'tout' => max(5, min(30, (int) ($input['smtp_timeout'] ?? 15))),
                'sname' => trim((string) ($input['sender_name'] ?? 'My Space')),
                'semail' => trim((string) ($input['sender_email'] ?? '')),
                'rname' => !empty($input['reply_to_name']) ? trim((string) $input['reply_to_name']) : null,
                'remail' => !empty($input['reply_to_email']) ? trim((string) $input['reply_to_email']) : null,
                'def_em' => trim((string) ($input['default_notification_email'] ?? '')),
                'sys_em' => trim((string) ($input['system_alert_email'] ?? '')),
                'sec_em' => trim((string) ($input['security_alert_email'] ?? '')),
                'rl_m' => max(1, (int) ($input['rate_limit_per_min'] ?? 30)),
                'rl_h' => max(1, (int) ($input['rate_limit_per_hour'] ?? 300)),
                'rl_d' => max(1, (int) ($input['rate_limit_per_day'] ?? 2000)),
                'mret' => max(1, min(10, (int) ($input['max_retries'] ?? 3))),
                'rback' => max(10, (int) ($input['retry_backoff_seconds'] ?? 60)),
                'by' => (int) $admin['id'],
                'now' => $now,
                'id' => (int) ($current['id'] ?? 1),
            ]
        );

        $this->audit->log((int) $admin['id'], 'admin.email_settings_updated', 'email_settings', (int) ($current['id'] ?? 1), null, 'success', $request);
    }

    /**
     * Đưa email thử nghiệm vào hàng đợi (email_jobs) để Cron gửi bất đồng bộ — tránh block/sập web server.
     *
     * @param array<string, mixed> $admin
     * @return array{ok: bool, message: string}
     */
    public function sendTestEmail(array $admin, ?string $targetEmail = null, ?Request $request = null): array
    {
        $settings = $this->getRawSettings();
        $to = strtolower(trim((string) ($targetEmail ?: $settings['default_notification_email'] ?: '')));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'message' => 'Email nhận thử nghiệm không hợp lệ.'];
        }

        $tpl = $this->templates->findByKey('test_email');
        if ($tpl === null) {
            return ['ok' => false, 'message' => 'Không tìm thấy mẫu email test_email.'];
        }

        $now = gmdate('Y-m-d H:i:s');
        $publicId = \App\Support\Ulid::generate();
        $vars = [
            'event.date' => $now,
            'action.url' => (string) $this->config->get('app.url', 'https://ourdays.ap.vn') . '/admin/settings/email',
        ];

        $this->db->execute(
            "INSERT INTO email_jobs (
                public_id, idempotency_key, module, category, recipient_user_id, recipient_email,
                template_key, subject, variables_json, priority, status, attempts, max_attempts,
                scheduled_at, created_at, updated_at
             ) VALUES (
                :pub, :ikey, 'system', 'system', :uid, :email,
                'test_email', :subj, :vars, 1, 'pending', 0, :max_att,
                :sched, :c, :u
             )",
            [
                'pub' => $publicId,
                'ikey' => 'test_email:' . $publicId,
                'uid' => (int) $admin['id'],
                'email' => $to,
                'subj' => (string) $tpl['subject'],
                'vars' => (string) json_encode($vars, JSON_UNESCAPED_UNICODE),
                'max_att' => max(1, (int) ($settings['max_retries'] ?? 3)),
                'sched' => $now,
                'c' => $now,
                'u' => $now,
            ]
        );

        $this->db->execute(
            'UPDATE email_settings SET last_test_status = :st, last_test_message = :msg, updated_at = :now WHERE id = :id',
            [
                'st' => 'queued',
                'msg' => "Đã đưa email thử nghiệm tới {$to} vào hàng đợi Cron ({$publicId})",
                'now' => $now,
                'id' => (int) ($settings['id'] ?? 1),
            ]
        );

        $this->audit->log((int) $admin['id'], 'admin.email_test_queued', 'email_settings', (int) ($settings['id'] ?? 1), null, 'success', $request);

        return [
            'ok' => true,
            'message' => "Đã đưa email thử nghiệm tới {$to} vào hàng đợi. Cron sẽ gửi trong vòng 1 phút.",
        ];
    }

    /**
     * @return array<string, int>
     */
    public function monitoringStats(): array
    {
        $scalar = fn (string $sql): int => (int) (($this->db->fetchOne($sql) ?: ['c' => 0])['c'] ?? 0);
        return [
            'total' => $scalar('SELECT COUNT(*) AS c FROM email_jobs'),
            'pending' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status IN ('pending', 'scheduled')"),
            'accepted' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status = 'accepted'"),
            'delivered' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status = 'delivered'"),
            'retrying' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status = 'retrying'"),
            'failed' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status IN ('failed', 'dead_letter')"),
            'cancelled' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status = 'cancelled'"),
            'suppressed' => $scalar("SELECT COUNT(*) AS c FROM email_jobs WHERE status = 'suppressed'"),
        ];
    }
}
