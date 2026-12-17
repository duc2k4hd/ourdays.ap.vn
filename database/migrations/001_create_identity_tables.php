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
            CREATE TABLE users (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                email VARCHAR(191) NULL,
                email_verified_at DATETIME NULL,
                display_name VARCHAR(120) NOT NULL,
                is_display_name_custom TINYINT(1) NOT NULL DEFAULT 0,
                google_name VARCHAR(120) NULL,
                google_avatar_url VARCHAR(500) NULL,
                avatar_media_id {$fkInt} NULL,
                locale VARCHAR(16) NOT NULL DEFAULT 'vi',
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Ho_Chi_Minh',
                theme VARCHAR(16) NOT NULL DEFAULT 'system',
                status VARCHAR(32) NOT NULL DEFAULT 'active',
                locked_reason VARCHAR(255) NULL,
                locked_at DATETIME NULL,
                permission_version INT UNSIGNED NOT NULL DEFAULT 1,
                last_login_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_users_email ON users (email)');
        $db->execute('CREATE INDEX idx_users_status ON users (status, deleted_at)');

        $db->execute("
            CREATE TABLE user_identities (
                id {$pk},
                user_id {$fkInt} NOT NULL,
                provider VARCHAR(32) NOT NULL,
                provider_subject VARCHAR(191) NOT NULL,
                provider_email VARCHAR(191) NULL,
                provider_email_verified TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                UNIQUE (provider, provider_subject),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_user_identities_user ON user_identities (user_id)');

        $db->execute("
            CREATE TABLE user_settings (
                user_id {$fkInt} PRIMARY KEY,
                dashboard_layout_json TEXT NULL,
                default_workspace_id {$fkInt} NULL,
                place_default_view VARCHAR(32) NOT NULL DEFAULT 'list',
                sidebar_collapsed TINYINT(1) NOT NULL DEFAULT 0,
                anniversary_count_mode VARCHAR(16) NOT NULL DEFAULT 'one_based',
                leap_day_birthday_policy VARCHAR(16) NOT NULL DEFAULT 'feb_28',
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE user_sessions (
                id CHAR(64) PRIMARY KEY,
                user_id {$fkInt} NULL,
                ip_address VARCHAR(45) NOT NULL,
                user_agent VARCHAR(500) NOT NULL,
                device_label VARCHAR(120) NOT NULL,
                payload_json TEXT NOT NULL,
                is_admin_session TINYINT(1) NOT NULL DEFAULT 0,
                mfa_verified_at DATETIME NULL,
                last_activity_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                revoked_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_user_sessions_user ON user_sessions (user_id, revoked_at)');
        $db->execute('CREATE INDEX idx_user_sessions_expires ON user_sessions (expires_at)');

        $db->execute("
            CREATE TABLE login_history (
                id {$pk},
                user_id {$fkInt} NULL,
                provider VARCHAR(32) NOT NULL,
                ip_address VARCHAR(45) NOT NULL,
                user_agent VARCHAR(500) NOT NULL,
                status VARCHAR(24) NOT NULL,
                failure_reason VARCHAR(120) NULL,
                request_id VARCHAR(64) NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_login_history_user ON login_history (user_id, created_at)');
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS login_history');
        $db->execute('DROP TABLE IF EXISTS user_sessions');
        $db->execute('DROP TABLE IF EXISTS user_settings');
        $db->execute('DROP TABLE IF EXISTS user_identities');
        $db->execute('DROP TABLE IF EXISTS users');
    },
];
