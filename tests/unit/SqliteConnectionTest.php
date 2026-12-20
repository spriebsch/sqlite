<?php declare(strict_types=1);

namespace spriebsch\sqlite;

use Exception;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Small;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use RuntimeException;
use SQLite3;

#[Small]
#[CoversClass(SqliteConnection::class)]
final class SqliteConnectionTest extends TestCase
{
    public function test_memory_database(): void
    {
        $db = SqliteConnection::memory();
        self::assertSame(':memory:', $db->database());
        self::assertTrue($db->isInMemoryDatabase());
        self::assertTrue(SqliteConnection::from(':memory:')->isInMemoryDatabase());
        self::assertFalse(SqliteConnection::from('db.sqlite')->isInMemoryDatabase());
    }

    public function test_binds_text_and_binary_values(): void
    {
        $db = SqliteConnection::memory();
        self::assertTrue($db->exec('CREATE TABLE items (name TEXT, data BLOB)'));
        $statement = $db->prepare('INSERT INTO items VALUES (:name, :data)');
        $statement->bindValue(':name', "O'Reilly", SQLITE3_TEXT);
        $statement->bindValue(':data', "a\0b", SQLITE3_BLOB);
        $statement->execute();

        self::assertSame(["O'Reilly", "a\0b"], $db->query('SELECT * FROM items')->fetchArray(SQLITE3_NUM));
    }

    public function test_reports_failure_to_create_directory(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Cannot create database directory ' . __FILE__);
        SqliteConnection::from(__FILE__ . '/db.sqlite')->exec('SELECT 1');
    }

    public function test_creates_missing_parent_directories_on_first_use(): void
    {
        $root = sys_get_temp_dir() . '/' . bin2hex(random_bytes(16));
        $path = $root . '/nested/db.sqlite';

        try {
            $db = SqliteConnection::from($path);
            self::assertDirectoryDoesNotExist($root);
            $db->exec('SELECT 1');
            self::assertFileExists($path);
            self::assertSame(0755 & ~umask(), fileperms(dirname($path)) & 0777);
        } finally {
            unset($db);
            if (is_file($path)) {
                unlink($path);
            }
            if (is_dir(dirname($path))) {
                rmdir(dirname($path));
            }
            if (is_dir($root)) {
                rmdir($root);
            }
        }
    }

    public function test_rejects_negative_timeout(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SqliteConnection::from(':memory:', -1);
    }

    public function test_busy_timeout_in_milliseconds(): void
    {
        self::assertSame([10000], SqliteConnection::memory()->query('PRAGMA busy_timeout')->fetchArray(SQLITE3_NUM));
        self::assertSame([0], SqliteConnection::from(':memory:', 0)->query('PRAGMA busy_timeout')->fetchArray(SQLITE3_NUM));
        self::assertSame([25], SqliteConnection::from(':memory:', 25)->query('PRAGMA busy_timeout')->fetchArray(SQLITE3_NUM));
    }

    /** @return iterable<string, array{string}> */
    public static function operations(): iterable
    {
        foreach (['exec', 'prepare', 'query'] as $method) {
            yield $method => [$method];
        }
    }

    /** @return iterable<string, array{string, string}> */
    public static function emptyStatements(): iterable
    {
        foreach (self::operations() as $method => $_) {
            yield "$method empty" => [$method, ''];
            yield "$method whitespace" => [$method, " \t\n"];
        }
    }

    #[DataProvider('emptyStatements')]
    public function test_rejects_empty_sql(string $method, string $sql): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('SQL must not be empty');
        SqliteConnection::from(__FILE__ . '/db.sqlite')->$method($sql);
    }

    #[DataProvider('operations')]
    public function test_reports_invalid_sql(string $method): void
    {
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('no such table');
        SqliteConnection::memory()->$method('SELECT * FROM missing');
    }

    #[DataProvider('operations')]
    public function test_translates_native_false_returns(string $method): void
    {
        $native = $this->createStub(SQLite3::class);
        $native->method($method)->willReturn(false);
        $db = SqliteConnection::memory();
        (new ReflectionProperty($db, 'connection'))->setValue($db, $native);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SQLite failed to ' . $method);
        $db->$method('SELECT 1');
    }
}
