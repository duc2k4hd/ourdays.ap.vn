<?php

declare(strict_types=1);

use App\Core\Request;

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

$factory = require $rootDir . '/bootstrap/app.php';
$app = $factory($rootDir);

$request = Request::capture();
$response = $app->handle($request);
$response->send();
