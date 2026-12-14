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

namespace CodeIgniter\Database\Postgre;

use BackedEnum;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Database\TableName;
use ErrorException;
use Override;
use PgSql\Connection as PgSqlConnection;
use PgSql\Result as PgSqlResult;
use stdClass;
use Stringable;

/**
 * Connection for Postgre
 *
 * @extends BaseConnection<PgSqlConnection, PgSqlResult>
 */
class Connection extends BaseConnection
{
    /**
     * Database driver
     *
     * @var string
     */
    public $DBDriver = 'Postgre';

    /**
     * Database schema
     *
     * @var string
     */
    public $schema = 'public';

    /**
     * Identifier escape character
     *
     * @var list<string>|string
     */
    public $escapeChar = '"';

    /**
     * @var string|null
     */
    protected $connect_timeout;

    /**
     * @var string|null
     */
    protected $options;

    /**
     * @var string|null
     */
    protected $sslmode;

    /**
     * @var string|null
     */
    protected $service;

    /**
     * Last failed query result, used by error() to extract the SQLSTATE
     * via pg_result_error_field() without string parsing.
     */
    private ?PgSqlResult $lastFailedResult = null;

    /**
     * Checks whether the native database error represents a unique constraint violation.
     */
    #[Override]
    protected function isUniqueConstraintViolation(int|string $code, string $message): bool
    {
        return $code === '23505';
    }

    /**
     * Checks whether the native database error represents a foreign key constraint violation.
     */
    #[Override]
    protected function isForeignKeyConstraintViolation(int|string $code, string $message): bool
    {
        return $code === '23503';
    }

    /**
     * Checks whether the native database error represents a NOT NULL constraint violation.
     */
    #[Override]
    protected function isNotNullConstraintViolation(int|string $code, string $message): bool
    {
        return $code === '23502';
    }

    /**
     * Checks whether the native database error represents a CHECK constraint violation.
     */
    #[Override]
    protected function isCheckConstraintViolation(int|string $code, string $message): bool
    {
        return $code === '23514';
    }

    /**
     * Checks whether the native database error represents a constraint violation.
     */
    #[Override]
    protected function isConstraintViolation(int|string $code, string $message): bool
    {
        return is_string($code) && str_starts_with($code, '23');
    }

    /**
     * Checks whether the native database code represents a retryable transaction failure.
     */
    #[Override]
    protected function isRetryableTransactionErrorCode(int|string $code): bool
    {
        return in_array($code, ['40001', '40P01'], true);
    }

    /**
     * Connect to the database.
     */
    #[Override]
    public function connect(bool $persistent = false): false|PgSqlConnection
    {
        if ($this->DSN === null || $this->DSN === '') {
            $this->buildDSN();
        }

        // Convert DSN string
        // @TODO This format is for PDO_PGSQL.
        //      https://www.php.net/manual/en/ref.pdo-pgsql.connection.php
        //      Should deprecate?
        if (mb_strpos($this->DSN, 'pgsql:') === 0) {
            $this->convertDSN();
        }

        $this->connID = $persistent ? pg_pconnect($this->DSN) : pg_connect($this->DSN);

        if ($this->connID !== false) {
            if (
                $persistent
                && pg_connection_status($this->connID) === PGSQL_CONNECTION_BAD
                && pg_ping($this->connID) === false
            ) {
                $error = pg_last_error($this->connID);

                throw new DatabaseException($error);
            }

            if ($this->schema !== '') {
                $this->simpleQuery("SET search_path TO {$this->schema},public");
            }

            if ($this->setClientEncoding($this->charset) === false) {
                $error = pg_last_error($this->connID);

                throw new DatabaseException($error);
            }

            // Set session timezone if configured
            $timezoneOffset = $this->getSessionTimezone();
            if ($timezoneOffset !== null) {
                $this->simpleQuery("SET TIME ZONE '{$timezoneOffset}'");
            }
        }

        return $this->connID;
    }

