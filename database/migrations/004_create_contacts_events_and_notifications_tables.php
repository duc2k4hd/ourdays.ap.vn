<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1. Danh bạ cá nhân & Nhóm quan hệ
        $db->execute("
            CREATE TABLE contacts (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                created_by {$fkInt} NOT NULL,
                full_name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL,
                nickname VARCHAR(80) NULL,
                relationship_group VARCHAR(48) NOT NULL DEFAULT 'friend',
                phone VARCHAR(40) NULL,
                email VARCHAR(191) NULL,
                hobbies VARCHAR(255) NULL,
                notes TEXT NULL,
                linked_user_id {$fkInt} NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (linked_user_id) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_contacts_ws ON contacts (workspace_id, deleted_at, relationship_group)');
        $db->execute('CREATE INDEX idx_contacts_norm ON contacts (normalized_name)');

        // 2. Sinh nhật (Dương lịch & Âm lịch Việt Nam, cho phép không có năm sinh)
        $db->execute("
            CREATE TABLE birthdays (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                contact_id {$fkInt} NULL,
                person_name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL,
                relationship_group VARCHAR(48) NOT NULL DEFAULT 'friend',
                calendar_type VARCHAR(16) NOT NULL DEFAULT 'solar',
                birth_day TINYINT UNSIGNED NOT NULL,
                birth_month TINYINT UNSIGNED NOT NULL,
                birth_year SMALLINT UNSIGNED NULL,
                is_lunar_leap_month TINYINT(1) NOT NULL DEFAULT 0,
                leap_day_policy VARCHAR(16) NOT NULL DEFAULT 'feb_28',
                gift_ideas_text TEXT NULL,
                notes TEXT NULL,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (contact_id) REFERENCES contacts(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_birthdays_ws_md ON birthdays (workspace_id, is_active, deleted_at, birth_month, birth_day)');

        $db->execute("
            CREATE TABLE birthday_wishes_log (
                id {$pk},
                birthday_id {$fkInt} NOT NULL,
                wish_year SMALLINT UNSIGNED NOT NULL,
                note VARCHAR(500) NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (birthday_id) REFERENCES birthdays(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        // 3. Ngày kỷ niệm & Ngày quan trọng
        $db->execute("
            CREATE TABLE anniversaries (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                normalized_title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'relationship',
                start_date DATE NOT NULL,
                start_time TIME NULL,
                calendar_type VARCHAR(16) NOT NULL DEFAULT 'solar',
                count_mode VARCHAR(16) NOT NULL DEFAULT 'one_based',
                repeat_cycle VARCHAR(16) NOT NULL DEFAULT 'yearly',
                milestones_json TEXT NULL,
                description TEXT NULL,
                related_people VARCHAR(255) NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_anniversaries_ws ON anniversaries (workspace_id, deleted_at, start_date)');

        // 4. Sự kiện Lịch (hỗ trợ lặp lại bằng RRULE + ngoại lệ, không nhân bản vô hạn)
        $db->execute("
            CREATE TABLE calendar_events (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'personal',
                color VARCHAR(16) NOT NULL DEFAULT '#2563EB',
                start_date DATE NOT NULL,
                end_date DATE NULL,
                start_time TIME NULL,
                end_time TIME NULL,
                is_all_day TINYINT(1) NOT NULL DEFAULT 1,
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Ho_Chi_Minh',
                location_text VARCHAR(255) NULL,
                rrule VARCHAR(255) NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_cal_events_ws_date ON calendar_events (workspace_id, deleted_at, start_date, end_date)');

        $db->execute("
            CREATE TABLE recurrence_exceptions (
                id {$pk},
                event_id {$fkInt} NOT NULL,
                occurrence_date DATE NOT NULL,
                action VARCHAR(16) NOT NULL DEFAULT 'cancelled',
                override_json TEXT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE (event_id, occurrence_date),
                FOREIGN KEY (event_id) REFERENCES calendar_events(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 5. Hệ thống Nhắc nhở, Thông báo & Hàng đợi Job (có idempotency_key)
        $db->execute("
            CREATE TABLE reminders (
                id {$pk},
                resource_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                offset_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
                notify_time TIME NOT NULL DEFAULT '08:00:00',
                title_template VARCHAR(200) NOT NULL,
                channels_json TEXT NOT NULL,
                is_enabled TINYINT(1) NOT NULL DEFAULT 1,
                next_trigger_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_reminders_trigger ON reminders (is_enabled, next_trigger_at)');

        $db->execute("
            CREATE TABLE notifications (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                user_id {$fkInt} NOT NULL,
                category VARCHAR(32) NOT NULL DEFAULT 'reminder',
                title VARCHAR(200) NOT NULL,
                body VARCHAR(500) NULL,
                resource_id {$fkInt} NULL,
                action_url VARCHAR(255) NULL,
                is_read TINYINT(1) NOT NULL DEFAULT 0,
                read_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_notifications_user ON notifications (user_id, is_read, created_at)');

        $db->execute("
            CREATE TABLE notification_jobs (
                id {$pk},
                idempotency_key VARCHAR(128) NOT NULL UNIQUE,
                reminder_id {$fkInt} NULL,
                resource_id {$fkInt} NULL,
                user_id {$fkInt} NOT NULL,
                channel VARCHAR(24) NOT NULL DEFAULT 'in_app',
                payload_json TEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
                available_at DATETIME NOT NULL,
                locked_at DATETIME NULL,
                last_error VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_notif_jobs_queue ON notification_jobs (status, available_at)');

        $db->execute("
            CREATE TABLE failed_jobs (
                id {$pk},
                job_type VARCHAR(64) NOT NULL,
                payload_json TEXT NOT NULL,
                error_message TEXT NOT NULL,
                failed_at DATETIME NOT NULL
            ){$suffix}
        ");
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS failed_jobs');
        $db->execute('DROP TABLE IF EXISTS notification_jobs');
        $db->execute('DROP TABLE IF EXISTS notifications');
        $db->execute('DROP TABLE IF EXISTS reminders');
        $db->execute('DROP TABLE IF EXISTS recurrence_exceptions');
        $db->execute('DROP TABLE IF EXISTS calendar_events');
        $db->execute('DROP TABLE IF EXISTS anniversaries');
        $db->execute('DROP TABLE IF EXISTS birthday_wishes_log');
        $db->execute('DROP TABLE IF EXISTS birthdays');
        $db->execute('DROP TABLE IF EXISTS contacts');
    },
];
