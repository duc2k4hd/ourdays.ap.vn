<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        $db->execute("
            CREATE TABLE admin_roles (
                id {$pk},
                code VARCHAR(48) NOT NULL UNIQUE,
                name VARCHAR(80) NOT NULL,
                priority_level SMALLINT UNSIGNED NOT NULL,
                created_at DATETIME NOT NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE admin_role_permissions (
                admin_role_id {$fkInt} NOT NULL,
                permission_code VARCHAR(64) NOT NULL,
                PRIMARY KEY (admin_role_id, permission_code),
                FOREIGN KEY (admin_role_id) REFERENCES admin_roles(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE admin_user_roles (
                id {$pk},
                user_id {$fkInt} NOT NULL,
                admin_role_id {$fkInt} NOT NULL,
                assigned_by {$fkInt} NULL,
                created_at DATETIME NOT NULL,
                UNIQUE (user_id, admin_role_id),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (admin_role_id) REFERENCES admin_roles(id) ON DELETE RESTRICT,
                FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE system_settings (
                id {$pk},
                setting_key VARCHAR(80) NOT NULL UNIQUE,
                setting_value TEXT NULL,
                is_secret TINYINT(1) NOT NULL DEFAULT 0,
                description VARCHAR(255) NULL,
                updated_by {$fkInt} NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE feature_flags (
                id {$pk},
                flag_key VARCHAR(64) NOT NULL UNIQUE,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                description VARCHAR(255) NULL,
                updated_at DATETIME NOT NULL
            ){$suffix}
        ");

        // Seed 6 vai trò quản trị tách biệt hoàn toàn khỏi quyền Workspace
        $now = gmdate('Y-m-d H:i:s');
        $roles = [
            'super_admin' => ['Super Admin', 100, ['admin.dashboard', 'admin.users.view', 'admin.users.manage', 'admin.workspaces.view', 'admin.data.metadata', 'admin.audit.view', 'admin.security.view', 'admin.jobs.manage', 'admin.settings.manage', 'admin.roles.manage']],
            'system_admin' => ['System Admin', 80, ['admin.dashboard', 'admin.users.view', 'admin.workspaces.view', 'admin.audit.view', 'admin.jobs.manage', 'admin.settings.manage']],
            'security_admin' => ['Security Admin', 70, ['admin.dashboard', 'admin.users.view', 'admin.users.manage', 'admin.audit.view', 'admin.security.view']],
            'content_admin' => ['Content Admin', 50, ['admin.dashboard', 'admin.data.metadata']],
            'support_admin' => ['Support Admin', 40, ['admin.dashboard', 'admin.users.view', 'admin.workspaces.view']],
            'readonly_auditor' => ['Read-only Auditor', 10, ['admin.dashboard', 'admin.users.view', 'admin.workspaces.view', 'admin.audit.view', 'admin.security.view']],
        ];

        foreach ($roles as $code => [$name, $prio, $perms]) {
            $db->execute(
                'INSERT INTO admin_roles (code, name, priority_level, created_at) VALUES (:c, :n, :p, :now)',
                ['c' => $code, 'n' => $name, 'p' => $prio, 'now' => $now]
            );
            $rid = $db->lastInsertId();
            foreach ($perms as $pCode) {
                $db->execute(
                    'INSERT INTO admin_role_permissions (admin_role_id, permission_code) VALUES (:rid, :pc)',
                    ['rid' => $rid, 'pc' => $pCode]
                );
            }
        }

        // Seed cấu hình mặc định (không lưu secret thật)
        $defaultSettings = [
            ['maintenance_mode', '0', 0, 'Bật chế độ bảo trì hệ thống'],
            ['registration_enabled', '1', 0, 'Cho phép người dùng mới đăng ký qua Google'],
            ['upload_max_mb', '10', 0, 'Dung lượng tải ảnh tối đa (MB)'],
            ['trash_retention_days', '30', 0, 'Số ngày lưu giữ tài nguyên trong thùng rác'],
            ['smtp_secret_placeholder', '', 1, 'Khóa bí mật dịch vụ gửi email (không hiển thị plaintext)'],
        ];
        foreach ($defaultSettings as [$k, $v, $sec, $desc]) {
            $db->execute(
                'INSERT INTO system_settings (setting_key, setting_value, is_secret, description, updated_at) VALUES (:k, :v, :s, :d, :now)',
                ['k' => $k, 'v' => $v, 's' => $sec, 'd' => $desc, 'now' => $now]
            );
        }

        $defaultFlags = [
            ['pwa_enabled', 1, 'Kích hoạt PWA Service Worker cho static assets'],
            ['public_invitations', 1, 'Cho phép mời thành viên qua email'],
        ];
        foreach ($defaultFlags as [$fk, $en, $desc]) {
            $db->execute(
                'INSERT INTO feature_flags (flag_key, is_enabled, description, updated_at) VALUES (:k, :e, :d, :now)',
                ['k' => $fk, 'e' => $en, 'd' => $desc, 'now' => $now]
            );
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS feature_flags');
        $db->execute('DROP TABLE IF EXISTS system_settings');
        $db->execute('DROP TABLE IF EXISTS admin_user_roles');
        $db->execute('DROP TABLE IF EXISTS admin_role_permissions');
        $db->execute('DROP TABLE IF EXISTS admin_roles');
    },
];
