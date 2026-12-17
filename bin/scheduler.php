#!/usr/bin/env php
<?php

declare(strict_types=1);

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

use App\Modules\Notification\NotificationScheduler;

// Khóa chống chạy đồng thời (flock)
$lockFile = $rootDir . '/storage/temp/scheduler.lock';
$fp = fopen($lockFile, 'c+');
if ($fp === false || !flock($fp, LOCK_EX | LOCK_NB)) {
    exit(0);
}

try {
    $factory = require $rootDir . '/bootstrap/app.php';
    $app = $factory($rootDir);

    /** @var NotificationScheduler $scheduler */
    $scheduler = $app->container()->get(NotificationScheduler::class);
    $queued = $scheduler->enqueueDueReminders();
    echo sprintf("[%s] Scheduler queued %d reminder jobs.\n", gmdate('Y-m-d H:i:s'), $queued);
} finally {
    flock($fp, LOCK_UN);
    fclose($fp);
}
