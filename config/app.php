<?php

declare(strict_types=1);

return [
    'name' => $_ENV['APP_NAME'] ?? 'My Space',
    'env' => $_ENV['APP_ENV'] ?? 'production',
    'debug' => filter_var($_ENV['APP_DEBUG'] ?? false, FILTER_VALIDATE_BOOLEAN),
    'url' => rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost'), '/'),
    'key' => (string) ($_ENV['APP_KEY'] ?? ''),
    'locale' => $_ENV['APP_LOCALE'] ?? 'vi',
    'timezone' => $_ENV['APP_TIMEZONE'] ?? 'Asia/Ho_Chi_Minh',
];
