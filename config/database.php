<?php

declare(strict_types=1);

$socket = trim((string) ($_ENV['DB_SOCKET'] ?? $_SERVER['DB_SOCKET'] ?? ''));
if ($socket === '') {
    $fallback = $_ENV['MYSQL_UNIX_PORT'] ?? $_SERVER['MYSQL_UNIX_PORT'] ?? getenv('MYSQL_UNIX_PORT');
    if (is_string($fallback) && trim($fallback) !== '') {
        $socket = trim($fallback);
    }
}

return [
    'driver' => $_ENV['DB_DRIVER'] ?? 'mysql',
    'host' => $_ENV['DB_HOST'] ?? '127.0.0.1',
    'port' => (int) ($_ENV['DB_PORT'] ?? 3306),
    'socket' => $socket,
    'database' => $_ENV['DB_DATABASE'] ?? 'ourdays',
    'username' => $_ENV['DB_USERNAME'] ?? 'ourdays_app',
    'password' => $_ENV['DB_PASSWORD'] ?? '',
    'charset' => $_ENV['DB_CHARSET'] ?? 'utf8mb4',
];
