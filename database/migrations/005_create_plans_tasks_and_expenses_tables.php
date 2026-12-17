<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1. Plans & Itineraries & Polls & Checklists
        $db->execute("
            CREATE TABLE plans (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                normalized_title VARCHAR(180) NOT NULL,
                description TEXT NULL,
                start_date DATE NULL,
                end_date DATE NULL,
                organizer_id {$fkInt} NOT NULL,
                budget_amount DECIMAL(15, 2) NULL,
                currency CHAR(3) NOT NULL DEFAULT 'VND',
                transport_notes VARCHAR(255) NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'planning',
                version INT UNSIGNED NOT NULL DEFAULT 1,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (organizer_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_plans_ws ON plans (workspace_id, deleted_at, status, start_date)');

        $db->execute("
            CREATE TABLE plan_members (
                id {$pk},
                plan_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                rsvp_status VARCHAR(24) NOT NULL DEFAULT 'pending',
                responded_at DATETIME NULL,
                UNIQUE (plan_id, user_id),
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE plan_itinerary_items (
                id {$pk},
                plan_id {$fkInt} NOT NULL,
                day_number SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                title VARCHAR(180) NOT NULL,
                place_id {$fkInt} NULL,
                place_snapshot_json TEXT NULL,
                start_time TIME NULL,
                end_time TIME NULL,
                estimated_cost DECIMAL(15, 2) NULL,
                notes TEXT NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
                FOREIGN KEY (place_id) REFERENCES places(id) ON DELETE SET NULL
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_itinerary_plan ON plan_itinerary_items (plan_id, day_number, sort_order)');

        $db->execute("
            CREATE TABLE plan_checklists (
                id {$pk},
                plan_id {$fkInt} NOT NULL,
                title VARCHAR(200) NOT NULL,
                assignee_id {$fkInt} NULL,
                is_completed TINYINT(1) NOT NULL DEFAULT 0,
                completed_at DATETIME NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
                FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE polls (
                id {$pk},
                plan_id {$fkInt} NOT NULL,
                question VARCHAR(200) NOT NULL,
                is_closed TINYINT(1) NOT NULL DEFAULT 0,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE poll_options (
                id {$pk},
                poll_id {$fkInt} NOT NULL,
                label VARCHAR(180) NOT NULL,
                FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE poll_votes (
                poll_id {$fkInt} NOT NULL,
                option_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (poll_id, user_id),
                FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE,
                FOREIGN KEY (option_id) REFERENCES poll_options(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");

        // 2. Tasks & Subtasks
        $db->execute("
            CREATE TABLE tasks (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                parent_task_id {$fkInt} NULL,
                title VARCHAR(200) NOT NULL,
                normalized_title VARCHAR(200) NOT NULL,
                description TEXT NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'todo',
                priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
                due_date DATE NULL,
                assignee_id {$fkInt} NULL,
                is_completed TINYINT(1) NOT NULL DEFAULT 0,
                completed_at DATETIME NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (parent_task_id) REFERENCES tasks(id) ON DELETE CASCADE,
                FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_tasks_ws ON tasks (workspace_id, deleted_at, is_completed, due_date)');

        // 3. Expenses, Splits & Settlements (DECIMAL(15,2) chính xác, không dùng float)
        $db->execute("
            CREATE TABLE expenses (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                plan_id {$fkInt} NULL,
                title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'food',
                amount DECIMAL(15, 2) NOT NULL,
                currency CHAR(3) NOT NULL DEFAULT 'VND',
                paid_by_user_id {$fkInt} NOT NULL,
                split_method VARCHAR(24) NOT NULL DEFAULT 'equal',
                spent_at DATETIME NOT NULL,
                notes TEXT NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL,
                FOREIGN KEY (paid_by_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_expenses_ws ON expenses (workspace_id, deleted_at, plan_id, spent_at)');

        $db->execute("
            CREATE TABLE expense_splits (
                id {$pk},
                expense_id {$fkInt} NOT NULL,
                user_id {$fkInt} NOT NULL,
                share_value DECIMAL(10, 4) NULL,
                owed_amount DECIMAL(15, 2) NOT NULL,
                FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_expense_splits_exp ON expense_splits (expense_id)');

        $db->execute("
            CREATE TABLE expense_settlements (
                id {$pk},
                workspace_id {$fkInt} NOT NULL,
                plan_id {$fkInt} NULL,
                from_user_id {$fkInt} NOT NULL,
                to_user_id {$fkInt} NOT NULL,
                amount DECIMAL(15, 2) NOT NULL,
                currency CHAR(3) NOT NULL DEFAULT 'VND',
                settled_at DATETIME NOT NULL,
                notes VARCHAR(255) NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE,
                FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE SET NULL,
                FOREIGN KEY (from_user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (to_user_id) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS expense_settlements');
        $db->execute('DROP TABLE IF EXISTS expense_splits');
        $db->execute('DROP TABLE IF EXISTS expenses');
        $db->execute('DROP TABLE IF EXISTS tasks');
        $db->execute('DROP TABLE IF EXISTS poll_votes');
        $db->execute('DROP TABLE IF EXISTS poll_options');
        $db->execute('DROP TABLE IF EXISTS polls');
        $db->execute('DROP TABLE IF EXISTS plan_checklists');
        $db->execute('DROP TABLE IF EXISTS plan_itinerary_items');
        $db->execute('DROP TABLE IF EXISTS plan_members');
        $db->execute('DROP TABLE IF EXISTS plans');
    },
];