    /**
     * Converts the DSN with semicolon syntax.
     */
    private function convertDSN(): void
    {
        // Strip pgsql
        $this->DSN = mb_substr($this->DSN, 6);

        // Convert semicolons to spaces in DSN format like:
        // pgsql:host=localhost;port=5432;dbname=database_name
        // https://www.php.net/manual/en/function.pg-connect.php
        $allowedParams = ['host', 'port', 'dbname', 'user', 'password', 'connect_timeout', 'options', 'sslmode', 'service'];

        $parameters = explode(';', $this->DSN);

        $output            = '';
        $previousParameter = '';

        foreach ($parameters as $parameter) {
            [$key, $value] = explode('=', $parameter, 2);
            if (in_array($key, $allowedParams, true)) {
                if ($previousParameter !== '') {
                    if (array_search($key, $allowedParams, true) < array_search($previousParameter, $allowedParams, true)) {
                        $output .= ';';
                    } else {
                        $output .= ' ';
                    }
                }
                $output .= $parameter;
                $previousParameter = $key;
            } else {
                $output .= ';' . $parameter;
            }
        }

        $this->DSN = $output;
    }

    #[Override]
    protected function _close()
    {
        pg_close($this->connID);
    }

    /**
     * Ping the database connection.
     */
    #[Override]
    protected function _ping(): bool
    {
        return pg_ping($this->connID);
    }

    /**
     * Select a specific database table to use.
     */
    #[Override]
    public function setDatabase(string $databaseName): bool
    {
        return false;
    }

    /**
     * Returns a string containing the version of the database being used.
     */
    #[Override]
    public function getVersion(): string
    {
        if (isset($this->dataCache['version'])) {
            return $this->dataCache['version'];
        }

        if (! $this->connID) {
            $this->initialize();
        }

        $pgVersion                  = pg_version($this->connID);
        $this->dataCache['version'] = isset($pgVersion['server']) ?
            (preg_match('/^(\d+\.\d+)/', $pgVersion['server'], $matches) ? $matches[1] : '') :
            '';

        return $this->dataCache['version'];
    }

    /**
     * Executes the query against the database.
     */
    #[Override]
    protected function execute(string $sql): false|PgSqlResult
    {
        $this->lastFailedResult = null;

        try {
            $sent = pg_send_query($this->connID, $sql);
        } catch (ErrorException $e) {
            $trace = array_slice($e->getTrace(), 2); // remove the call to error handler

            log_message('error', "{message}\nin {exFile} on line {exLine}.\n{trace}", [
                'message' => $e->getMessage(),
                'exFile'  => clean_path($e->getFile()),
                'exLine'  => $e->getLine(),
                'trace'   => render_backtrace($trace, $e->getFile(), $e->getLine()),
            ]);

            $exception = new DatabaseException($e->getMessage(), 0, $e);

            if ($this->DBDebug) {
                throw $exception;
            }

            $this->lastException = $exception;

            return false;
        }

        if ($sent === false) {
            return $this->handleConnectionError();
        }

        $result = pg_get_result($this->connID);

        if ($result === false) {
            return $this->handleConnectionError();
        }

        // Drain all results; return the last one (pg_query() semantics) or the first error.
        $lastResult   = $result;
        $failedResult = pg_result_status($result) === PGSQL_FATAL_ERROR ? $result : null;

        while (($next = pg_get_result($this->connID)) !== false) {
            $lastResult = $next;

            if (! $failedResult instanceof PgSqlResult && pg_result_status($next) === PGSQL_FATAL_ERROR) {
                $failedResult = $next;
            }
        }

        if ($failedResult instanceof PgSqlResult) {
            $sqlstate = (string) pg_result_error_field($failedResult, PGSQL_DIAG_SQLSTATE);
            $message  = (string) pg_result_error($failedResult);
            $trace    = debug_backtrace();
            $first    = array_shift($trace);
            $file     = $first['file'] ?? null;
            $line     = $first['line'] ?? null;

            $this->lastFailedResult = $failedResult;

            // Log only the first line; pg_result_error() appends "LINE N: ..." context.
            log_message('error', "{message}\nin {exFile} on line {exLine}.\n{trace}", [
                'message' => explode("\n", $message)[0],
                'exFile'  => $file === null ? '[internal function]' : clean_path($file),
                'exLine'  => $line ?? 0,
                'trace'   => render_backtrace($trace, $file, $line),
            ]);

            $exception = $this->createDatabaseException($message, $sqlstate);

            if ($this->DBDebug) {
                throw $exception;
            }

            $this->lastException = $exception;

            return false;
        }

        return $lastResult;
    }

