<?php

declare(strict_types=1);

namespace App\Core;

use App\Contracts\CacheInterface;

/**
 * Cache dự phòng trên tệp cục bộ với khóa flock() cho thao tác tăng bộ đếm nguyên tử.
 */
final class FileCache implements CacheInterface
{
    public function __construct(private readonly string $directory)
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0750, true);
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $file = $this->path($key);
        if (!is_file($file)) {
            return $default;
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            return $default;
        }
        $payload = json_decode($raw, true);
        if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
            @unlink($file);
            return $default;
        }
        return $payload['val'] ?? $default;
    }

    public function set(string $key, mixed $value, int $ttlSeconds = 300): bool
    {
        $file = $this->path($key);
        $data = json_encode(['exp' => time() + $ttlSeconds, 'val' => $value], JSON_UNESCAPED_UNICODE);
        return @file_put_contents($file, (string) $data, LOCK_EX) !== false;
    }

    public function delete(string $key): bool
    {
        $file = $this->path($key);
        return is_file($file) ? @unlink($file) : true;
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $file = $this->path($key);
        $fp = @fopen($file, 'c+');
        if ($fp === false) {
            return 1;
        }

        try {
            flock($fp, LOCK_EX);
            $content = stream_get_contents($fp);
            $now = time();
            $payload = is_string($content) && $content !== '' ? json_decode($content, true) : null;

            if (!is_array($payload) || ($payload['exp'] ?? 0) <= $now) {
                $count = 1;
                $exp = $now + $ttlSeconds;
            } else {
                $count = ((int) ($payload['val'] ?? 0)) + 1;
                $exp = (int) $payload['exp'];
            }

            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, (string) json_encode(['exp' => $exp, 'val' => $count]));
            fflush($fp);
            return $count;
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    private function path(string $key): string
    {
        return rtrim($this->directory, '/\\') . '/' . hash('sha256', $key) . '.cache';
    }
}
