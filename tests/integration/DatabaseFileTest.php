<?php declare(strict_types=1);

namespace spriebsch\sqlite;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Medium;
use PHPUnit\Framework\TestCase;

#[Medium]
#[CoversClass(SqliteConnection::class)]
final class DatabaseFileTest extends TestCase
{
    public function test_opens_lazily_and_persists_data_across_connections(): void
    {
        $path = sys_get_temp_dir() . '/' . bin2hex(random_bytes(16)) . '.sqlite';

        try {
            $db = SqliteConnection::from($path);
            self::assertSame($path, $db->database());
            self::assertFalse($db->isInMemoryDatabase());
            self::assertFileDoesNotExist($path);

            $db->exec('CREATE TABLE items (id INTEGER PRIMARY KEY)');
            $db->exec('INSERT INTO items VALUES (42)');
            unset($db);

            $result = SqliteConnection::from($path)->query('SELECT id FROM items');
            self::assertSame([42], $result->fetchArray(SQLITE3_NUM));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
