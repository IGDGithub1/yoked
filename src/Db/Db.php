<?php

declare(strict_types=1);

namespace Yoked\Db;

use Closure;
use PDO;
use PDOException;
use PDOStatement;
use Throwable;
use Yoked\Config;

/**
 * A thin PDO wrapper. Every query is a prepared statement.
 *
 * Two things are set on every connection because the host does not set them for us:
 *
 * - STRICT sql_mode. Without it MySQL stores a bad ENUM value as '' and truncates long strings
 *   without complaint, so a bug shows up later as wrong data instead of now as an error.
 * - UTC. Every DATETIME in the schema is UTC; the connection must agree.
 *
 * The connection is reopened once when the server has dropped it. Shared hosting closes idle
 * connections after about a minute, and a request that waits on the Claude API is idle that long.
 */
final class Db
{
    private const string SQL_MODE = 'STRICT_ALL_TABLES,ONLY_FULL_GROUP_BY,NO_ZERO_IN_DATE,'
        . 'NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

    private ?PDO $pdo = null;
    private int $txDepth = 0;

    public function __construct(
        private readonly string $dsn,
        private readonly string $user,
        private readonly string $password,
    ) {
    }

    public static function fromConfig(Config $config): self
    {
        $host = $config->string('db.host', 'localhost');
        $port = $config->string('db.port', '3306');
        $name = $config->string('db.name');
        return new self(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $config->string('db.user'),
            $config->string('db.pass'),
        );
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = new PDO($this->dsn, $this->user, $this->password, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
            $this->pdo->exec("SET SESSION sql_mode = '" . self::SQL_MODE . "', time_zone = '+00:00'");
        }
        return $this->pdo;
    }

    /**
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * @param list<mixed> $params
     * @return list<array<string, mixed>>
     */
    public function all(string $sql, array $params = []): array
    {
        /** @var list<array<string, mixed>> */
        return $this->query($sql, $params)->fetchAll();
    }

    /** @param list<mixed> $params */
    public function value(string $sql, array $params = []): mixed
    {
        $value = $this->query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * Run a write and return the number of affected rows.
     *
     * @param list<mixed> $params
     */
    public function run(string $sql, array $params = []): int
    {
        return $this->query($sql, $params)->rowCount();
    }

    /** @param list<mixed> $params */
    public function insert(string $sql, array $params = []): int
    {
        $this->query($sql, $params);
        return (int) $this->pdo()->lastInsertId();
    }

    /**
     * Run $fn inside a transaction. Nested calls join the outer transaction.
     *
     * @template T
     * @param Closure(): T $fn
     * @return T
     */
    public function tx(Closure $fn): mixed
    {
        if ($this->txDepth > 0) {
            $this->txDepth++;
            try {
                return $fn();
            } finally {
                $this->txDepth--;
            }
        }

        $this->pdo()->beginTransaction();
        $this->txDepth = 1;
        try {
            $result = $fn();
            $this->pdo()->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }
            throw $e;
        } finally {
            $this->txDepth = 0;
        }
    }

    /** Close the connection. The next query opens a fresh one. */
    public function disconnect(): void
    {
        $this->pdo = null;
    }

    /** @param list<mixed> $params */
    private function query(string $sql, array $params): PDOStatement
    {
        try {
            return $this->execute($sql, $params);
        } catch (PDOException $e) {
            // Reconnecting inside a transaction would silently drop its earlier writes.
            if ($this->txDepth > 0 || !self::isGoneAway($e)) {
                throw $e;
            }
            $this->disconnect();
            return $this->execute($sql, $params);
        }
    }

    /** @param list<mixed> $params */
    private function execute(string $sql, array $params): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    private static function isGoneAway(PDOException $e): bool
    {
        // 2006 server has gone away, 2013 lost connection during query.
        $code = (int) ($e->errorInfo[1] ?? 0);
        return in_array($code, [2006, 2013], true)
            || str_contains($e->getMessage(), 'gone away')
            || str_contains($e->getMessage(), 'Lost connection');
    }
}
