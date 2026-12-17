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
     * Trả về bản ghi cấu hình nội bộ (dùng cho EmailQueueService/Provider).
     *
     * @return array<string, mixed>
     */
    public function getRawSettings(): array
    {
        $row = $this->db->fetchOne('SELECT * FROM email_settings ORDER BY id ASC LIMIT 1');
        return $row ?? [];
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
     * Gửi email thử nghiệm từ trang Admin (mặc định gửi tới default_notification_email đã cấu hình).
     *
     * @param array<string, mixed> $admin
     * @return array{ok: bool, message: string}
     */
    public function sendTestEmail(array $admin, ?string $targetEmail = null, ?Request $request = null): array
    {
        $settings = $this->getRawSettings();
        $to = trim((string) ($targetEmail ?: $settings['default_notification_email'] ?: ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'message' => 'Email nhận thử nghiệm không hợp lệ.'];
        }

        $rendered = $this->templates->render('test_email', [
            'event.date' => gmdate('Y-m-d H:i:s'),
            'action.url' => (string) $this->config->get('app.url', 'https://ourdays.ap.vn') . '/admin/settings/email',
        ]);

        $res = $this->provider->send($settings, $to, $rendered['subject'], $rendered['html'], $rendered['text']);
        $now = gmdate('Y-m-d H:i:s');

        $this->db->execute(
            'UPDATE email_settings SET last_test_status = :st, last_test_message = :msg, last_success_at = CASE WHEN :ok = 1 THEN :now ELSE last_success_at END, updated_at = :now2 WHERE id = :id',
            [
                'st' => $res['accepted'] ? 'success' : 'failed',
                'msg' => mb_substr((string) ($res['accepted'] ? 'Gửi email thử nghiệm thành công' : ($res['error_message'] ?? 'Lỗi gửi email')), 0, 255, 'UTF-8'),
                'ok' => $res['accepted'] ? 1 : 0,
                'now' => $now,
                'now2' => $now,
                'id' => (int) ($settings['id'] ?? 1),
            ]
        );

        $this->audit->log((int) $admin['id'], 'admin.email_test_sent', 'email_settings', (int) ($settings['id'] ?? 1), null, $res['accepted'] ? 'success' : 'failed', $request);

        return [
            'ok' => $res['accepted'],
            'message' => $res['accepted'] ? "Đã gửi email thử nghiệm tới {$to}." : ('Thất bại: ' . ($res['error_message'] ?? 'Lỗi không xác định')),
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
