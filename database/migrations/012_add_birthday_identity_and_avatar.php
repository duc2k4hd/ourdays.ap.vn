<?php

declare(strict_types=1);

use App\Core\Database;

return [
    'up' => static function (Database $db): void {
        $isSqlite = $db->driver() === 'sqlite';

        $columns = [
            'nickname' => $isSqlite
                ? 'ALTER TABLE birthdays ADD COLUMN nickname VARCHAR(100) NULL'
                : 'ALTER TABLE birthdays ADD COLUMN nickname VARCHAR(100) NULL AFTER person_name',
            'phone' => $isSqlite
                ? 'ALTER TABLE birthdays ADD COLUMN phone VARCHAR(40) NULL'
                : 'ALTER TABLE birthdays ADD COLUMN phone VARCHAR(40) NULL AFTER relationship_group',
            'avatar_media_id' => $isSqlite
                ? 'ALTER TABLE birthdays ADD COLUMN avatar_media_id INTEGER NULL'
                : 'ALTER TABLE birthdays ADD COLUMN avatar_media_id BIGINT UNSIGNED NULL AFTER contact_id',
        ];

        foreach ($columns as $col => $sql) {
            if ($isSqlite) {
                $existing = $db->fetchAll('PRAGMA table_info(birthdays)');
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
                    ['t' => 'birthdays', 'c' => $col]
                );
                if ($exists === null) {
                    $db->execute($sql);
                }
            }
        }
    },
    'down' => static function (Database $db): void {
        if ($db->driver() !== 'sqlite') {
            $db->execute('ALTER TABLE birthdays DROP COLUMN avatar_media_id, DROP COLUMN phone, DROP COLUMN nickname');
        }
    },
];
