<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Template engine tối giản với bộ helper escape theo ngữ cảnh chống XSS.
 */
final class View
{
    private string $viewsPath;
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(string $viewsPath)
    {
        $this->viewsPath = rtrim($viewsPath, '/\\');
    }

    public function share(string $key, mixed $value): void
    {
        $this->shared[$key] = $value;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], ?string $layout = null): string
    {
        $content = $this->renderFile($template, array_merge($this->shared, $data));

        if ($layout === null) {
            return $content;
        }

        return $this->renderFile($layout, array_merge($this->shared, $data, [
            'content' => $content,
        ]));
    }

    /**
     * Escape văn bản HTML.
     */
    public function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Escape thuộc tính HTML.
     */
    public function ea(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * Kiểm tra scheme URL an toàn trước khi đưa vào href/src.
     */
    public function eu(?string $url): string
    {
        if ($url === null || trim($url) === '') {
            return '#';
        }
        $trimmed = trim($url);
        if (str_starts_with($trimmed, '/') && !str_starts_with($trimmed, '//')) {
            return $this->ea($trimmed);
        }
        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        if (in_array($scheme, ['http', 'https', 'mailto'], true)) {
            return $this->ea($trimmed);
        }
        return '#';
    }

    /**
     * Trả về URL tài nguyên tĩnh kèm cache-busting theo thời gian sửa đổi file (filemtime).
     */
    public function asset(string $path): string
    {
        $clean = '/' . ltrim($path, '/');
        $root = dirname($this->viewsPath, 2);
        $publicRoot = is_dir($root . '/assets') ? $root : $root . '/public';
        $fullPath = $publicRoot . $clean;
        $version = is_file($fullPath) ? (string) filemtime($fullPath) : '1';
        return $this->ea($clean . '?v=' . $version);
    }

    /**
     * Mã hóa JSON an toàn để nhúng vào script/data attribute.
     */
    public function ej(mixed $value): string
    {
        return (string) json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $template, array $data): string
    {
        $safeTemplate = str_replace(['..', '\\'], ['', '/'], trim($template, '/'));
        $file = $this->viewsPath . '/' . $safeTemplate . '.php';
        if (!is_file($file)) {
            throw new RuntimeException("Không tìm thấy template: {$safeTemplate}");
        }

        $view = $this;
        extract($data, EXTR_SKIP);

        ob_start();
        try {
            require $file;
            return (string) ob_get_clean();
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
    }
}
