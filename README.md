# SQLite

A small PHP wrapper for lazy SQLite connections and transactional schema creation.
Requires PHP 8.3 or later in the PHP 8 series and `ext-sqlite3`.

```sh
composer require spriebsch/sqlite:^3.0
```

## Getting started

```php
<?php declare(strict_types=1);

use spriebsch\sqlite\Connection;
use spriebsch\sqlite\SqliteConnection;
use spriebsch\sqlite\SqliteSchema;

require __DIR__ . '/vendor/autoload.php';

final class NotesSchema extends SqliteSchema
{
    protected function schemaExists(Connection $connection): bool
    {
        $result = $connection->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='notes'");

        return $result->fetchArray() !== false;
    }

    protected function createSchema(Connection $connection): void
    {
        $connection->exec('CREATE TABLE notes (id INTEGER PRIMARY KEY, body TEXT NOT NULL)');
    }
}

$db = SqliteConnection::memory();
NotesSchema::from($db)->createIfNotExists();

$insert = $db->prepare('INSERT INTO notes (body) VALUES (:body)');
$insert->bindValue(':body', "O'Reilly", SQLITE3_TEXT);
$insert->execute();

$row = $db->query('SELECT body FROM notes ORDER BY id DESC LIMIT 1')->fetchArray(SQLITE3_ASSOC);
echo $row['body'];
```

For persistent storage, replace the connection line with
`$db = SqliteConnection::from(__DIR__ . '/var/notes.sqlite', busyTimeoutMs: 5000);`.
The first SQL operation creates missing parent directories and opens the file.
The default busy timeout is 10,000 milliseconds. Zero disables waiting for locks.
Bind binary values with `SQLITE3_BLOB` to preserve embedded null bytes.

## Initialization and failures

Call `createIfNotExists()` outside any transaction. It acquires a write reservation
with `BEGIN IMMEDIATE` before checking the schema, even when the schema already
exists. Concurrent callers may wait or receive a lock error. Use a writable
connection and keep both hooks short. Keep transaction control and changes to
journal mode outside the hooks.

The example checks for one table. For larger schemas, check all required objects
or a schema version. Handle incompatible versions explicitly in your application.
If a hook or commit fails, the wrapper attempts a rollback and rethrows the
original failure. Starting inside a caller transaction fails before the hooks run
and leaves that transaction to the caller.

Empty or whitespace-only SQL and negative timeouts raise `InvalidArgumentException`.
Directory creation failures and unexpected native false returns raise
`RuntimeException`. SQLite exceptions propagate to the caller.

## Upgrading from 2.x

- Load `vendor/autoload.php` through Composer. The generated `src/autoload.php` is gone.
- Replace `escapeString()` and interpolated values with prepared statements and
  `bindValue()` as shown above.
- Replace `connection()->busyTimeout(...)` with the `busyTimeoutMs` argument to
  `from()`. The wrapper owns the native handle. Use the SQLite3 extension directly
  if your application needs unrestricted handle access.
- Update custom `Connection` implementations to declare `exec(string $statement): true`
  and throw on failure. The interface no longer requires `escapeString()`.
- Create schema instances with `YourSchema::from($db)`. The protected constructor
  and `createIfNotExists()` are final. Move custom logic into `schemaExists()` and
  `createSchema()`. Remove manual transaction control from those hooks.
- The connection now prepares directories on first use. Check your file paths
  and directory permissions before upgrading.

## Development

Run these commands from the checkout with [PHP Devbox](https://github.com/spriebsch/php-devbox).

```sh
php-devbox composer install
php-devbox composer verify
```

Verification runs Composer validation, PHPUnit, PHPStan, unit line coverage and
Infection. The manual scripts under `concurrency-test/` use a scratch database in
`build/concurrency/`. Run `php-devbox php concurrency-test/setup.php` first.

Released under the [BSD 3-Clause License](LICENSE).
