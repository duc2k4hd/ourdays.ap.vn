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
            CREATE TABLE IF NOT EXISTS public_share_links (
                id {$pk},
                resource_id {$fkInt} NOT NULL,
                token VARCHAR(64) NOT NULL UNIQUE,
                created_by {$fkInt} NOT NULL,
                view_count INT UNSIGNED NOT NULL DEFAULT 0,
                expires_at DATETIME NULL,
                revoked_at DATETIME NULL,
                created_at DATETIME NOT NULL,
                FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            ){$suffix}
        ");

        if ($isSqlite) {
            $db->execute('CREATE INDEX IF NOT EXISTS idx_public_share_res ON public_share_links (resource_id, revoked_at)');
        } else {
            $idx = $db->fetchOne(
                "SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'public_share_links' AND INDEX_NAME = 'idx_public_share_res' LIMIT 1"
            );
            if ($idx === null) {
                $db->execute('CREATE INDEX idx_public_share_res ON public_share_links (resource_id, revoked_at)');
            }
        }
    },
    'down' => static function (Database $db): void {
        $db->execute('DROP TABLE IF EXISTS public_share_links');
    },
];
