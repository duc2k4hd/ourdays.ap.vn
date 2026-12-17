<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';
        $pk = $isSqlite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY';
        $fkInt = $isSqlite ? 'INTEGER' : 'BIGINT UNSIGNED';
        $suffix = $isSqlite ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

        // 1. Memories & Nhật ký (mặc định visibility = private, có memory_month/day cho On This Day)
        $db->execute("
            CREATE TABLE memories (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                normalized_title VARCHAR(180) NOT NULL,
                content TEXT NULL,
                memory_date DATE NOT NULL,
                memory_month TINYINT UNSIGNED NOT NULL,
                memory_day TINYINT UNSIGNED NOT NULL,
                mood VARCHAR(32) NULL,
                location_text VARCHAR(180) NULL,
                related_people VARCHAR(255) NULL,
                is_favorite TINYINT(1) NOT NULL DEFAULT 0,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_memories_ws_md ON memories (workspace_id, deleted_at, memory_month, memory_day)');

        // 2. Notes & Note Versions (Markdown an toàn + Optimistic Locking)
        $db->execute("
            CREATE TABLE notes (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                normalized_title VARCHAR(180) NOT NULL,
                content_markdown TEXT NOT NULL,
                folder_name VARCHAR(80) NULL,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                is_favorite TINYINT(1) NOT NULL DEFAULT 0,
                version INT UNSIGNED NOT NULL DEFAULT 1,
                created_by {$fkInt} NOT NULL,
                updated_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_notes_ws ON notes (workspace_id, deleted_at, is_pinned, updated_at)');

        $db->execute("
            CREATE TABLE note_versions (
                id {$pk},
                note_id {$fkInt} NOT NULL,
                version_number INT UNSIGNED NOT NULL,
                title VARCHAR(180) NOT NULL,
                content_markdown TEXT NOT NULL,
                edited_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (note_id) REFERENCES notes(id) ON DELETE CASCADE,
                FOREIGN KEY (edited_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_note_versions_note ON note_versions (note_id, version_number)');

        // 3. Bucket List / Wishlist
        $db->execute("
            CREATE TABLE wishlist_items (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                title VARCHAR(180) NOT NULL,
                normalized_title VARCHAR(180) NOT NULL,
                category VARCHAR(48) NOT NULL DEFAULT 'experience',
                description TEXT NULL,
                priority TINYINT UNSIGNED NOT NULL DEFAULT 2,
                deadline DATE NULL,
                estimated_cost DECIMAL(15, 2) NULL,
                progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
                status VARCHAR(24) NOT NULL DEFAULT 'not_started',
                linked_plan_id {$fkInt} NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (linked_plan_id) REFERENCES plans(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_wishlist_ws ON wishlist_items (workspace_id, deleted_at, status)');

        // 4. Gift Ideas (có hidden_from_user_id để ẩn khỏi người nhận trong workspace chung)
        $db->execute("
            CREATE TABLE gift_ideas (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                gift_name VARCHAR(180) NOT NULL,
                recipient_name VARCHAR(150) NOT NULL,
                hidden_from_user_id {$fkInt} NULL,
                occasion VARCHAR(120) NULL,
                price_range VARCHAR(60) NULL,
                product_url VARCHAR(500) NULL,
                notes TEXT NULL,
                planned_date DATE NULL,
                status VARCHAR(24) NOT NULL DEFAULT 'idea',
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (hidden_from_user_id) REFERENCES users(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
        $db->execute('CREATE INDEX idx_gifts_ws ON gift_ideas (workspace_id, deleted_at, hidden_from_user_id)');

        // 5. Collections đa tài nguyên (không sao chép bản ghi, lọc quyền từng mục con)
        $db->execute("
            CREATE TABLE collections (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL,
                description TEXT NULL,
                is_pinned TINYINT(1) NOT NULL DEFAULT 0,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        $db->execute("
            CREATE TABLE collection_items (
                id {$pk},
                collection_id {$fkInt} NOT NULL,
                resource_id {$fkInt} NOT NULL,
                sort_order INT UNSIGNED NOT NULL DEFAULT 0,
                added_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                UNIQUE (collection_id, resource_id),
                FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
                FOREIGN KEY (added_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS collection_items');
        $db->execute('DROP TABLE IF EXISTS collections');
        $db->execute('DROP TABLE IF EXISTS gift_ideas');
        $db->execute('DROP TABLE IF EXISTS wishlist_items');
        $db->execute('DROP TABLE IF EXISTS note_versions');
        $db->execute('DROP TABLE IF EXISTS notes');
        $db->execute('DROP TABLE IF EXISTS memories');
    },
];
