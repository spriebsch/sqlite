<?php declare(strict_types=1);

namespace spriebsch\sqlite;

use Exception;
use Fiber;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;

#[Medium]
#[CoversClass(SqliteSchema::class)]
#[CoversClass(SqliteConnection::class)]
final class ConcurrentInitializationTest extends TestCase
{
    public function test_only_one_connection_can_initialize_the_schema_at_a_time(): void
    {
        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(16)) . '.sqlite';

        try {
            $first = ConcurrentSchema::from(SqliteConnection::from($path));
            $second = ConcurrentSchema::from(SqliteConnection::from($path, 0));
            $initialization = new Fiber($first->createIfNotExists(...));
            $initialization->start();
            self::assertTrue($initialization->isSuspended());

            try {
                $second->createIfNotExists();
                self::fail('Expected the second writer to be locked out');
            } catch (Exception $exception) {
                self::assertStringContainsString('locked', $exception->getMessage());
            }

            $initialization->resume();
            $second->createIfNotExists();
            $db = SqliteConnection::from($path);
            self::assertSame([1], $db->query('SELECT count(*) FROM items')->fetchArray(SQLITE3_NUM));
        } finally {
            unset($initialization, $first, $second, $db);
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

final class ConcurrentSchema extends SqliteSchema
{
    protected function schemaExists(Connection $connection): bool
    {
        if (Fiber::getCurrent() !== null) {
            Fiber::suspend();
        }

        return $connection->query("SELECT 1 FROM sqlite_master WHERE name='items'")->fetchArray() !== false;
    }

    protected function createSchema(Connection $connection): void
    {
        $connection->exec('CREATE TABLE items (id INTEGER PRIMARY KEY)');
        $connection->exec('INSERT INTO items VALUES (1)');
    }
}
