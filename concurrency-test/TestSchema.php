<?php declare(strict_types=1);

use spriebsch\sqlite\Connection;
use spriebsch\sqlite\SqliteSchema;

final class TestSchema extends SqliteSchema
{
    protected function schemaExists(Connection $connection): bool
    {
        $columns = $connection->query('PRAGMA table_info(positions)');
        $names = [];

        while ($column = $columns->fetchArray(SQLITE3_ASSOC)) {
            $names[] = $column['name'];
        }

        if ($names === []) {
            return false;
        }

        if ($names !== ['id', 'handlerId', 'eventId', 'timestamp']) {
            throw new RuntimeException('Unexpected columns in positions');
        }

        return true;
    }

    protected function createSchema(Connection $connection): void
    {
        $connection->exec('CREATE TABLE positions (
            id INTEGER PRIMARY KEY,
            handlerId TEXT UNIQUE,
            eventId TEXT,
            timestamp TEXT
        )');
    }
}