    /**
     * Logs a connection-level error from pg_last_error(), stores or throws a
     * DatabaseException, and returns false.
     */
    private function handleConnectionError(): false
    {
        $message = pg_last_error($this->connID);
        $trace   = debug_backtrace();
        $first   = array_shift($trace);
        $file    = $first['file'] ?? null;
        $line    = $first['line'] ?? null;

        log_message('error', "{message}\nin {exFile} on line {exLine}.\n{trace}", [
            'message' => $message,
            'exFile'  => $file === null ? '[internal function]' : clean_path($file),
            'exLine'  => $line ?? 0,
            'trace'   => render_backtrace($trace, $file, $line),
        ]);

        $exception = new DatabaseException($message);

        if ($this->DBDebug) {
            throw $exception;
        }

        $this->lastException = $exception;

        return false;
    }

    /**
     * Get the prefix of the function to access the DB.
     */
    #[Override]
    protected function getDriverFunctionPrefix(): string
    {
        return 'pg_';
    }

    /**
     * Returns the total number of rows affected by this query.
     */
    #[Override]
    public function affectedRows(): int
    {
        if ($this->resultID === false) {
            return 0;
        }

        return pg_affected_rows($this->resultID);
    }

    #[Override]
    public function escape($str)
    {
        if (! $this->connID) {
            $this->initialize();
        }

        if ($str instanceof BackedEnum) {
            $str = $str->value;
        }

        if ($str instanceof Stringable) {
            if ($str instanceof RawSql) {
                return $str->__toString();
            }

            $str = (string) $str;
        }

        if (is_string($str)) {
            return pg_escape_literal($this->connID, $str);
        }

        if (is_bool($str)) {
            return $str ? 'TRUE' : 'FALSE';
        }

        return parent::escape($str);
    }

    #[Override]
    public function decodeBinary(mixed $value): string
    {
        return pg_unescape_bytea(parent::decodeBinary($value));
    }

    #[Override]
    protected function _escapeBinary(string $binary): string
    {
        return "decode('" . bin2hex($binary) . "', 'hex')";
    }

    /**
     * Platform-dependant string escape
     */
    #[Override]
    protected function _escapeString(string $str): string
    {
        if (! $this->connID) {
            $this->initialize();
        }

        return pg_escape_string($this->connID, $str);
    }

    #[Override]
    protected function _listTables(bool $prefixLimit = false, ?string $tableName = null): string
    {
        $sql = 'SELECT "table_name" FROM "information_schema"."tables" WHERE "table_schema" = \'' . $this->schema . "'";

        if ($tableName !== null) {
            return $sql . ' AND "table_name" LIKE ' . $this->escape($tableName);
        }

        if ($prefixLimit && $this->DBPrefix !== '') {
            return $sql . ' AND "table_name" LIKE \''
                . $this->escapeLikeString($this->DBPrefix) . "%' "
                . sprintf($this->likeEscapeStr, $this->likeEscapeChar);
        }

        return $sql;
    }

    #[Override]
    protected function _listColumns($table = ''): string
    {
        if ($table instanceof TableName) {
            $tableName = $this->escape($table->getActualTableName());
        } else {
            $tableName = $this->escape($this->DBPrefix . strtolower($table));
        }

        return 'SELECT "column_name"
			FROM "information_schema"."columns"
			WHERE LOWER("table_name") = ' . $tableName
                . ' ORDER BY "ordinal_position"';
    }

    /**
     * @throws DatabaseException
     */
    #[Override]
    protected function _fieldData(string $table): array
    {
        $sql = 'SELECT "column_name", "data_type", "character_maximum_length", "numeric_precision", "column_default",  "is_nullable"
            FROM "information_schema"."columns"
            WHERE LOWER("table_name") = '
                . $this->escape(strtolower($table))
                . ' ORDER BY "ordinal_position"';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetFieldData'));
        }
        $query = $query->getResultObject();

        $retVal = [];

        for ($i = 0, $c = count($query); $i < $c; $i++) {
            $retVal[$i] = new stdClass();

            $retVal[$i]->name       = $query[$i]->column_name;
            $retVal[$i]->type       = $query[$i]->data_type;
            $retVal[$i]->max_length = $query[$i]->character_maximum_length > 0 ? $query[$i]->character_maximum_length : $query[$i]->numeric_precision;
            $retVal[$i]->nullable   = $query[$i]->is_nullable === 'YES';
            $retVal[$i]->default    = $query[$i]->column_default;
        }

