<?php

declare(strict_types=1);

namespace Yoked\Tests\Support;

use PHPUnit\Framework\TestCase as BaseTestCase;
use Yoked\App;
use Yoked\Db\Db;

/**
 * A test with a real database, emptied before each test, and an App wired to it.
 */
abstract class TestCase extends BaseTestCase
{
    protected App $app;
    protected Db $db;
    protected FrozenClock $clock;

    protected function setUp(): void
    {
        parent::setUp();
        $config = TestDatabase::config();
        $this->db = Db::fromConfig($config);
        TestDatabase::truncate($this->db);
        $this->clock = new FrozenClock('2027-01-04 12:00:00');
        $this->app = new App($config, $this->db, TestDatabase::root(), $this->clock);
    }

    /** A new browser: its own session and cookie jar. */
    protected function browser(): TestClient
    {
        return new TestClient($this->app);
    }

    protected function makeUser(
        string $email = 'sam@example.com',
        string $password = 'correct horse battery',
        string $name = 'Sam',
    ): int {
        return $this->app->users->create($email, $name, $password);
    }
}
