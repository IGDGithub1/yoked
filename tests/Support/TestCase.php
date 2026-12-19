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
    protected FakeClaude $claude;
    protected FakeFoodFacts $foodFacts;

    private ?string $storage = null;

    protected function setUp(): void
    {
        parent::setUp();
        $config = TestDatabase::config();
        $this->db = Db::fromConfig($config);
        TestDatabase::truncate($this->db);
        $this->clock = new FrozenClock('2027-01-04 12:00:00');
        $this->claude = new FakeClaude();
        $this->foodFacts = new FakeFoodFacts();
        $this->app = $this->makeApp();
    }

    protected function tearDown(): void
    {
        if ($this->storage !== null) {
            self::removeTree($this->storage);
        }
        parent::tearDown();
    }

    /**
     * An App on the test database and clock, with its own temporary storage folder.
     *
     * @param array<string, mixed> $overrides config keys to replace, such as ['env' => 'dev']
     */
    protected function makeApp(array $overrides = []): App
    {
        $this->storage ??= sys_get_temp_dir() . '/yoked-test-' . bin2hex(random_bytes(4));
        $config = TestDatabase::config(['storage' => $this->storage, ...$overrides]);
        return $this->app = new App($config, $this->db, TestDatabase::root(), $this->clock, $this->claude, $this->foodFacts);
    }

    private static function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            /** @var \SplFileInfo $item */
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }

    /**
     * Run $fn in a transaction and roll it back, for tests that change tables the per-test
     * truncate keeps, such as the exercise library. Code under test that opens its own
     * transaction joins this one.
     *
     * @param \Closure(): void $fn
     */
    protected function rolledBack(\Closure $fn): void
    {
        try {
            $this->db->tx(static function () use ($fn): never {
                $fn();
                throw new Rollback();
            });
        } catch (Rollback) {
        }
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
