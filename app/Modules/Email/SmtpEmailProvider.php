<?php

declare(strict_types=1);

namespace App\Modules\Email;

use App\Contracts\EmailProviderInterface;
use App\Core\Config;
use App\Support\Crypto;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

/**
 * Nhà cung cấp SMTP sử dụng PHPMailer chính thức qua Composer.
 * Tích hợp chống SSRF (chặn IP nội bộ/loopback) và chống Email Header / CRLF Injection.
 */
final class SmtpEmailProvider implements EmailProviderInterface
{
    public function __construct(private readonly Config $config)
    {
    }

    public function name(): string
    {
        return 'smtp';
    }

    public function send(
        array $settings,
        string $toEmail,
        string $subject,
        string $htmlBody,
        string $textBody
    ): array {
        try {
            $cleanTo = $this->sanitizeEmailHeader($toEmail);
            $cleanSubject = $this->sanitizeHeaderLine($subject);
            $this->assertSafeSmtpHost((string) ($settings['smtp_host'] ?? ''));

            $mailer = $this->buildMailer($settings);
            $mailer->addAddress($cleanTo);
            $mailer->Subject = $cleanSubject;
            $mailer->isHTML(true);
            $mailer->Body = $htmlBody;
            $mailer->AltBody = $textBody;

            $mailer->send();

            return [
                'accepted' => true,
                'message_id' => $mailer->getLastMessageID() ?: null,
                'error_code' => null,
                'error_message' => null,
            ];
        } catch (Throwable $e) {
            return [
                'accepted' => false,
                'message_id' => null,
                'error_code' => 'SMTP_SEND_ERROR',
                'error_message' => $this->redactSecrets($e->getMessage()),
            ];
        }
    }

    public function testConnection(array $settings): array
    {
        try {
            $host = (string) ($settings['smtp_host'] ?? '');
            $this->assertSafeSmtpHost($host);

            $mailer = $this->buildMailer($settings);
            $connected = $mailer->smtpConnect();
            if ($connected) {
                $mailer->smtpClose();
                return ['ok' => true, 'message' => 'Kết nối và xác thực SMTP thành công.'];
            }
            return ['ok' => false, 'message' => 'Không thể thiết lập kết nối SMTP.'];
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => $this->redactSecrets($e->getMessage())];
        }
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function buildMailer(array $settings): PHPMailer
    {
        $mailer = new PHPMailer(true);
        $mailer->CharSet = PHPMailer::CHARSET_UTF8;
        $mailer->isSMTP();
        $mailer->Host = trim((string) ($settings['smtp_host'] ?? ''));
        $mailer->Port = (int) ($settings['smtp_port'] ?? 587);
        $mailer->Timeout = max(5, min(30, (int) ($settings['smtp_timeout'] ?? 15)));
        $mailer->SMTPAuth = !empty($settings['smtp_auth']);
        $mailer->Username = trim((string) ($settings['smtp_username'] ?? ''));

        $appKey = (string) $this->config->get('app.key', '');
        $encPass = (string) ($settings['smtp_password_enc'] ?? '');
        $mailer->Password = $encPass !== '' ? Crypto::decrypt($encPass, $appKey) : '';

        $enc = strtolower((string) ($settings['smtp_encryption'] ?? 'tls'));
        $mailer->SMTPSecure = match ($enc) {
            'ssl', 'smtps' => PHPMailer::ENCRYPTION_SMTPS,
            'tls', 'starttls' => PHPMailer::ENCRYPTION_STARTTLS,
            default => '',
        };

        $senderEmail = $this->sanitizeEmailHeader((string) ($settings['sender_email'] ?: $settings['smtp_username'] ?: 'no-reply@ourdays.ap.vn'));
        $senderName = $this->sanitizeHeaderLine((string) ($settings['sender_name'] ?: 'My Space'));
        $mailer->setFrom($senderEmail, $senderName);

        if (!empty($settings['reply_to_email'])) {
            $mailer->addReplyTo(
                $this->sanitizeEmailHeader((string) $settings['reply_to_email']),
                $this->sanitizeHeaderLine((string) ($settings['reply_to_name'] ?? $senderName))
            );
        }

        return $mailer;
    }

    /**
     * Chống SSRF: chặn sử dụng cấu hình SMTP để kết nối tới mạng nội bộ, loopback hoặc metadata cloud.
     */
    public function assertSafeSmtpHost(string $host): void
    {
        $clean = strtolower(trim($host));
        if ($clean === '' || str_contains($clean, "\r") || str_contains($clean, "\n")) {
            throw new RuntimeException('SMTP Host không hợp lệ.');
        }

        if (in_array($clean, ['localhost', '127.0.0.1', '::1', '0.0.0.0', '169.254.169.254'], true) || str_ends_with($clean, '.local')) {
            throw new RuntimeException('SMTP Host không được trỏ tới địa chỉ mạng nội bộ hoặc localhost.');
        }

        if (filter_var($clean, FILTER_VALIDATE_IP) !== false) {
            if (filter_var($clean, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                throw new RuntimeException('SMTP Host không được sử dụng dải IP riêng tư hoặc dành riêng.');
            }
        }
    }

    private function sanitizeEmailHeader(string $email): string
    {
        if (str_contains($email, "\r") || str_contains($email, "\n")) {
            throw new RuntimeException('Phát hiện ký tự CRLF không hợp lệ trong địa chỉ email.');
        }
        $trimmed = trim($email);
        if (filter_var($trimmed, FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Địa chỉ email không hợp lệ.');
        }
        return $trimmed;
    }

    private function sanitizeHeaderLine(string $value): string
    {
        return trim((string) preg_replace('/[\r\n]+/', ' ', $value));
    }

    private function redactSecrets(string $message): string
    {
        return mb_substr((string) preg_replace('/(PASS|AUTH|SECRET|TOKEN)\s+\S+/i', '$1 [REDACTED]', $message), 0, 480, 'UTF-8');
    }
}
