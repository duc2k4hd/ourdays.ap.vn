<?php

declare(strict_types=1);

namespace App\Contracts;

interface CacheInterface
{
    public function get(string $key, mixed $default = null): mixed;

    public function set(string $key, mixed $value, int $ttlSeconds = 300): bool;

    public function delete(string $key): bool;

    /**
     * Tăng bộ đếm nguyên tử phục vụ rate limiting.
     */
    public function increment(string $key, int $ttlSeconds): int;
}
