<?php declare(strict_types=1);

/*
 * This file is part of Sqlite.
 *
 * (c) Stefan Priebsch <stefan@priebsch.de>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace spriebsch\sqlite;

use InvalidArgumentException;
use RuntimeException;
use SQLite3;
use SQLite3Result;
use SQLite3Stmt;
use function dirname;
use function trim;

final class SqliteConnection implements Connection
{
    private const DEFAULT_TIMEOUT_MS = 10000;

    private ?SQLite3 $connection = null;

    private function __construct(
        private readonly string $database,
        private readonly int $busyTimeoutMs,
    ) {}

    public static function memory(): self
    {
        return self::from(':memory:');
    }

    public static function from(string $database, int $busyTimeoutMs = self::DEFAULT_TIMEOUT_MS): self
    {
        if ($busyTimeoutMs < 0) {
            throw new InvalidArgumentException('Busy timeout must be non-negative');
        }

        return new self($database, $busyTimeoutMs);
    }

    public function isInMemoryDatabase(): bool
    {
        return $this->database === ':memory:';
    }

    public function database(): string
    {
        return $this->database;
    }

    public function prepare(string $statement): SQLite3Stmt
    {
        $this->validateSql($statement);

        return $this->connection()->prepare($statement) ?: throw new RuntimeException('SQLite failed to prepare statement');
    }

    public function exec(string $statement): true
    {
        $this->validateSql($statement);

        return $this->connection()->exec($statement) ?: throw new RuntimeException('SQLite failed to execute statement');
    }

    public function query(string $query): SQLite3Result
    {
        $this->validateSql($query);

        return $this->connection()->query($query) ?: throw new RuntimeException('SQLite failed to query statement');
    }

    private function validateSql(string $sql): void
    {
        if (trim($sql) === '') {
            throw new InvalidArgumentException('SQL must not be empty');
        }
    }

    private function connection(): SQLite3
    {
        return $this->connection ??= $this->open();
    }

    private function open(): SQLite3
    {
        $directory = dirname($this->database);
        if (!is_dir($directory)) {
            // Another process may create the directory between the check and mkdir.
            @mkdir($directory, 0755, true);

            if (!is_dir($directory)) {
                throw new RuntimeException('Cannot create database directory ' . $directory);
            }
        }

        $connection = new SQLite3($this->database);
        $connection->enableExceptions(true);
        $connection->busyTimeout($this->busyTimeoutMs);

        return $connection;
    }
}
