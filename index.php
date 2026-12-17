<?php

declare(strict_types=1);

use App\Core\Request;

$rootDir = __DIR__;

// Tự động đảm bảo quyền đọc cho static assets nếu Git Deploy trên shared hosting vừa reset về 750/640
$cssCheck = $rootDir . '/assets/css/app.css';
if (is_file($cssCheck) && ((fileperms($cssCheck) & 0o004) === 0)) {
    @chmod($rootDir . '/assets', 0755);
    $it = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($rootDir . '/assets', FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST
    );
    foreach ($it as $item) {
        @chmod($item->getPathname(), $item->isDir() ? 0755 : 0644);
    }
    foreach (['favicon.ico', 'manifest.webmanifest', 'sw.js'] as $staticFile) {
        if (is_file($rootDir . '/' . $staticFile)) {
            @chmod($rootDir . '/' . $staticFile, 0644);
        }
    }
}

// Fallback phục vụ file tĩnh /assets/* đúng MIME type nếu Nginx trên shared hosting đẩy request qua index.php
$reqPath = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/';
if (str_starts_with($reqPath, '/assets/') && !str_contains($reqPath, '..')) {
    $staticPath = $rootDir . $reqPath;
    if (is_file($staticPath)) {
        $ext = strtolower(pathinfo($staticPath, PATHINFO_EXTENSION));
        $mimeMap = [
            'css' => 'text/css; charset=UTF-8',
            'js' => 'application/javascript; charset=UTF-8',
            'avif' => 'image/avif',
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'svg' => 'image/svg+xml',
            'ico' => 'image/x-icon',
            'woff2' => 'font/woff2',
        ];
        if (isset($mimeMap[$ext])) {
            header('Content-Type: ' . $mimeMap[$ext]);
            header('Cache-Control: public, max-age=86400');
            readfile($staticPath);
            exit;
        }
    }
}

require $rootDir . '/vendor/autoload.php';

$factory = require $rootDir . '/bootstrap/app.php';
$app = $factory($rootDir);

$request = Request::capture();
$response = $app->handle($request);
$response->send();
