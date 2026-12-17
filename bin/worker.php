#!/usr/bin/env php
<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

use App\Modules\Notification\NotificationScheduler;

$lockFile = $rootDir . '/storage/temp/worker.lock';
$fp = fopen($lockFile, 'c+');
if ($fp === false || !flock($fp, LOCK_EX | LOCK_NB)) {
    exit(0);
}

try {
    $factory = require $rootDir . '/bootstrap/app.php';
    $app = $factory($rootDir);

    /** @var NotificationScheduler $scheduler */
    $scheduler = $app->container()->get(NotificationScheduler::class);
    $stats = $scheduler->processPendingJobs();
    echo sprintf("[%s] Worker sent=%d cancelled=%d failed=%d.\n", gmdate('Y-m-d H:i:s'), $stats['sent'], $stats['cancelled'], $stats['failed']);
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
