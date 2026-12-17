#!/usr/bin/env php
<?php

declare(strict_types=1);

/**
 * Công cụ CLI nội bộ gán vai trò Super Admin cho tài khoản đầu tiên trên máy chủ.
 * Tuyệt đối không cấp quyền Admin dựa trên email domain hay tham số từ frontend.
 *
 * Cách dùng: php bin/promote-admin.php <user_email> [super_admin]
 */

$rootDir = dirname(__DIR__);
require $rootDir . '/vendor/autoload.php';

use App\Core\Database;

$email = isset($argv[1]) ? strtolower(trim($argv[1])) : '';
$roleCode = isset($argv[2]) ? trim($argv[2]) : 'super_admin';

if ($email === '') {
    fwrite(STDERR, "Cách dùng: php bin/promote-admin.php <email> [role_code]\n");
    exit(1);
}

$factory = require $rootDir . '/bootstrap/app.php';
$app = $factory($rootDir);

/** @var Database $db */
$db = $app->container()->get(Database::class);

$user = $db->fetchOne('SELECT id, display_name FROM users WHERE LOWER(email) = :e AND deleted_at IS NULL LIMIT 1', ['e' => $email]);
if ($user === null) {
    fwrite(STDERR, "Không tìm thấy người dùng với email: {$email}\n");
    exit(1);
}

$role = $db->fetchOne('SELECT id, name FROM admin_roles WHERE code = :c LIMIT 1', ['c' => $roleCode]);
if ($role === null) {
    fwrite(STDERR, "Không tìm thấy vai trò quản trị: {$roleCode}\n");
    exit(1);
}

$exists = $db->fetchOne('SELECT id FROM admin_user_roles WHERE user_id = :u AND admin_role_id = :r', ['u' => (int) $user['id'], 'r' => (int) $role['id']]);
if ($exists === null) {
    $db->execute(
        'INSERT INTO admin_user_roles (user_id, admin_role_id, assigned_by, created_at) VALUES (:u, :r, NULL, :now)',
        ['u' => (int) $user['id'], 'r' => (int) $role['id'], 'now' => gmdate('Y-m-d H:i:s')]
    );
}

echo "[OK] Đã cấp vai trò {$role['name']} cho {$user['display_name']} ({$email}).\n";
