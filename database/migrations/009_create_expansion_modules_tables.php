<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1. Quick Capture Inbox
        $db->execute("
            CREATE TABLE inbox_items (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                content VARCHAR(500) NOT NULL,
                item_kind VARCHAR(32) NOT NULL DEFAULT 'note',
                url VARCHAR(500) NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'open',
                converted_to_type VARCHAR(32) NULL,
                converted_to_id CHAR(26) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_inbox_user ON inbox_items (user_id, status, id)');

        // 2. Habits & Entries (nhẹ nhàng, không phạt chuỗi)
        $db->execute("
            CREATE TABLE habits (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(150) NOT NULL,
                frequency VARCHAR(24) NOT NULL DEFAULT 'daily',
                notes VARCHAR(500) NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE habit_entries (
                id {$pk},
                habit_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                entry_date DATE NOT NULL,
                note VARCHAR(255) NULL,
                created_at DATETIME NOT NULL,
                UNIQUE (habit_id, user_id, entry_date),
                FOREIGN KEY (habit_id) REFERENCES habits(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 3. Personal & Shared Goals
        $db->execute("
            CREATE TABLE goals (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                horizon VARCHAR(24) NOT NULL DEFAULT 'yearly',
                target_date DATE NULL,
                progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(24) NOT NULL DEFAULT 'in_progress',
                notes TEXT NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 4. Life Milestones
        $db->execute("
            CREATE TABLE milestones (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'personal',
                milestone_date DATE NOT NULL,
                notes TEXT NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 5. Important Dates (gia hạn, bảo dưỡng, lịch hẹn — không lưu số giấy tờ nhạy cảm)
        $db->execute("
            CREATE TABLE important_dates (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'renewal',
                event_date DATE NOT NULL,
                repeat_yearly TINYINT(1) NOT NULL DEFAULT 0,
                notes VARCHAR(500) NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 6. Saved Links (chỉ lưu URL http/https, không tự động fetch chống SSRF)
        $db->execute("
            CREATE TABLE saved_links (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                url VARCHAR(500) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'reference',
                notes VARCHAR(500) NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 7. Ideas (ý tưởng đi chơi, sự kiện, du lịch)
        $db->execute("
            CREATE TABLE ideas (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'outing',
                notes TEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'open',
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 8. User Module Preferences (/settings/modules)
        $db->execute("
            CREATE TABLE user_module_preferences (
                user_id {$fkInt} PRIMARY KEY,
                enabled_modules_json TEXT NOT NULL,
                default_home_route VARCHAR(64) NOT NULL DEFAULT '/dashboard',
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS user_module_preferences');
        $db->execute('DROP TABLE IF EXISTS ideas');
        $db->execute('DROP TABLE IF EXISTS saved_links');
        $db->execute('DROP TABLE IF EXISTS important_dates');
        $db->execute('DROP TABLE IF EXISTS milestones');
        $db->execute('DROP TABLE IF EXISTS goals');
        $db->execute('DROP TABLE IF EXISTS habit_entries');
        $db->execute('DROP TABLE IF EXISTS habits');
        $db->execute('DROP TABLE IF EXISTS inbox_items');
    },
];
