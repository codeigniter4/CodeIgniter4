<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter 4 framework.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace CodeIgniter\Database;

use CodeIgniter\Database\Exceptions\DatabaseException;
use stdClass;

/**
 * @template TConnection
 * @template TResult
 *
 * @property-read string                $DBDriver
 * @property      false|object|resource $connID
 */
interface ConnectionInterface
{
    /**
     * Initializes the database connection/settings.
     *
     * @return void
     */
    public function initialize();

    /**
     * Connect to the database.
     *
     * @return false|TConnection
     */
    public function connect(bool $persistent = false);

    /**
     * Create a persistent database connection.
     *
     * @return false|TConnection
     */
    public function persistentConnect();

    /**
     * Keep or establish the connection if no queries have been sent for
     * a length of time exceeding the server's idle timeout.
     *
     * @return void
     */
    public function reconnect();

    /**
     * Returns the actual connection object. If both a 'read' and 'write'
     * connection has been specified, you can pass either term in to
     * get that connection. If you pass either alias in and only a single
     * connection is present, it must return the sole connection.
     *
     * @return false|TConnection
     */
    public function getConnection(?string $alias = null);

    /**
     * Select a specific database table to use.
     */
    public function setDatabase(string $databaseName): bool;

    /**
     * Returns the name of the current database being used.
     */
    public function getDatabase(): string;

    /**
     * Returns the last error encountered by this connection.
     * Must return this format: ['code' => string|int, 'message' => string]
     * intval(code) === 0 means "no error".
     *
     * @return array{code: int|string|null, message: string|null}
     */
    public function error(): array;

    /**
     * The name of the platform in use (MySQLi, mssql, etc)
     */
    public function getPlatform(): string;

    /**
     * Returns a string containing the version of the database being used.
     */
    public function getVersion(): string;

    /**
     * Orchestrates a query against the database. Queries must use
     * Database\Statement objects to store the query and build it.
     * This method works with the cache.
     *
     * Should automatically handle different connections for read/write
     * queries if needed.
     *
     * @param array<array-key, mixed>|string|null $binds
     *
     * @return BaseResult<TConnection, TResult>|bool|Query
     */
    public function query(string $sql, $binds = null): bool|object;

    /**
     * Performs a basic query against the database. No binding or caching
     * is performed, nor are transactions handled. Simply takes a raw
     * query string and returns the database-specific result id.
     *
     * @return false|TResult
     */
    public function simpleQuery(string $sql);

    /**
     * Checks whether this connection is inside an active CodeIgniter-managed transaction.
     */
    public function inTransaction(): bool;

    /**
     * Register a callback to run after the outermost transaction commits.
     *
     * @param callable(): void $callback
     */
    public function afterCommit(callable $callback): static;

    /**
     * Register a callback to run after the outermost transaction rolls back.
     *
     * @param callable(): void $callback
     */
    public function afterRollback(callable $callback): static;

    /**
     * Run the callback inside a transaction.
     *
     * @template TReturn
     *
     * @param callable(self): TReturn $callback
     * @param positive-int            $attempts
     * @param bool|null               $transException   Temporarily override transaction exception mode.
     * @param bool                    $resetTransStatus Reset transaction status before an outermost transaction starts.
     *
     * @return false|TReturn
     */
    public function transaction(
        callable $callback,
        int $attempts = 1,
        ?bool $transException = null,
        bool $resetTransStatus = false,
    ): mixed;

    /**
     * Returns an instance of the query builder for this connection.
     *
     * @param array<array-key, string>|string $tableName Table name.
     *
     * @return BaseBuilder Builder.
     */
    public function table($tableName);

    /**
     * Returns the last query's statement object.
     *
     * @return Query
     */
    public function getLastQuery();

    /**
     * "Smart" Escaping
     *
     * Escapes data based on type.
     * Sets boolean and null types.
     *
     * @param mixed $str
     *
     * @return ($str is array ? array<array-key, mixed> : float|int|string)
     */
    public function escape($str);

    /**
     * Allows for custom calls to the database engine that are not
     * supported through our database layer.
     *
     * @param mixed ...$params
     *
     * @return mixed
     */
    public function callFunction(string $functionName, ...$params);

    /**
     * Determines if the statement is a write-type query or not.
     *
     * @param string $sql
     */
    public function isWriteType($sql): bool;

    /**
     * Inserts the table prefix into a column or table name, optionally with an alias, and escapes its identifiers.
     *
     * Names with up to four segments (host, database, table, column) are accepted, such as:
     *
     * SELECT hostname.database.table.column AS c FROM hostname.database.table
     *
     * SELECT m.member_id, m.member_name FROM members AS m
     *
     * @param array<array-key, mixed>|int|string|TableName $item
     * @param bool                                         $prefixSingle       Prefix a table name with no segments?
     * @param bool|null                                    $protectIdentifiers Protect table or column names?
     * @param bool                                         $fieldExists        Supplied $item contains a column name?
     *
     * @return ($item is array ? array<array-key, mixed> : string)
     */
    public function protectIdentifiers($item, bool $prefixSingle = false, ?bool $protectIdentifiers = null, bool $fieldExists = true): array|string;

    /**
     * Returns the ID generated by the last insert query.
     */
    public function insertID(): int|string;

    /**
     * Returns an object with field data
     *
     * @return list<stdClass>
     */
    public function getFieldData(string $table): array;

    /**
     * Returns the exception of the last failed query when DBDebug is disabled,
     * or null if the last query succeeded.
     */
    public function getLastException(): ?DatabaseException;
}
