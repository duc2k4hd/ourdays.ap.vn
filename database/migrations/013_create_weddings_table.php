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
            CREATE TABLE IF NOT EXISTS wedding_entries (
                id {$pk},
                resource_id {$fkInt} NOT NULL UNIQUE,
                workspace_id {$fkInt} NOT NULL,
                entry_type VARCHAR(24) NOT NULL DEFAULT 'invited_me',
                person_name VARCHAR(150) NOT NULL,
                normalized_name VARCHAR(150) NOT NULL,
                relationship_group VARCHAR(48) NOT NULL DEFAULT 'friend',
                phone VARCHAR(40) NULL,
                wedding_date DATE NULL,
                location_text VARCHAR(200) NULL,
                status VARCHAR(32) NOT NULL DEFAULT 'attended',
                gift_amount DECIMAL(15, 2) NULL,
                guest_count SMALLINT UNSIGNED NOT NULL DEFAULT 1,
                notes TEXT NULL,
                created_by {$fkInt} NOT NULL,
                created_at DATETIME NOT NULL,
                updated_at DATETIME NOT NULL,
                deleted_at DATETIME NULL,
                FOREIGN KEY (resource_id, workspace_id) REFERENCES resources(id, workspace_id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        if ($isSqlite) {
            $db->execute('CREATE INDEX IF NOT EXISTS idx_weddings_ws_type ON wedding_entries (workspace_id, entry_type, deleted_at, wedding_date)');
        } else {
            $idx = $db->fetchOne(
                "SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'wedding_entries' AND INDEX_NAME = 'idx_weddings_ws_type' LIMIT 1"
            );
            if ($idx === null) {
                $db->execute('CREATE INDEX idx_weddings_ws_type ON wedding_entries (workspace_id, entry_type, deleted_at, wedding_date)');
            }
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS wedding_entries');
    },
];
