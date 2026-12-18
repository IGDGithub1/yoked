<?php

declare(strict_types=1);

namespace Yoked\Db;

use PDOException;
use RuntimeException;

/**
 * Applies database/migrations/*.sql in filename order and records each one.
 *
 * Conventions, kept simple on purpose:
 * - Files are named NNNN_description.sql and never edited once they have run anywhere.
 * - One statement per `;` at the end of a line. Lines starting with `--` are comments.
 * - Every migration is tried on a local database before it ships, so migrations do not need
 *   to guard against their own partial failure. MySQL cannot roll back DDL: if a file fails
 *   halfway, the runner stops loudly and the file is not recorded.
 */
final class Migrator
{
    public function __construct(
        private readonly Db $db,
        private readonly string $dir,
    ) {
    }

    /** @return list<string> every migration filename, in order */
    public function all(): array
    {
        $files = glob($this->dir . '/*.sql') ?: [];
        $names = array_map('basename', $files);
        sort($names, SORT_STRING);
        return $names;
    }

    /** @return list<string> */
    public function applied(): array
    {
        $this->ensureTable();
        /** @var list<string> */
        return array_map(
            static fn(array $r): string => (string) $r['filename'],
            $this->db->all('SELECT filename FROM schema_migrations ORDER BY filename'),
        );
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_diff($this->all(), $this->applied()));
    }

    /**
     * Apply every pending migration.
     *
     * @param (callable(string): void)|null $onApplied called after each file
     * @return list<string> the files applied
     */
    public function migrate(?callable $onApplied = null): array
    {
        $done = [];
        foreach ($this->pending() as $file) {
            $this->apply($file);
            $done[] = $file;
            if ($onApplied !== null) {
                $onApplied($file);
            }
        }
        return $done;
    }

    /** @return list<string> */
    public static function split(string $sql): array
    {
        $lines = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn(string $line): bool => !str_starts_with(ltrim($line), '--'),
        );
        $statements = preg_split('/;\s*$/m', implode("\n", $lines)) ?: [];
        return array_values(array_filter(
            array_map('trim', $statements),
            static fn(string $s): bool => $s !== '',
        ));
    }

    private function apply(string $file): void
    {
        $sql = file_get_contents($this->dir . '/' . $file);
        if ($sql === false) {
            throw new RuntimeException("Cannot read migration {$file}");
        }
        foreach (self::split($sql) as $i => $statement) {
            try {
                $this->db->run($statement);
            } catch (PDOException $e) {
                throw new RuntimeException(sprintf(
                    "Migration %s failed at statement %d: %s\n\n%s",
                    $file,
                    $i + 1,
                    $e->getMessage(),
                    $statement,
                ), 0, $e);
            }
        }
        $this->db->run('INSERT INTO schema_migrations (filename) VALUES (?)', [$file]);
    }

    private function ensureTable(): void
    {
        $this->db->run(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                filename   VARCHAR(190) NOT NULL PRIMARY KEY,
                applied_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci'
        );
    }
}
