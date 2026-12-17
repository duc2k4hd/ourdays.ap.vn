<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $now = gmdate('Y-m-d H:i:s');

        // 1. Cấu hình Email Trung tâm (SMTP credentials mã hóa bằng AES-256-GCM)
        $db->execute("
            CREATE TABLE email_settings (
                id {$pk},
                is_enabled TINYINT(1) NOT NULL DEFAULT 0,
                default_provider VARCHAR(32) NOT NULL DEFAULT 'smtp',
                fallback_provider VARCHAR(32) NULL,
                smtp_host VARCHAR(191) NOT NULL DEFAULT '',
                smtp_port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
                smtp_username VARCHAR(191) NOT NULL DEFAULT '',
                smtp_password_enc TEXT NULL,
                smtp_encryption VARCHAR(16) NOT NULL DEFAULT 'tls',
                smtp_auth TINYINT(1) NOT NULL DEFAULT 1,
                smtp_timeout TINYINT UNSIGNED NOT NULL DEFAULT 15,
                sender_name VARCHAR(120) NOT NULL DEFAULT 'My Space',
                sender_email VARCHAR(191) NOT NULL DEFAULT '',
                reply_to_name VARCHAR(120) NULL,
                reply_to_email VARCHAR(191) NULL,
                default_notification_email VARCHAR(191) NOT NULL DEFAULT '',
                system_alert_email VARCHAR(191) NOT NULL DEFAULT '',
                security_alert_email VARCHAR(191) NOT NULL DEFAULT '',
                rate_limit_per_min INT UNSIGNED NOT NULL DEFAULT 30,
                rate_limit_per_hour INT UNSIGNED NOT NULL DEFAULT 300,
                rate_limit_per_day INT UNSIGNED NOT NULL DEFAULT 2000,
                max_retries TINYINT UNSIGNED NOT NULL DEFAULT 3,
                retry_backoff_seconds INT UNSIGNED NOT NULL DEFAULT 60,
                queue_paused TINYINT(1) NOT NULL DEFAULT 0,
                last_test_status VARCHAR(32) NULL,
                last_test_message VARCHAR(255) NULL,
                last_success_at DATETIME NULL,
                updated_by {$fkInt} NULL,
                updated_at DATETIME NOT NULL
            ){$suffix}
        ");

        // Khởi tạo bản ghi cấu hình mặc định với email nhận thông báo quản trị ban đầu theo yêu cầu
        $db->execute(
            'INSERT INTO email_settings (
                is_enabled, default_provider, smtp_host, smtp_port, smtp_encryption, smtp_auth,
                sender_name, default_notification_email, system_alert_email, security_alert_email, updated_at
             ) VALUES (0, :prov, :host, 587, :enc, 1, :sname, :def_email, :sys_email, :sec_email, :now)',
            [
                'prov' => 'smtp',
                'host' => '',
                'enc' => 'tls',
                'sname' => 'My Space',
                'def_email' => 'nguyenminhduc552004@gmail.com',
                'sys_email' => 'nguyenminhduc552004@gmail.com',
                'sec_email' => 'nguyenminhduc552004@gmail.com',
                'now' => $now,
            ]
        );

        // 2. Email Templates & Versions (allowlist biến, không eval)
        $db->execute("
            CREATE TABLE email_templates (
                id {$pk},
                template_key VARCHAR(80) NOT NULL UNIQUE,
                name VARCHAR(120) NOT NULL,
                description VARCHAR(255) NULL,
                category VARCHAR(32) NOT NULL DEFAULT 'reminder',
                subject VARCHAR(200) NOT NULL,
                preheader VARCHAR(200) NULL,
                html_body TEXT NOT NULL,
                text_body TEXT NOT NULL,
                allowed_variables_json TEXT NOT NULL,
                language VARCHAR(16) NOT NULL DEFAULT 'vi',
                version INT UNSIGNED NOT NULL DEFAULT 1,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE email_template_versions (
                id {$pk},
                template_id {$fkInt} NOT NULL,
                version_number INT UNSIGNED NOT NULL,
                subject VARCHAR(200) NOT NULL,
                html_body TEXT NOT NULL,
                text_body TEXT NOT NULL,
                edited_by {$fkInt} NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (template_id) REFERENCES email_templates(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 3. Email Queue & Delivery Tracking
        $db->execute("
            CREATE TABLE email_jobs (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                idempotency_key VARCHAR(128) NOT NULL UNIQUE,
                event_id VARCHAR(64) NULL,
                automation_rule_id {$fkInt} NULL,
                module VARCHAR(32) NOT NULL DEFAULT 'system',
                category VARCHAR(32) NOT NULL DEFAULT 'reminder',
                recipient_user_id {$fkInt} NULL,
                recipient_email VARCHAR(191) NOT NULL,
                template_key VARCHAR(80) NOT NULL,
                resource_id {$fkInt} NULL,
                subject VARCHAR(200) NOT NULL,
                variables_json TEXT NOT NULL,
                priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
                max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 3,
                scheduled_at DATETIME NOT NULL,
                next_retry_at DATETIME NULL,
                locked_at DATETIME NULL,
                processed_at DATETIME NULL,
                provider VARCHAR(32) NULL,
                provider_message_id VARCHAR(191) NULL,
                error_code VARCHAR(64) NULL,
                error_message VARCHAR(500) NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_email_jobs_queue ON email_jobs (status, scheduled_at, priority)');
        $db->execute('CREATE INDEX idx_email_jobs_user ON email_jobs (recipient_user_id, created_at)');

        // 4. Suppression List (bounce, complaint, unsubscribe)
        $db->execute("
            CREATE TABLE email_suppressions (
                id {$pk},
                email VARCHAR(191) NOT NULL UNIQUE,
                reason VARCHAR(32) NOT NULL,
                notes VARCHAR(255) NULL,
                created_at DATETIME NOT NULL
            ){$suffix}
        ");

        // 5. Email Preferences & Digest Preferences của từng người dùng
        $db->execute("
            CREATE TABLE email_preferences (
                user_id {$fkInt} PRIMARY KEY,
                email_enabled TINYINT(1) NOT NULL DEFAULT 1,
                notification_email VARCHAR(191) NULL,
                notification_email_verified_at DATETIME NULL,
                categories_json TEXT NOT NULL,
                daily_digest_enabled TINYINT(1) NOT NULL DEFAULT 1,
                daily_digest_time CHAR(5) NOT NULL DEFAULT '07:00',
                daily_digest_always TINYINT(1) NOT NULL DEFAULT 0,
                weekly_digest_enabled TINYINT(1) NOT NULL DEFAULT 1,
                weekend_planner_enabled TINYINT(1) NOT NULL DEFAULT 1,
                monthly_digest_enabled TINYINT(1) NOT NULL DEFAULT 0,
                quiet_hours_start CHAR(5) NULL,
                quiet_hours_end CHAR(5) NULL,
                paused_until DATETIME NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 6. Token giới hạn mục đích cho verify email & unsubscribe (không dùng đăng nhập)
        $db->execute("
            CREATE TABLE email_action_tokens (
                id {$pk},
                user_id {$fkInt} NOT NULL,
                purpose VARCHAR(32) NOT NULL,
                target_email VARCHAR(191) NOT NULL,
                category VARCHAR(32) NULL,
                token_hash CHAR(64) NOT NULL UNIQUE,
                expires_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 7. Transactional Outbox & Automation Rules
        $db->execute("
            CREATE TABLE outbox_messages (
                id {$pk},
                event_id CHAR(26) NOT NULL UNIQUE,
                event_type VARCHAR(80) NOT NULL,
                module VARCHAR(32) NOT NULL,
                workspace_id {$fkInt} NULL,
                resource_id {$fkInt} NULL,
                actor_id {$fkInt} NULL,
                payload_json TEXT NOT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'pending',
                processed_at DATETIME NULL,
                created_at DATETIME NOT NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_outbox_pending ON outbox_messages (status, id)');

        $db->execute("
            CREATE TABLE automation_rules (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NULL,
                owner_id {$fkInt} NOT NULL,
                name VARCHAR(150) NOT NULL,
                description VARCHAR(500) NULL,
                module VARCHAR(32) NOT NULL,
                event_type VARCHAR(80) NOT NULL,
                conditions_json TEXT NULL,
                action_type VARCHAR(32) NOT NULL DEFAULT 'send_email',
                template_key VARCHAR(80) NOT NULL,
                channel VARCHAR(24) NOT NULL DEFAULT 'email',
                cooldown_minutes INT UNSIGNED NOT NULL DEFAULT 0,
                is_active TINYINT(1) NOT NULL DEFAULT 1,
                last_executed_at DATETIME NULL,
                success_count INT UNSIGNED NOT NULL DEFAULT 0,
                failure_count INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_auto_rules_evt ON automation_rules (is_active, event_type)');

        $db->execute("
            CREATE TABLE automation_executions (
                id {$pk},
                rule_id {$fkInt} NOT NULL,
                event_id VARCHAR(64) NOT NULL,
                status VARCHAR(24) NOT NULL,
                message VARCHAR(255) NULL,
                executed_at DATETIME NOT NULL,
                UNIQUE (rule_id, event_id),
                FOREIGN KEY (rule_id) REFERENCES automation_rules(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 8. Trung tâm Lời nhắc Thông minh (Smart Reminders — hỗ trợ độc lập hoặc gắn tài nguyên)
        $db->execute("
            CREATE TABLE smart_reminders (
                id {$pk},
                public_id CHAR(26) NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                resource_type VARCHAR(32) NULL,
                resource_id {$fkInt} NULL,
                title VARCHAR(200) NOT NULL,
                notes TEXT NULL,
                remind_at DATETIME NOT NULL,
                timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Ho_Chi_Minh',
                recurrence_type VARCHAR(24) NOT NULL DEFAULT 'once',
                channels_json TEXT NOT NULL,
                priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
                status VARCHAR(24) NOT NULL DEFAULT 'active',
                snoozed_until DATETIME NULL,
                last_sent_at DATETIME NULL,
                next_trigger_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_smart_rem_due ON smart_reminders (status, next_trigger_at, deleted_at)');
        $db->execute('CREATE INDEX idx_smart_rem_user ON smart_reminders (user_id, status, deleted_at)');

        // 9. Scheduler Runs, Worker Heartbeats & System Alerts (có dedup_key chống spam)
        $db->execute("
            CREATE TABLE scheduler_runs (
                id {$pk},
                command_name VARCHAR(64) NOT NULL,
                status VARCHAR(24) NOT NULL,
                processed_count INT UNSIGNED NOT NULL DEFAULT 0,
                duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
                ran_at DATETIME NOT NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE worker_heartbeats (
                worker_name VARCHAR(64) PRIMARY KEY,
                status VARCHAR(24) NOT NULL DEFAULT 'alive',
                last_seen_at DATETIME NOT NULL,
                meta_json TEXT NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE system_alerts (
                id {$pk},
                dedup_key VARCHAR(128) NOT NULL,
                severity VARCHAR(16) NOT NULL DEFAULT 'warning',
                title VARCHAR(200) NOT NULL,
                message VARCHAR(500) NOT NULL,
                is_resolved TINYINT(1) NOT NULL DEFAULT 0,
                last_notified_at DATETIME NULL,
                created_at DATETIME NOT NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_sys_alerts_dedup ON system_alerts (dedup_key, is_resolved, last_notified_at)');

        // Seed 8 mẫu email mặc định gọn, sạch, không dùng tracking pixel hay CSS nặng
        $templates = [
            [
                'birthday_reminder', 'Nhắc nhở sinh nhật', 'reminder',
                '[{{app.name}}] Nhắc nhở: Sinh nhật {{birthday.name}} ({{birthday.days_remaining}} ngày nữa)',
                'Sinh nhật {{birthday.name}} vào ngày {{birthday.date}}',
                '<p>Xin chào {{user.name}},</p><p>Còn <strong>{{birthday.days_remaining}} ngày</strong> nữa là tới sinh nhật của <strong>{{birthday.name}}</strong> ({{birthday.date}}).</p><p><a href="{{action.url}}">Xem chi tiết & chuẩn bị quà</a></p>',
                "Xin chào {{user.name}},\nCòn {{birthday.days_remaining}} ngày nữa là tới sinh nhật {{birthday.name}} ({{birthday.date}}).\nXem chi tiết: {{action.url}}",
                ['user.name', 'app.name', 'app.url', 'birthday.name', 'birthday.date', 'birthday.days_remaining', 'action.url', 'preferences.url'],
            ],
            [
                'anniversary_milestone', 'Cột mốc ngày kỷ niệm', 'reminder',
                '[{{app.name}}] Cột mốc kỷ niệm: {{event.title}}',
                'Đã trải qua {{anniversary.days_elapsed}} ngày',
                '<p>Xin chào {{user.name}},</p><p>Ngày kỷ niệm <strong>{{event.title}}</strong> đã đạt <strong>{{anniversary.days_elapsed}} ngày</strong>.</p><p><a href="{{action.url}}">Mở ngày kỷ niệm</a></p>',
                "Xin chào {{user.name}},\nNgày kỷ niệm {{event.title}} đã đạt {{anniversary.days_elapsed}} ngày.\nXem: {{action.url}}",
                ['user.name', 'app.name', 'event.title', 'anniversary.days_elapsed', 'action.url', 'preferences.url'],
            ],
            [
                'smart_reminder', 'Lời nhắc thông minh', 'reminder',
                '[{{app.name}}] Lời nhắc: {{event.title}}',
                'Đến giờ thực hiện lời nhắc của bạn',
                '<p>Xin chào {{user.name}},</p><p>Bạn có lời nhắc: <strong>{{event.title}}</strong> ({{event.date}}).</p><p><a href="{{action.url}}">Mở trung tâm lời nhắc</a></p>',
                "Xin chào {{user.name}},\nBạn có lời nhắc: {{event.title}} ({{event.date}}).\nMở tại: {{action.url}}",
                ['user.name', 'app.name', 'event.title', 'event.date', 'action.url', 'preferences.url'],
            ],
            [
                'daily_digest', 'Tổng hợp hằng ngày (Daily Digest)', 'digest',
                '[{{app.name}}] Tổng hợp hôm nay ({{event.date}})',
                'Lịch trình, sinh nhật và công việc hôm nay',
                '<p>Xin chào {{user.name}},</p><p>Bản tổng hợp hôm nay ({{event.date}}): {{digest.summary}}</p><p><a href="{{action.url}}">Mở Today Center</a></p>',
                "Xin chào {{user.name}},\nTổng hợp hôm nay ({{event.date}}): {{digest.summary}}\nMở: {{action.url}}",
                ['user.name', 'app.name', 'event.date', 'digest.summary', 'action.url', 'preferences.url'],
            ],
            [
                'weekly_digest', 'Tổng hợp hằng tuần (Weekly Digest)', 'digest',
                '[{{app.name}}] Tổng hợp tuần mới ({{event.date}})',
                'Kế hoạch, sinh nhật và công việc trong tuần',
                '<p>Xin chào {{user.name}},</p><p>Tổng hợp tuần này: {{digest.summary}}</p><p><a href="{{action.url}}">Xem lịch tuần</a></p>',
                "Xin chào {{user.name}},\nTổng hợp tuần này: {{digest.summary}}\nXem: {{action.url}}",
                ['user.name', 'app.name', 'event.date', 'digest.summary', 'action.url', 'preferences.url'],
            ],
            [
                'workspace_invitation', 'Lời mời tham gia không gian', 'workspace',
                '[{{app.name}}] Bạn nhận được lời mời tham gia {{workspace.name}}',
                'Xác nhận lời mời tham gia không gian chia sẻ',
                '<p>Xin chào,</p><p>Bạn được mời tham gia không gian <strong>{{workspace.name}}</strong>.</p><p><a href="{{action.url}}">Đăng nhập để xem lời mời</a></p>',
                "Bạn được mời tham gia không gian {{workspace.name}}.\nXem lời mời: {{action.url}}",
                ['app.name', 'workspace.name', 'action.url', 'preferences.url'],
            ],
            [
                'system_alert', 'Cảnh báo vận hành hệ thống', 'security',
                '[{{app.name}}][Cảnh báo] {{event.title}}',
                'Thông báo tình trạng hệ thống cho quản trị viên',
                '<p>Cảnh báo hệ thống: <strong>{{event.title}}</strong></p><p>{{alert.message}}</p><p><a href="{{action.url}}">Kiểm tra tình trạng hệ thống</a></p>',
                "Cảnh báo hệ thống: {{event.title}}\n{{alert.message}}\nKiểm tra: {{action.url}}",
                ['app.name', 'event.title', 'alert.message', 'action.url'],
            ],
            [
                'test_email', 'Email kiểm tra kết nối SMTP', 'system',
                '[{{app.name}}] Kiểm tra kết nối SMTP thành công',
                'Email thử nghiệm từ bảng quản trị',
                '<p>Đây là email thử nghiệm từ <strong>{{app.name}}</strong> lúc {{event.date}} UTC.</p><p>Cấu hình SMTP hoạt động bình thường.</p>',
                "Đây là email thử nghiệm từ {{app.name}} lúc {{event.date}} UTC. Cấu hình SMTP hoạt động bình thường.",
                ['app.name', 'event.date', 'action.url'],
            ],
        ];

        foreach ($templates as [$key, $name, $cat, $subj, $pre, $html, $text, $vars]) {
            $db->execute(
                'INSERT INTO email_templates (template_key, name, category, subject, preheader, html_body, text_body, allowed_variables_json, language, version, is_active, created_at, updated_at)
                 VALUES (:k, :n, :c, :s, :p, :h, :t, :v, :lang, 1, 1, :cr, :up)',
                [
                    'k' => $key, 'n' => $name, 'c' => $cat, 's' => $subj, 'p' => $pre,
                    'h' => $html, 't' => $text, 'v' => json_encode($vars), 'lang' => 'vi', 'cr' => $now, 'up' => $now,
                ]
            );
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS system_alerts');
        $db->execute('DROP TABLE IF EXISTS worker_heartbeats');
        $db->execute('DROP TABLE IF EXISTS scheduler_runs');
        $db->execute('DROP TABLE IF EXISTS smart_reminders');
        $db->execute('DROP TABLE IF EXISTS automation_executions');
        $db->execute('DROP TABLE IF EXISTS automation_rules');
        $db->execute('DROP TABLE IF EXISTS outbox_messages');
        $db->execute('DROP TABLE IF EXISTS email_action_tokens');
        $db->execute('DROP TABLE IF EXISTS email_preferences');
        $db->execute('DROP TABLE IF EXISTS email_suppressions');
        $db->execute('DROP TABLE IF EXISTS email_jobs');
        $db->execute('DROP TABLE IF EXISTS email_template_versions');
        $db->execute('DROP TABLE IF EXISTS email_templates');
        $db->execute('DROP TABLE IF EXISTS email_settings');
    },
];
