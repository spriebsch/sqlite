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

use Throwable;

abstract class SqliteSchema
{
    final protected function __construct(private readonly Connection $connection) {}

    public static function from(Connection $connection): static
    {
        return new static($connection);
    }

    final public function createIfNotExists(): void
    {
        $this->connection->exec('BEGIN IMMEDIATE');

        try {
            if (!$this->schemaExists($this->connection)) {
                $this->createSchema($this->connection);
            }

            $this->connection->exec('COMMIT');
        } catch (Throwable $failure) {
            try {
                $this->connection->exec('ROLLBACK');
            } catch (Throwable) {
                // SQLite may already have rolled back. Preserve the original failure.
            }

            throw $failure;
        }
    }

    abstract protected function schemaExists(Connection $connection): bool;

    abstract protected function createSchema(Connection $connection): void;
}
