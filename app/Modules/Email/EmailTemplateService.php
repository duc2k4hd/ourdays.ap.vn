<?php

declare(strict_types=1);

namespace App\Modules\Email;

use App\Core\Config;
use App\Core\Database;
use RuntimeException;

/**
 * Hệ thống mẫu email an toàn:
 * - Chỉ thay thế biến nằm trong allowlist của từng template
 * - Escape ngữ cảnh HTML/URL chống Template Injection & XSS
 * - Không bao giờ dùng eval() hay thực thi PHP
 * - Luôn có bản Plain Text fallback và footer lý do nhận + quản lý thông báo
 */
final class EmailTemplateService
{
    public function __construct(
        private readonly Database $db,
        private readonly Config $config
    ) {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listAll(): array
    {
        return $this->db->fetchAll('SELECT * FROM email_templates ORDER BY category ASC, template_key ASC');
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findByKey(string $templateKey): ?array
    {
        return $this->db->fetchOne('SELECT * FROM email_templates WHERE template_key = :k LIMIT 1', ['k' => $templateKey]);
    }

    /**
     * @param array<string, mixed> $variables
     * @return array{subject: string, html: string, text: string}
     */
    public function render(string $templateKey, array $variables): array
    {
        $tpl = $this->findByKey($templateKey);
        if ($tpl === null || empty($tpl['is_active'])) {
            throw new RuntimeException("Mẫu email không tồn tại hoặc đang tắt: {$templateKey}");
        }

        $allowed = json_decode((string) $tpl['allowed_variables_json'], true);
        $allowedList = is_array($allowed) ? $allowed : [];

        $appName = (string) $this->config->get('app.name', 'My Space');
        $appUrl = rtrim((string) $this->config->get('app.url', 'https://ourdays.ap.vn'), '/');

        $merged = array_merge([
            'app.name' => $appName,
            'app.url' => $appUrl,
            'preferences.url' => $appUrl . '/settings/notifications',
        ], $variables);

        $subject = $this->interpolate((string) $tpl['subject'], $merged, $allowedList, false);
        $subject = trim((string) preg_replace('/[\r\n]+/', ' ', $subject));

        $bodyHtml = $this->interpolate((string) $tpl['html_body'], $merged, $allowedList, true);
        // Chặn script/iframe/event handler nếu template bị sửa nhầm
        $bodyHtml = $this->stripDangerousHtml($bodyHtml);

        $bodyText = $this->interpolate((string) $tpl['text_body'], $merged, $allowedList, false);

        $wrappedHtml = $this->wrapMinimalEmailLayout(
            $appName,
            $appUrl,
            $subject,
            $bodyHtml,
            (string) ($merged['preferences.url'] ?? ($appUrl . '/settings/notifications'))
        );

        $wrappedText = $bodyText . "\n\n---\n{$appName} ({$appUrl})\nQuản lý thông báo: {$merged['preferences.url']}\n";

        return [
            'subject' => $subject,
            'html' => $wrappedHtml,
            'text' => $wrappedText,
        ];
    }

    public function updateTemplate(int $adminUserId, string $templateKey, string $subject, string $htmlBody, string $textBody): void
    {
        $tpl = $this->findByKey($templateKey);
        if ($tpl === null) {
            throw new RuntimeException('Không tìm thấy mẫu email.');
        }

        $safeHtml = $this->stripDangerousHtml($htmlBody);
        $newVer = ((int) $tpl['version']) + 1;
        $now = gmdate('Y-m-d H:i:s');

        $this->db->transaction(function (Database $db) use ($tpl, $subject, $safeHtml, $textBody, $newVer, $adminUserId, $now): void {
            $db->execute(
                'INSERT INTO email_template_versions (template_id, version_number, subject, html_body, text_body, edited_by, created_at)
                 VALUES (:tid, :v, :s, :h, :t, :by, :now)',
                [
                    'tid' => (int) $tpl['id'],
                    'v' => (int) $tpl['version'],
                    's' => (string) $tpl['subject'],
                    'h' => (string) $tpl['html_body'],
                    't' => (string) $tpl['text_body'],
                    'by' => $adminUserId,
                    'now' => $now,
                ]
            );
            $db->execute(
                'UPDATE email_templates SET subject = :s, html_body = :h, text_body = :t, version = :v, updated_at = :now WHERE id = :id',
                ['s' => trim($subject), 'h' => $safeHtml, 't' => $textBody, 'v' => $newVer, 'now' => $now, 'id' => (int) $tpl['id']]
            );
        });
    }

    /**
     * @param array<string, mixed> $vars
     * @param list<string> $allowlist
     */
    private function interpolate(string $template, array $vars, array $allowlist, bool $escapeHtml): string
    {
        return (string) preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.]+)\s*\}\}/', static function (array $m) use ($vars, $allowlist, $escapeHtml): string {
            $key = $m[1];
            if (!in_array($key, $allowlist, true)) {
                return '';
            }
            $val = (string) ($vars[$key] ?? '');
            if (str_ends_with($key, '.url')) {
                $scheme = strtolower((string) parse_url(trim($val), PHP_URL_SCHEME));
                if (!in_array($scheme, ['http', 'https'], true)) {
                    $val = '#';
                }
            }
            return $escapeHtml ? htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') : $val;
        }, $template);
    }

    private function stripDangerousHtml(string $html): string
    {
        $clean = (string) preg_replace('#<(script|iframe|object|embed|form)[^>]*>.*?</\1>#is', '', $html);
        $clean = (string) preg_replace('/\son[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        return (string) preg_replace('/javascript\s*:/i', '', $clean);
    }

    private function wrapMinimalEmailLayout(string $appName, string $appUrl, string $subject, string $bodyHtml, string $prefsUrl): string
    {
        $eApp = htmlspecialchars($appName, ENT_QUOTES, 'UTF-8');
        $eSubj = htmlspecialchars($subject, ENT_QUOTES, 'UTF-8');
        $eUrl = htmlspecialchars($appUrl, ENT_QUOTES, 'UTF-8');
        $ePrefs = htmlspecialchars($prefsUrl, ENT_QUOTES, 'UTF-8');

        return <<<HTML
<!DOCTYPE html>
<html lang="vi">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"><title>{$eSubj}</title></head>
<body style="margin:0;padding:24px;background:#F8F9FA;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,sans-serif;color:#111827;font-size:15px;line-height:1.6;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:580px;margin:0 auto;background:#FFFFFF;border:1px solid #E5E7EB;border-radius:8px;">
  <tr><td style="padding:20px 24px;border-bottom:1px solid #E5E7EB;font-weight:700;font-size:16px;color:#2563EB;">{$eApp}</td></tr>
  <tr><td style="padding:24px;">{$bodyHtml}</td></tr>
  <tr><td style="padding:16px 24px;border-top:1px solid #E5E7EB;font-size:12px;color:#6B7280;">
    Bạn nhận email này từ {$eApp} theo cấu hình nhắc nhở của bạn.<br>
    <a href="{$ePrefs}" style="color:#2563EB;">Quản lý thông báo</a> · <a href="{$eUrl}" style="color:#6B7280;">Mở ứng dụng</a>
  </td></tr>
</table>
</body>
</html>
HTML;
    }
}