        return $retVal;
    }

    /**
     * @throws DatabaseException
     */
    #[Override]
    protected function _indexData(string $table): array
    {
        $sql = 'SELECT "indexname", "indexdef"
			FROM "pg_indexes"
			WHERE LOWER("tablename") = ' . $this->escape(strtolower($table)) . '
			AND "schemaname" = ' . $this->escape('public');

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetIndexData'));
        }
        $query = $query->getResultObject();

        $retVal = [];

        foreach ($query as $row) {
            $obj         = new stdClass();
            $obj->name   = $row->indexname;
            $_fields     = explode(',', preg_replace('/^.*\((.+?)\)$/', '$1', trim($row->indexdef)));
            $obj->fields = array_map(trim(...), $_fields);

            if (str_starts_with($row->indexdef, 'CREATE UNIQUE INDEX pk')) {
                $obj->type = 'PRIMARY';
            } else {
                $obj->type = (str_starts_with($row->indexdef, 'CREATE UNIQUE')) ? 'UNIQUE' : 'INDEX';
            }

            $retVal[$obj->name] = $obj;
        }

        return $retVal;
    }

    /**
     * @throws DatabaseException
     */
    #[Override]
    protected function _foreignKeyData(string $table): array
    {
        $sql = 'SELECT c.constraint_name,
                x.table_name,
                x.column_name,
                y.table_name as foreign_table_name,
                y.column_name as foreign_column_name,
                c.delete_rule,
                c.update_rule,
                c.match_option
                FROM information_schema.referential_constraints c
                JOIN information_schema.key_column_usage x
                    on x.constraint_name = c.constraint_name
                JOIN information_schema.key_column_usage y
                    on y.ordinal_position = x.position_in_unique_constraint
                    and y.constraint_name = c.unique_constraint_name
                WHERE x.table_name = ' . $this->escape($table) .
                'order by c.constraint_name, x.ordinal_position';

        if (($query = $this->query($sql)) === false) {
            throw new DatabaseException(lang('Database.failGetForeignKeyData'));
        }

        $query   = $query->getResultObject();
        $indexes = [];

        foreach ($query as $row) {
            $indexes[$row->constraint_name]['constraint_name']       = $row->constraint_name;
            $indexes[$row->constraint_name]['table_name']            = $table;
            $indexes[$row->constraint_name]['column_name'][]         = $row->column_name;
            $indexes[$row->constraint_name]['foreign_table_name']    = $row->foreign_table_name;
            $indexes[$row->constraint_name]['foreign_column_name'][] = $row->foreign_column_name;
            $indexes[$row->constraint_name]['on_delete']             = $row->delete_rule;
            $indexes[$row->constraint_name]['on_update']             = $row->update_rule;
            $indexes[$row->constraint_name]['match']                 = $row->match_option;
        }

        return $this->foreignKeyDataToObjects($indexes);
    }

    /**
     * Returns platform-specific SQL to disable foreign key checks.
     *
     * @return string
     */
    #[Override]
    protected function _disableForeignKeyChecks()
    {
        return 'SET CONSTRAINTS ALL DEFERRED';
    }

    /**
     * Returns platform-specific SQL to enable foreign key checks.
     *
     * @return string
     */
    #[Override]
    protected function _enableForeignKeyChecks()
    {
        return 'SET CONSTRAINTS ALL IMMEDIATE;';
    }

    /**
     * Returns the last error code and message.
     * Must return this format: ['code' => string|int, 'message' => string]
     * intval(code) === 0 means "no error".
     *
     * @return array{code: int|string|null, message: string|null}
     */
    #[Override]
    public function error(): array
    {
        if ($this->lastFailedResult instanceof PgSqlResult) {
            return [
                'code'    => (string) pg_result_error_field($this->lastFailedResult, PGSQL_DIAG_SQLSTATE),
                'message' => (string) pg_result_error($this->lastFailedResult),
            ];
        }

        // Fallback for connection-level errors: no SQLSTATE outside a result resource.
        $message = pg_last_error($this->connID);

        return [
            'code'    => $message !== '' ? '08006' : 0,
            'message' => $message,
        ];
    }

    #[Override]
    public function insertID(): int|string
    {
        $v = pg_version($this->connID);
        // 'server' key is only available since PostgreSQL 7.4
        $v = explode(' ', $v['server'])[0] ?? 0;

        $table  = func_num_args() > 0 ? func_get_arg(0) : null;
        $column = func_num_args() > 1 ? func_get_arg(1) : null;

        if ($table === null && $v >= '8.1') {
            $sql = 'SELECT LASTVAL() AS ins_id';
        } elseif ($table !== null) {
            if ($column !== null && $v >= '8.0') {
                $sql   = 'SELECT pg_get_serial_sequence(' . $this->escape($table) . ', ' . $this->escape($column) . ') AS seq';
                $query = $this->query($sql);
                $query = $query->getRow();
                $seq   = $query->seq;
            } else {
                // seq_name passed in table parameter
                $seq = $table;
            }

            $sql = 'SELECT CURRVAL(' . $this->escape($seq) . ') AS ins_id';
        } else {
            $oid = pg_last_oid($this->resultID);

            return $oid === false ? 0 : $oid;
        }

        $query = $this->query($sql);
        $query = $query->getRow();

        return (int) $query->ins_id;
    }

    /**
     * Build a DSN from the provided parameters
     *
     * @return void
     */
    protected function buildDSN()
    {
        if ($this->DSN !== '') {
            $this->DSN = '';
        }

        // If UNIX sockets are used, we shouldn't set a port
        if (str_contains($this->hostname, '/')) {
            $this->port = '';
        }

        if ($this->hostname !== '') {
            $this->DSN = "host={$this->hostname} ";
        }

        // ctype_digit only accepts strings
        $port = (string) $this->port;

        if ($port !== '' && ctype_digit($port)) {
            $this->DSN .= "port={$port} ";
        }

        if ($this->username !== '') {
            $this->DSN .= "user={$this->username} ";

            // An empty password is valid!
            // password must be set to null to ignore it.
            if ($this->password !== null) {
                $this->DSN .= "password='{$this->password}' ";
            }
        }

        if ($this->database !== '') {
            $this->DSN .= "dbname={$this->database} ";
        }

        // We don't have these options as elements in our standard configuration
        // array, but they might be set by parse_url() if the configuration was
        // provided via string> Example:
        //
        // Postgre://username:password@localhost:5432/database?connect_timeout=5&sslmode=1
        foreach (['connect_timeout', 'options', 'sslmode', 'service'] as $key) {
            if (isset($this->{$key}) && is_string($this->{$key}) && $this->{$key} !== '') {
                $this->DSN .= "{$key}='{$this->{$key}}' ";
            }
        }

        $this->DSN = rtrim($this->DSN);
    }

    /**
     * Set client encoding
     */
    protected function setClientEncoding(string $charset): bool
    {
        return pg_set_client_encoding($this->connID, $charset) === 0;
    }

    /**
     * Executes a transaction control command (BEGIN, COMMIT, ROLLBACK).
     *
     * Captures the result resource so SQLSTATE is available via error(),
     * resets $lastFailedResult to prevent stale state, and wraps any
     * ErrorException into a DatabaseException for consistent error semantics.
     */
    private function executeTransactionCommand(string $sql): bool
    {
        $this->lastFailedResult = null;

        try {
            $result = pg_query($this->connID, $sql);
        } catch (ErrorException $e) {
            $this->lastException = new DatabaseException($e->getMessage(), 0, $e);

            return false;
        }

        if ($result === false) {
            // Connection-level failure: no result resource, SQLSTATE unavailable.
            // error() will fall back to pg_last_error() with code '08006'.
            return false;
        }

        if (pg_result_status($result) === PGSQL_FATAL_ERROR) {
            $this->lastFailedResult = $result;

            $sqlstate            = (string) pg_result_error_field($result, PGSQL_DIAG_SQLSTATE);
            $message             = (string) pg_result_error($result);
            $this->lastException = new DatabaseException($message, $sqlstate);

            return false;
        }

        return true;
    }

    /**
     * Begin Transaction
     */
    #[Override]
    protected function _transBegin(): bool
    {
        return $this->executeTransactionCommand('BEGIN');
    }

    #[Override]
    protected function _transCommit(): bool
    {
        return $this->executeTransactionCommand('COMMIT');
    }

    #[Override]
    protected function _transRollback(): bool
    {
        return $this->executeTransactionCommand('ROLLBACK');
    }
}
