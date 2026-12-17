#!/usr/bin/env php
<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Core\Config;
use App\Core\Database;
use App\Core\Migrator;
use Dotenv\Dotenv;

$root = dirname(__DIR__);
if (is_file($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$config = Config::loadFromDirectory($root . '/config');
$db = new Database((array) $config->get('database', []));
$migrator = new Migrator($db, $root . '/database/migrations');

$command = $argv[1] ?? 'up';

match ($command) {
    'up' => (static function () use ($migrator): void {
        $ran = $migrator->up();
        if ($ran === []) {
            echo "Không có migration mới nào cần chạy.\n";
            return;
        }
        foreach ($ran as $name) {
            echo "[OK] Đã chạy migration: {$name}\n";
        }
    })(),
    'rollback' => (static function () use ($migrator): void {
        $rolled = $migrator->rollback();
        if ($rolled === []) {
            echo "Không có batch nào để rollback.\n";
            return;
        }
        foreach ($rolled as $name) {
            echo "[ROLLBACK] Đã hoàn tác: {$name}\n";
        }
    })(),
    default => (static function () use ($command): void {
        fwrite(STDERR, "Lệnh không hợp lệ: {$command}. Dùng 'up' hoặc 'rollback'.\n");
        exit(1);
    })(),
};
