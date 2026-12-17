<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Trình chạy Migration có theo dõi batch và hỗ trợ rollback an toàn.
 */
final class Migrator
{
    public function __construct(
        private readonly Database $db,
        private readonly string $migrationsDir
    ) {
    }

    public function ensureTable(): void
    {
        if ($this->db->driver() === 'sqlite') {
            $this->db->execute(
                'CREATE TABLE IF NOT EXISTS migrations (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    migration VARCHAR(255) NOT NULL UNIQUE,
                    batch INTEGER NOT NULL,
                    executed_at DATETIME NOT NULL
                )'
            );
            return;
        }

        $this->db->execute(
            'CREATE TABLE IF NOT EXISTS migrations (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(255) NOT NULL UNIQUE,
                batch INT UNSIGNED NOT NULL,
                executed_at DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    /**
     * @return list<string>
     */
    public function up(): array
    {
        $this->ensureTable();
        $ran = $this->ranMigrations();
        $batch = $this->nextBatchNumber();
        $executed = [];

        foreach ($this->migrationFiles() as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $ran, true)) {
                continue;
            }

            $migration = require $file;
            $migration['up']($this->db);

            $this->db->execute(
                'INSERT INTO migrations (migration, batch, executed_at) VALUES (:m, :b, :at)',
                ['m' => $name, 'b' => $batch, 'at' => gmdate('Y-m-d H:i:s')]
            );
            $executed[] = $name;
        }

        return $executed;
    }

    /**
     * @return list<string>
     */
    public function rollback(): array
    {
        $this->ensureTable();
        $row = $this->db->fetchOne('SELECT MAX(batch) AS max_batch FROM migrations');
        $lastBatch = (int) ($row['max_batch'] ?? 0);
        if ($lastBatch === 0) {
            return [];
        }

        $rows = $this->db->fetchAll(
            'SELECT migration FROM migrations WHERE batch = :b ORDER BY id DESC',
            ['b' => $lastBatch]
        );

        $rolledBack = [];
        foreach ($rows as $r) {
            $name = (string) $r['migration'];
            $file = rtrim($this->migrationsDir, '/\\') . '/' . $name . '.php';
            if (is_file($file)) {
                $migration = require $file;
                $migration['down']($this->db);
            }
            $this->db->execute('DELETE FROM migrations WHERE migration = :m', ['m' => $name]);
            $rolledBack[] = $name;
        }

        return $rolledBack;
    }

    /**
     * @return list<string>
     */
    private function ranMigrations(): array
    {
        $rows = $this->db->fetchAll('SELECT migration FROM migrations ORDER BY id ASC');
        return array_map(static fn (array $r): string => (string) $r['migration'], $rows);
    }

    private function nextBatchNumber(): int
    {
        $row = $this->db->fetchOne('SELECT MAX(batch) AS max_batch FROM migrations');
        return ((int) ($row['max_batch'] ?? 0)) + 1;
    }

    /**
     * @return list<string>
     */
    private function migrationFiles(): array
    {
        $files = glob(rtrim($this->migrationsDir, '/\\') . '/*.php') ?: [];
        sort($files, SORT_STRING);
        return $files;
    }
}
