<?php declare(strict_types=1);

namespace spriebsch\sqlite;

use Error;
use Exception;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[Small]
#[CoversClass(SqliteSchema::class)]
#[UsesClass(SqliteConnection::class)]
final class SqliteSchemaTest extends TestCase
{
    public function test_initialization_preserves_existing_data_and_releases_the_transaction(): void
    {
        $db = SqliteConnection::memory();
        $schema = ItemsSchema::from($db);
        $schema->createIfNotExists();
        $db->exec('INSERT INTO items VALUES (42)');
        $schema->createIfNotExists();
        $db->exec('BEGIN');
        $db->exec('ROLLBACK');

        self::assertSame([42], $db->query('SELECT id FROM items')->fetchArray(SQLITE3_NUM));
    }

    public function test_partial_schema_is_rolled_back_and_initialization_can_be_retried(): void
    {
        $db = SqliteConnection::memory();

        try {
            BrokenSchema::from($db)->createIfNotExists();
            self::fail('Expected schema creation to fail');
        } catch (Error $error) {
            self::assertSame('Creation failed', $error->getMessage());
        }

        self::assertSame([0], $db->query('SELECT count(*) FROM sqlite_master')->fetchArray(SQLITE3_NUM));
        ItemsSchema::from($db)->createIfNotExists();
        self::assertSame([0], $db->query('SELECT count(*) FROM items')->fetchArray(SQLITE3_NUM));
    }

    public function test_preserves_the_original_error_after_automatic_rollback(): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('UNIQUE constraint failed');
        ConflictingSchema::from(SqliteConnection::memory())->createIfNotExists();
    }

    public function test_does_not_take_over_the_callers_transaction(): void
    {
        $db = SqliteConnection::memory();
        $db->exec('BEGIN');
        $db->exec('CREATE TABLE other (id INTEGER)');

        try {
            ItemsSchema::from($db)->createIfNotExists();
            self::fail('Expected nested initialization to fail');
        } catch (Exception $exception) {
            self::assertStringContainsString('within a transaction', $exception->getMessage());
        }

        $db->exec('ROLLBACK');
        self::assertSame([0], $db->query('SELECT count(*) FROM sqlite_master')->fetchArray(SQLITE3_NUM));
    }
}

class ItemsSchema extends SqliteSchema
{
    protected function schemaExists(Connection $connection): bool
    {
        return $connection->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='items'")->fetchArray() !== false;
    }

    protected function createSchema(Connection $connection): void
    {
        $connection->exec('CREATE TABLE items (id INTEGER PRIMARY KEY)');
    }
}

final class BrokenSchema extends ItemsSchema
{
    protected function createSchema(Connection $connection): void
    {
        parent::createSchema($connection);
        throw new Error('Creation failed');
    }
}

final class ConflictingSchema extends ItemsSchema
{
    protected function createSchema(Connection $connection): void
    {
        parent::createSchema($connection);
        $connection->exec('INSERT OR ROLLBACK INTO items VALUES (1), (1)');
    }
}
