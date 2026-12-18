<?php

declare(strict_types=1);

namespace Yoked\Tests;

use Yoked\Db\Migrator;
use Yoked\Tests\Support\TestCase;

final class MigratorTest extends TestCase
{
    public function testSplitsOnTrailingSemicolonsAndDropsComments(): void
    {
        $sql = <<<SQL
            -- a comment; with a semicolon
            CREATE TABLE a (id INT);

            -- another
            INSERT INTO a VALUES (1);
            INSERT INTO a VALUES (2)
            SQL;

        self::assertSame(
            ['CREATE TABLE a (id INT)', 'INSERT INTO a VALUES (1)', 'INSERT INTO a VALUES (2)'],
            Migrator::split($sql),
        );
    }

    public function testEveryMigrationIsAppliedAndRunningAgainDoesNothing(): void
    {
        $migrator = $this->app->migrator();

        self::assertSame([], $migrator->pending());
        self::assertSame($migrator->all(), $migrator->applied());
        self::assertSame([], $migrator->migrate());
    }

    public function testMigrationFilesAreNumberedAndInOrder(): void
    {
        $files = $this->app->migrator()->all();

        self::assertNotEmpty($files);
        foreach ($files as $i => $file) {
            self::assertMatchesRegularExpression('/^\d{4}_[a-z0-9_]+\.sql$/', $file);
            self::assertSame(sprintf('%04d', $i + 1), substr($file, 0, 4), "{$file} is out of sequence");
        }
    }
}
