<?php

declare(strict_types=1);

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Làm sạch HTML từ trình soạn thảo Rich Text (WYSIWYG) bằng allowlist DOMDocument:
 * - Chặn tuyệt đối <script>, <iframe>, <object>, <svg>, mọi thuộc tính on* và javascript: URL.
 * - Cho phép định dạng văn bản chuyên nghiệp (H1-H4, B/I/U/S, danh sách, trích dẫn, bảng, link, ảnh nội bộ /media/...).
 * - Tương thích ngược với ghi chú Markdown cũ (nếu nội dung không chứa thẻ HTML thì tự chuyển qua SafeMarkdown).
 */
final class SafeRichHtml
{
    private const ALLOWED_TAGS = [
        'p', 'br', 'div', 'span',
        'strong', 'b', 'em', 'i', 'u', 's', 'strike', 'mark',
        'h1', 'h2', 'h3', 'h4',
        'ul', 'ol', 'li', 'blockquote', 'pre', 'code', 'hr',
        'a', 'img', 'table', 'thead', 'tbody', 'tr', 'th', 'td',
        'input',
    ];

    public static function sanitize(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Tương thích ngược: nếu ghi chú cũ là Markdown thuần (không chứa thẻ HTML)
        if (preg_match('/<(p|div|h[1-4]|ul|ol|li|strong|b|em|i|u|img|blockquote|br|span)\b/i', $trimmed) !== 1) {
            return SafeMarkdown::toHtml($trimmed);
        }

        $prev = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__root__">' . $trimmed . '</div></body></html>';
        $dom->loadHTML('<?xml encoding="UTF-8">' . $wrapped, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $dom->getElementById('__root__');
        if ($root === null) {
            return htmlspecialchars($trimmed, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        self::sanitizeNode($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                // Xóa hẳn thẻ nguy hiểm cùng nội dung bên trong
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'form', 'meta', 'link'], true)) {
                    $node->removeChild($child);
                    continue;
                }
                // Unwrap thẻ không nằm trong allowlist nhưng giữ text bên trong
                self::sanitizeNode($child);
                while ($child->firstChild !== null) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }

            // Chỉ cho phép <input type="checkbox" disabled> cho checklist
            if ($tag === 'input') {
                $type = strtolower($child->getAttribute('type'));
                if ($type !== 'checkbox') {
                    $node->removeChild($child);
                    continue;
                }
            }

            self::sanitizeAttributes($child, $tag);
            self::sanitizeNode($child);
        }
    }

    private static function sanitizeAttributes(DOMElement $el, string $tag): void
    {
        $toRemove = [];
        foreach ($el->attributes as $attr) {
            $name = strtolower($attr->name);
            $val = trim($attr->value);

            if (str_starts_with($name, 'on')) {
                $toRemove[] = $attr->name;
                continue;
            }

            if ($tag === 'a' && $name === 'href') {
                if (!self::isSafeUrl($val)) {
                    $toRemove[] = $attr->name;
                } else {
                    $el->setAttribute('target', '_blank');
                    $el->setAttribute('rel', 'noopener noreferrer');
                }
                continue;
            }

            if ($tag === 'img' && $name === 'src') {
                if (!self::isSafeImageSrc($val)) {
                    $toRemove[] = $attr->name;
                }
                continue;
            }

            if ($tag === 'img' && in_array($name, ['alt', 'title', 'loading'], true)) {
                continue;
            }

            if ($tag === 'input' && in_array($name, ['type', 'checked', 'disabled'], true)) {
                continue;
            }

            if ($name === 'class') {
                $safeClasses = array_filter(
                    preg_split('/\s+/', $val) ?: [],
                    static fn (string $c): bool => in_array($c, ['note-inline-img', 'note-checklist'], true)
                );
                if ($safeClasses === []) {
                    $toRemove[] = $attr->name;
                } else {
                    $el->setAttribute('class', implode(' ', $safeClasses));
                }
                continue;
            }

            if ($name === 'style') {
                $safeStyle = self::sanitizeInlineStyle($val);
                if ($safeStyle === '') {
                    $toRemove[] = $attr->name;
                } else {
                    $el->setAttribute('style', $safeStyle);
                }
                continue;
            }

            $toRemove[] = $attr->name;
        }

        foreach ($toRemove as $attrName) {
            $el->removeAttribute($attrName);
        }

        if ($tag === 'img' && !$el->hasAttribute('src')) {
            $el->parentNode?->removeChild($el);
        }
    }

    private static function isSafeUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) {
            return true;
        }
        return preg_match('#^https?://#i', $url) === 1;
    }

    private static function isSafeImageSrc(string $src): bool
    {
        if (preg_match('#^/media/[0-9A-HJKMNP-TV-Z]{26}(\?size=thumb)?$#', $src) === 1) {
            return true;
        }
        return preg_match('#^https://#i', $src) === 1;
    }

    private static function sanitizeInlineStyle(string $style): string
    {
        $allowedProps = ['text-align', 'color', 'background-color'];
        $out = [];
        foreach (explode(';', $style) as $decl) {
            $parts = explode(':', $decl, 2);
            if (count($parts) !== 2) {
                continue;
            }
            $prop = strtolower(trim($parts[0]));
            $val = trim($parts[1]);
            if (!in_array($prop, $allowedProps, true)) {
                continue;
            }
            if (preg_match('/url\s*\(|expression\s*\(|javascript:/i', $val) === 1) {
                continue;
            }
            if ($prop === 'text-align' && in_array(strtolower($val), ['left', 'center', 'right', 'justify'], true)) {
                $out[] = "text-align:{$val}";
            } elseif (preg_match('/^(#[0-9a-fA-F]{3,6}|rgb\(\s*\d{1,3}\s*,\s*\d{1,3}\s*,\s*\d{1,3}\s*\)|[a-zA-Z]+)$/', $val) === 1) {
                $out[] = "{$prop}:{$val}";
            }
        }
        return implode(';', $out);
    }
}
