<?php

declare(strict_types=1);

return [
    'trusted_proxies' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) ($_ENV['TRUSTED_PROXIES'] ?? ''))
    ))),
    'rate_limit' => [
        'api_per_min' => (int) ($_ENV['RATE_LIMIT_API_PER_MIN'] ?? 120),
        'auth_per_min' => (int) ($_ENV['RATE_LIMIT_AUTH_PER_MIN'] ?? 20),
    ],
    'cache' => [
        'driver' => (string) ($_ENV['CACHE_DRIVER'] ?? 'file'),
        'path' => dirname(__DIR__) . '/storage/cache',
    ],
];
