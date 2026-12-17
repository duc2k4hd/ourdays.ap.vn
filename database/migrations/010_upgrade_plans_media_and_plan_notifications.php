<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';

        $columns = [
            'plan_type' => $isSqlite
                ? "ALTER TABLE plans ADD COLUMN plan_type VARCHAR(24) NOT NULL DEFAULT 'solo'"
                : "ALTER TABLE plans ADD COLUMN plan_type VARCHAR(24) NOT NULL DEFAULT 'solo' AFTER workspace_id",
            'start_time' => $isSqlite
                ? 'ALTER TABLE plans ADD COLUMN start_time TIME NULL'
                : 'ALTER TABLE plans ADD COLUMN start_time TIME NULL AFTER start_date',
            'remind_before_days' => $isSqlite
                ? 'ALTER TABLE plans ADD COLUMN remind_before_days INTEGER NOT NULL DEFAULT 1'
                : 'ALTER TABLE plans ADD COLUMN remind_before_days SMALLINT UNSIGNED NOT NULL DEFAULT 1 AFTER end_date',
            'remind_at_start' => $isSqlite
                ? 'ALTER TABLE plans ADD COLUMN remind_at_start INTEGER NOT NULL DEFAULT 1'
                : 'ALTER TABLE plans ADD COLUMN remind_at_start TINYINT(1) NOT NULL DEFAULT 1 AFTER remind_before_days',
        ];

        foreach ($columns as $col => $sql) {
            if ($isSqlite) {
                $existing = $db->fetchAll('PRAGMA table_info(plans)');
                $has = false;
                foreach ($existing as $row) {
                    if (($row['name'] ?? '') === $col) {
                        $has = true;
                        break;
                    }
                }
                if (!$has) {
                    $db->execute($sql);
                }
            } else {
                $exists = $db->fetchOne(
                    'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c LIMIT 1',
                    ['t' => 'plans', 'c' => $col]
                );
                if ($exists === null) {
                    $db->execute($sql);
                }
            }
        }

        // Seed 2 mẫu email cho kế hoạch đi chơi (sắp đến ngày & đến giờ khởi hành/lịch trình)
        $now = gmdate('Y-m-d H:i:s');
        $templates = [
            [
                'plan_upcoming_reminder',
                'Nhắc sắp đến ngày đi chơi',
                'reminder',
                '[{{app.name}}] Sắp đến ngày đi chơi: {{plan.title}} (còn {{plan.days_remaining}} ngày)',
                'Chuẩn bị cho chuyến đi {{plan.title}} vào ngày {{plan.start_date}}',
                '<p>Xin chào {{user.name}},</p><p>Chuyến đi <strong>{{plan.title}}</strong> ({{plan.type_label}}, {{plan.duration_label}}) sẽ bắt đầu sau <strong>{{plan.days_remaining}} ngày</strong> nữa — vào ngày <strong>{{plan.start_date}}</strong> lúc <strong>{{plan.start_time}}</strong>.</p><p>Địa điểm / điểm nhấn: {{plan.summary}}</p><p><a href="{{action.url}}">Xem lịch trình & xác nhận tham gia</a></p>',
                "Xin chào {{user.name}},\nChuyến đi {{plan.title}} ({{plan.type_label}}, {{plan.duration_label}}) sẽ bắt đầu sau {{plan.days_remaining}} ngày nữa (ngày {{plan.start_date}} lúc {{plan.start_time}}).\nĐiểm nhấn: {{plan.summary}}\nXem chi tiết: {{action.url}}",
                ['user.name', 'app.name', 'plan.title', 'plan.type_label', 'plan.duration_label', 'plan.days_remaining', 'plan.start_date', 'plan.end_date', 'plan.start_time', 'plan.summary', 'action.url', 'preferences.url'],
            ],
            [
                'plan_start_now',
                'Thông báo đến giờ đi chơi / lịch trình',
                'reminder',
                '[{{app.name}}] Đến giờ rồi: {{plan.item_title}} ({{plan.title}})',
                'Đến giờ bắt đầu hoạt động trong kế hoạch {{plan.title}}',
                '<p>Xin chào {{user.name}},</p><p>Đã đến giờ cho kế hoạch <strong>{{plan.title}}</strong> ({{plan.type_label}})!</p><p><strong>Hoạt động:</strong> {{plan.item_title}}<br><strong>Thời gian:</strong> {{plan.start_date}} lúc {{plan.start_time}}<br><strong>Địa điểm:</strong> {{plan.location}}</p><p><a href="{{action.url}}">Mở lịch trình chuyến đi</a></p>',
                "Xin chào {{user.name}},\nĐã đến giờ cho kế hoạch {{plan.title}} ({{plan.type_label}})!\nHoạt động: {{plan.item_title}}\nThời gian: {{plan.start_date}} lúc {{plan.start_time}}\nĐịa điểm: {{plan.location}}\nMở lịch trình: {{action.url}}",
                ['user.name', 'app.name', 'plan.title', 'plan.type_label', 'plan.item_title', 'plan.start_date', 'plan.start_time', 'plan.location', 'action.url', 'preferences.url'],
            ],
        ];

        foreach ($templates as [$key, $name, $cat, $subj, $pre, $html, $text, $vars]) {
            $exists = $db->fetchOne('SELECT id FROM email_templates WHERE template_key = :k LIMIT 1', ['k' => $key]);
            if ($exists !== null) {
                continue;
            }
            $db->execute(
                'INSERT INTO email_templates (template_key, name, category, subject, preheader, html_body, text_body, allowed_variables_json, language, version, is_active, created_at, updated_at)
                 VALUES (:k, :n, :c, :s, :p, :h, :t, :v, :lang, 1, 1, :cr, :up)',
                [
                    'k' => $key,
                    'n' => $name,
                    'c' => $cat,
                    's' => $subj,
                    'p' => $pre,
                    'h' => $html,
                    't' => $text,
                    'v' => json_encode($vars),
                    'lang' => 'vi',
                    'cr' => $now,
                    'up' => $now,
                ]
            );
        }
    },
    'down' => static function (Database $db): void {
        $db->execute("DELETE FROM email_templates WHERE template_key IN ('plan_upcoming_reminder', 'plan_start_now')");
        if ($db->driver() !== 'sqlite') {
            $db->execute('ALTER TABLE plans DROP COLUMN remind_at_start, DROP COLUMN remind_before_days, DROP COLUMN start_time, DROP COLUMN plan_type');
        }
    },
];
