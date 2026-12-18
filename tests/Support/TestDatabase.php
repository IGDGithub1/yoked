<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use PDO;
use RuntimeException;
use Yoked\Config;
use Yoked\Db\Db;
use Yoked\Db\Migrator;

final class TestDatabase
{
    /** @param array<string, mixed> $overrides top-level keys to replace, such as 'env' */
    public static function config(array $overrides = []): Config
    {
        return new Config([...[
            'env' => 'test',
            'db'  => [
                'host' => self::env('YOKED_TEST_DB_HOST'),
                'port' => self::env('YOKED_TEST_DB_PORT'),
                'name' => self::name(),
                'user' => self::env('YOKED_TEST_DB_USER'),
                'pass' => self::env('YOKED_TEST_DB_PASS'),
            ],
            'session' => ['secure' => true],
        ], ...$overrides]);
    }

    public static function rebuild(): void
    {
        $name = self::name();
        $server = new PDO(
            sprintf('mysql:host=%s;port=%s;charset=utf8mb4', self::env('YOKED_TEST_DB_HOST'), self::env('YOKED_TEST_DB_PORT')),
            self::env('YOKED_TEST_DB_USER'),
            self::env('YOKED_TEST_DB_PASS'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $server->exec("DROP DATABASE IF EXISTS `{$name}`");
        $server->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");

        (new Migrator(Db::fromConfig(self::config()), self::root() . '/database/migrations'))->migrate();
    }

    /** Empty every table except the migration record, between tests. */
    public static function truncate(Db $db): void
    {
        $tables = $db->all(
            'SELECT table_name AS t FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name <> ? AND table_type = ?',
            ['schema_migrations', 'BASE TABLE'],
        );
        $db->run('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($tables as $row) {
            $db->run('TRUNCATE TABLE `' . $row['t'] . '`');
        }
        $db->run('SET FOREIGN_KEY_CHECKS = 1');
    }

    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    private static function name(): string
    {
        $name = self::env('YOKED_TEST_DB_NAME');
        if (!str_ends_with($name, '_test') || preg_match('/^[a-z0-9_]+$/', $name) !== 1) {
            throw new RuntimeException("Refusing to use '{$name}' as a test database: the name must end in _test.");
        }
        return $name;
    }

    private static function env(string $key): string
    {
        $value = getenv($key);
        if (!is_string($value) || $value === '') {
            throw new RuntimeException("{$key} is not set. See phpunit.xml.dist.");
        }
        return $value;
    }
}
