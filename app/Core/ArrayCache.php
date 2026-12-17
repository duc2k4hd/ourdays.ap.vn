<?php

declare(strict_types=1);

namespace App\Core;

use App\Contracts\CacheInterface;

final class ArrayCache implements CacheInterface
{
    /** @var array<string, array{exp: int, val: mixed}> */
    private array $store = [];

    public function get(string $key, mixed $default = null): mixed
    {
        if (!isset($this->store[$key])) {
            return $default;
        }
        if ($this->store[$key]['exp'] < time()) {
            unset($this->store[$key]);
            return $default;
        }
        return $this->store[$key]['val'];
    }

    public function set(string $key, mixed $value, int $ttlSeconds = 300): bool
    {
        $this->store[$key] = ['exp' => time() + $ttlSeconds, 'val' => $value];
        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->store[$key]);
        return true;
    }

    public function increment(string $key, int $ttlSeconds): int
    {
        $now = time();
        if (!isset($this->store[$key]) || $this->store[$key]['exp'] <= $now) {
            $this->store[$key] = ['exp' => $now + $ttlSeconds, 'val' => 1];
            return 1;
        }
        $this->store[$key]['val'] = ((int) $this->store[$key]['val']) + 1;
        return (int) $this->store[$key]['val'];
    }
}
