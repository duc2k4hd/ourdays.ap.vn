<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Trình render Markdown an toàn chống XSS 100%:
 * Escape toàn bộ HTML thô trước khi áp dụng cú pháp Markdown cơ bản,
 * chỉ cho phép đường dẫn http:// và https://.
 */
final class SafeMarkdown
{
    public static function toHtml(string $markdown): string
    {
        $escaped = htmlspecialchars($markdown, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $lines = preg_split("/\r\n|\n|\r/", $escaped) ?: [];
        $out = [];
        $inList = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                if ($inList) {
                    $out[] = '</ul>';
                    $inList = false;
                }
                continue;
            }

            // Checklist Markdown: - [x] hoặc - [ ]
            if (preg_match('/^- \[(x|X| )\] (.+)$/', $trimmed, $m) === 1) {
                if (!$inList) {
                    $out[] = '<ul class="md-list">';
                    $inList = true;
                }
                $checked = strtolower($m[1]) === 'x' ? '☑' : '☐';
                $out[] = '<li>' . $checked . ' ' . self::inline($m[2]) . '</li>';
                continue;
            }

            // Bullet list: - item hoặc * item
            if (preg_match('/^[-*] (.+)$/', $trimmed, $m) === 1) {
                if (!$inList) {
                    $out[] = '<ul class="md-list">';
                    $inList = true;
                }
                $out[] = '<li>' . self::inline($m[1]) . '</li>';
                continue;
            }

            if ($inList) {
                $out[] = '</ul>';
                $inList = false;
            }

            // Headings (#, ##, ###)
            if (preg_match('/^(#{1,3}) (.+)$/', $trimmed, $m) === 1) {
                $level = min(4, strlen($m[1]) + 1);
                $out[] = "<h{$level}>" . self::inline($m[2]) . "</h{$level}>";
                continue;
            }

            $out[] = '<p>' . self::inline($trimmed) . '</p>';
        }

        if ($inList) {
            $out[] = '</ul>';
        }

        return implode("\n", $out);
    }

    private static function inline(string $text): string
    {
        // Inline code
        $text = (string) preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        // Bold
        $text = (string) preg_replace('/\*\*([^\*]+)\*\*/', '<strong>$1</strong>', $text);
        // Italic
        $text = (string) preg_replace('/\*([^\*]+)\*/', '<em>$1</em>', $text);
        // Links — chỉ chấp nhận http:// hoặc https://
        $text = (string) preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', static function (array $m): string {
            $label = $m[1];
            $url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
            $scheme = strtolower((string) parse_url(trim($url), PHP_URL_SCHEME));
            if (!in_array($scheme, ['http', 'https'], true)) {
                return $label;
            }
            $safeUrl = htmlspecialchars(trim($url), ENT_QUOTES | ENT_HTML5, 'UTF-8');
            return '<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
        }, $text);

        return $text;
    }
}
