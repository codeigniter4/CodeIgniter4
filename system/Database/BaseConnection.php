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

use BackedEnum;
use Closure;
use CodeIgniter\Database\Exceptions\CheckConstraintViolationException;
use CodeIgniter\Database\Exceptions\ConstraintViolationException;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\Exceptions\ForeignKeyConstraintViolationException;
use CodeIgniter\Database\Exceptions\NotNullConstraintViolationException;
use CodeIgniter\Database\Exceptions\RetryableTransactionException;
use CodeIgniter\Database\Exceptions\UniqueConstraintViolationException;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\I18n\Time;
use Exception;
use Override;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionType;
use ReflectionUnionType;
use SensitiveParameter;
use stdClass;
use Stringable;
use Throwable;

/**
 * @property-read list<string>                    $aliasedTables
 * @property-read string                          $charset
 * @property-read bool                            $compress
 * @property-read float                           $connectDuration
 * @property-read float                           $connectTime
 * @property-read string                          $database
 * @property-read array<string, string>           $dateFormat
 * @property-read string                          $DBCollat
 * @property-read bool                            $DBDebug
 * @property-read string                          $DBDriver
 * @property-read string                          $DBPrefix
 * @property-read string                          $DSN
 * @property-read array<string, bool|string>|bool $encrypt
 * @property-read list<array<string, mixed>>      $failover
 * @property-read string                          $hostname
 * @property-read Query                           $lastQuery
 * @property-read string                          $password
 * @property-read bool                            $pConnect
 * @property-read int|string                      $port
 * @property-read bool                            $pretend
 * @property-read string                          $queryClass
 * @property-read list<string>                    $reservedIdentifiers
 * @property-read string                          $subdriver
 * @property-read string                          $swapPre
 * @property-read int                             $transDepth
 * @property-read bool                            $transFailure
 * @property-read bool                            $transStatus
 * @property-read string                          $username
 *
 * @template TConnection
 * @template TResult
 *
 * @implements ConnectionInterface<TConnection, TResult>
 */
abstract class BaseConnection implements ConnectionInterface
{
    /**
     * Connection properties reset between Worker Mode requests.
     *
     * @var list<string>
     */
    private const array WORKER_MODE_STATE = [
        'transEnabled',
        'transStrict',
        'transException',
        'transFailure',
        'pretend',
        'aliasedTables',
        'protectIdentifiers',
        'dataCache',
        'DBPrefix',
    ];

    /**
     * Cached builtin type names per class/property.
     *
     * @var array<class-string, array<string, list<string>>>
     */
    private static array $propertyBuiltinTypesCache = [];

    /**
     * Data Source Name / Connect string
     *
     * @var string
     */
    protected $DSN;

    /**
     * Database port
     *
     * @var int|string
     */
    protected $port = '';

    /**
     * @var string
     */
    protected $hostname;

    /**
     * @var string
     */
    protected $username;

    /**
     * @var string
     */
    protected $password;

    /**
     * Database name
     *
     * @var string
     */
    protected $database;

    /**
     * Database driver
     *
     * @var string
     */
    protected $DBDriver = 'MySQLi';

    /**
     * @used-by CI_DB_pdo_driver
     *
     * @var string
     */
    protected $subdriver;

    /**
     * Table prefix
     *
     * @var string
     */
    protected $DBPrefix = '';

    /**
     * Persistent connection flag
     *
     * @var bool
     */
    protected $pConnect = false;

    /**
     * Whether to throw Exception or not when an error occurs.
     *
     * @var bool
     */
    protected $DBDebug = true;

    /**
     * Character set
     *
     * This value must be updated by Config\Database if the driver use it.
     *
     * @var string
     */
    protected $charset = '';

    /**
     * Collation
     *
     * This value must be updated by Config\Database if the driver use it.
     *
     * @var string
     */
    protected $DBCollat = '';

    /**
     * Database session timezone
     *
     * false    = Don't set timezone (default, backward compatible)
     * true     = Automatically sync with app timezone
     * string   = Specific timezone (offset or named timezone)
     *
     * Named timezones (e.g., 'America/New_York') will be automatically
     * converted to offsets (e.g., '-05:00') for database compatibility.
     *
     * @var bool|string
     */
    protected $timezone = false;

    /**
     * Swap Prefix
     *
     * @var string
     */
    protected $swapPre = '';

    /**
     * Encryption flag/data
     *
     * @var array<string, bool|string>|bool
     */
    protected $encrypt = false;

    /**
     * Compression flag
     *
     * @var bool
     */
    protected $compress = false;

    /**
     * Settings for a failover connection.
     *
     * @var list<array<string, mixed>>
     */
    protected $failover = [];

    /**
     * The last query object that was executed
     * on this connection.
     *
     * @var Query|null
     */
    protected $lastQuery;

    /**
     * The exception that would have been thrown on the last failed query
     * if DBDebug were enabled. Null when the last query succeeded or when
     * DBDebug is true (in which case the exception is thrown directly and
     * this property is never set).
     */
    protected ?DatabaseException $lastException = null;

    /**
     * The first database exception that caused the current transaction to fail.
     */
    protected ?DatabaseException $transFailureException = null;

    /**
     * Connection ID
     *
     * @var false|TConnection
     */
    public $connID = false;

    /**
     * @var false|TResult
     */
    public $resultID = false;

    /**
     * Protect identifiers flag
     *
     * @var bool
     */
    public $protectIdentifiers = true;

    /**
     * List of reserved identifiers
     *
     * Identifiers that must NOT be escaped.
     *
     * @var list<string>
     */
    protected $reservedIdentifiers = ['*'];

    /**
     * Identifier escape character
     *
     * @var list<string>|string
     */
    public $escapeChar = '"';

    /**
     * ESCAPE statement string
     *
     * @var string
     */
    public $likeEscapeStr = " ESCAPE '%s' ";

    /**
     * ESCAPE character
     *
     * @var string
     */
    public $likeEscapeChar = '!';

    /**
     * RegExp used to escape identifiers
     *
     * @var list<string>
     */
    protected $pregEscapeChar = [];

    /**
     * @var array<string, mixed>
     */
    public $dataCache = [];

    /**
     * Microtime when connection was made
     *
     * @var float
     */
    protected $connectTime = 0.0;

    /**
     * How long it took to establish connection.
     *
     * @var float
     */
    protected $connectDuration = 0.0;

    /**
     * If true, no queries will actually be
     * run against the database.
     *
     * @var bool
     */
    protected $pretend = false;

    /**
     * Transaction enabled flag
     *
     * @var bool
     */
    public $transEnabled = true;

    /**
     * Strict transaction mode flag
     *
     * @var bool
     */
    public $transStrict = true;

    /**
     * Transaction depth level
     *
     * @var int
     */
    protected $transDepth = 0;

    /**
     * Transaction status flag
     *
     * Used with transactions to determine if a rollback should occur.
     *
     * @var bool
     */
    protected $transStatus = true;

    /**
     * Transaction failure flag
     *
     * Used with transactions to determine if a transaction has failed.
     *
     * @var bool
     */
    protected $transFailure = false;

    /**
     * Whether to throw exceptions during transaction
     */
    protected bool $transException = false;

    /**
     * Callbacks to run after the outermost transaction commits.
     *
     * @var list<callable(): void>
     */
    protected array $transCommitCallbacks = [];

    /**
     * Callbacks to run after the outermost transaction rolls back.
     *
     * @var list<callable(): void>
     */
    protected array $transRollbackCallbacks = [];

    /**
     * Array of table aliases.
     *
     * @var list<string>
     */
    protected $aliasedTables = [];

    /**
     * Initial values of per-request runtime state properties captured right
     * after construction, used by resetForWorkerMode().
     *
     * @var array<string, mixed>
     */
    private array $workerModeInitialState = [];

    /**
     * @var string
     */
    protected $queryClass = Query::class;

    /**
     * Default Date/Time formats
     *
     * @var array<string, string>
     */
    protected array $dateFormat = [
        'date'        => 'Y-m-d',
        'datetime'    => 'Y-m-d H:i:s',
        'datetime-ms' => 'Y-m-d H:i:s.v',
        'datetime-us' => 'Y-m-d H:i:s.u',
        'time'        => 'H:i:s',
    ];

    /**
     * @param array<string, mixed> $params
     */
    public function __construct(#[SensitiveParameter] array $params)
    {
        if (isset($params['dateFormat'])) {
            $this->dateFormat = array_merge($this->dateFormat, $params['dateFormat']);
            unset($params['dateFormat']);
        }

        $typedPropertyTypes = $this->getBuiltinPropertyTypesMap(array_keys($params));

        foreach ($params as $key => $value) {
            if (property_exists($this, $key)) {
                $this->{$key} = $this->castScalarValueForTypedProperty(
                    $value,
                    $typedPropertyTypes[$key] ?? [],
                );
            }
        }

        $queryClass = str_replace('Connection', 'Query', static::class);

        if (class_exists($queryClass)) {
            $this->queryClass = $queryClass;
        }

        foreach (self::WORKER_MODE_STATE as $property) {
            $this->workerModeInitialState[$property] = $this->{$property};
        }

        if ($this->failover !== []) {
            // If there is a failover database, connect now to do failover.
            // Otherwise, Query Builder creates SQL statement with the main database config
            // (DBPrefix) even when the main database is down.
            $this->initialize();
        }
    }

    /**
     * Some config values (especially env overrides without clear source type)
     * can still reach us as strings. Coerce them for typed properties to keep
     * strict typing compatible.
     *
     * @param list<string> $types
     */
    private function castScalarValueForTypedProperty(mixed $value, array $types): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        if ($types === [] || in_array('string', $types, true) || in_array('mixed', $types, true)) {
            return $value;
        }

        $trimmedValue = trim($value);

        if (in_array('null', $types, true) && strtolower($trimmedValue) === 'null') {
            return null;
        }

        if (in_array('int', $types, true) && preg_match('/^[+-]?\d+$/', $trimmedValue) === 1) {
            return (int) $trimmedValue;
        }

        if (in_array('float', $types, true) && is_numeric($trimmedValue)) {
            return (float) $trimmedValue;
        }

        if (in_array('bool', $types, true) || in_array('false', $types, true) || in_array('true', $types, true)) {
            $boolValue = filter_var($trimmedValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

            if ($boolValue !== null) {
                if (in_array('bool', $types, true)) {
                    return $boolValue;
                }

                if ($boolValue === false && in_array('false', $types, true)) {
                    return false;
                }

                if ($boolValue === true && in_array('true', $types, true)) {
                    return true;
                }
            }
        }

        return $value;
    }

    /**
     * @param list<string> $properties
     *
     * @return array<string, list<string>>
     */
    private function getBuiltinPropertyTypesMap(array $properties): array
    {
        $className = static::class;
        $requested = array_fill_keys($properties, true);

        self::$propertyBuiltinTypesCache[$className] ??= [];

        // Fill only the properties requested by this call that are not cached yet.
        $missing = array_diff_key($requested, self::$propertyBuiltinTypesCache[$className]);

        if ($missing !== []) {
            $reflection = new ReflectionClass($className);

            foreach ($reflection->getProperties() as $property) {
                $propertyName = $property->getName();

                if (! isset($missing[$propertyName])) {
                    continue;
                }

                $type = $property->getType();

                if (! $type instanceof ReflectionType) {
                    self::$propertyBuiltinTypesCache[$className][$propertyName] = [];

                    continue;
                }

                $namedTypes   = $type instanceof ReflectionUnionType ? $type->getTypes() : [$type];
                $builtinTypes = [];

                foreach ($namedTypes as $namedType) {
                    if (! $namedType instanceof ReflectionNamedType || ! $namedType->isBuiltin()) {
                        continue;
                    }

                    $builtinTypes[] = $namedType->getName();
                }

                if ($type->allowsNull() && ! in_array('null', $builtinTypes, true)) {
                    $builtinTypes[] = 'null';
                }

                self::$propertyBuiltinTypesCache[$className][$propertyName] = $builtinTypes;
            }

            // Untyped or unresolved properties are cached as empty to avoid re-reflecting them.
            foreach (array_keys($missing) as $propertyName) {
                self::$propertyBuiltinTypesCache[$className][$propertyName] ??= [];
            }
        }

        $typedProperties = [];

        foreach ($properties as $property) {
            $typedProperties[$property] = self::$propertyBuiltinTypesCache[$className][$property] ?? [];
        }

        return $typedProperties;
    }

    /**
     * Initializes the database connection/settings.
     *
     * @return void
     *
     * @throws DatabaseException
     */
    #[Override]
    public function initialize()
    {
        /* If an established connection is available, then there's
         * no need to connect and select the database.
         *
         * Depending on the database driver, connID can be either
         * boolean TRUE, a resource or an object.
         */
        if ($this->connID) {
            return;
        }

        $this->connectTime = microtime(true);
        $connectionErrors  = [];

        try {
            // Connect to the database and set the connection ID
            $this->connID = $this->connect($this->pConnect);
        } catch (Throwable $e) {
            $this->connID       = false;
            $connectionErrors[] = sprintf(
                'Main connection [%s]: %s',
                $this->DBDriver,
                $e->getMessage(),
            );
            log_message('error', 'Error connecting to the database: ' . $e);
        }

        // No connection resource? Check if there is a failover else throw an error
        if (! $this->connID) {
            // Check if there is a failover set
            if (is_array($this->failover) && $this->failover !== []) {
                // Go over all the failovers
                foreach ($this->failover as $index => $failover) {
                    $typedPropertyTypes = $this->getBuiltinPropertyTypesMap(array_keys($failover));

                    // Replace the current settings with those of the failover
                    foreach ($failover as $key => $val) {
                        if (property_exists($this, $key)) {
                            $this->{$key} = $this->castScalarValueForTypedProperty(
                                $val,
                                $typedPropertyTypes[$key] ?? [],
                            );

                            if (array_key_exists($key, $this->workerModeInitialState)) {
                                $this->workerModeInitialState[$key] = $this->{$key};
                            }
                        }
                    }

                    try {
                        // Try to connect
                        $this->connID = $this->connect($this->pConnect);
                    } catch (Throwable $e) {
                        $connectionErrors[] = sprintf(
                            'Failover #%d [%s]: %s',
                            ++$index,
                            $this->DBDriver,
                            $e->getMessage(),
                        );
                        log_message('error', 'Error connecting to the database: ' . $e);
                    }

                    // If a connection is made break the foreach loop
                    if ($this->connID) {
                        break;
                    }
                }
            }

            // We still don't have a connection?
            if (! $this->connID) {
                throw new DatabaseException(sprintf(
                    'Unable to connect to the database.%s%s',
                    PHP_EOL,
                    implode(PHP_EOL, $connectionErrors),
                ));
            }
        }

        $this->connectDuration = microtime(true) - $this->connectTime;
    }

    /**
     * Close the database connection.
     *
     * @return void
     */
    public function close()
    {
        if ($this->connID) {
            $this->_close();
            $this->connID = false;
        }
    }

    /**
     * Keep or establish the connection if no queries have been sent for
     * a length of time exceeding the server's idle timeout.
     *
     * A replaced socket is not in the transaction that was open on the old
     * one. The server has already rolled that work back. Clear the depth and
     * mark the transaction failed before opening the new connection, so a
     * failed reconnect cannot still report success.
     *
     * @return void
     */
    #[Override]
    public function reconnect()
    {
        if ($this->ping() === false) {
            $lostTransaction = $this->transDepth > 0;

            $this->close();

            if ($lostTransaction) {
                $this->abandonLostTransaction();
            }

            $this->initialize();
        }
    }

    /**
     * The socket that owned the transaction is already closed.
     *
     * Drivers that keep transaction state in PHP, rather than only on the
     * server, must override this.
     */
    protected function abandonLostTransaction(): void
    {
        $this->transDepth  = 0;
        $this->transStatus = false;
    }

    /**
     * Platform dependent way method for closing the connection.
     *
     * @return void
     */
    abstract protected function _close();

    /**
     * Check if the connection is still alive.
     */
    public function ping(): bool
    {
        if ($this->connID === false) {
            return false;
        }

        return $this->_ping();
    }

    /**
     * Driver-specific ping implementation.
     */
    protected function _ping(): bool
    {
        try {
            $result = $this->simpleQuery('SELECT 1');

            return $result !== false;
        } catch (DatabaseException) {
            return false;
        }
    }

    /**
     * Create a persistent database connection.
     *
     * @return false|TConnection
     */
    #[Override]
    public function persistentConnect()
    {
        return $this->connect(true);
    }

    /**
     * Returns the actual connection object. If both a 'read' and 'write'
     * connection has been specified, you can pass either term in to
     * get that connection. If you pass either alias in and only a single
     * connection is present, it must return the sole connection.
     *
     * @return false|TConnection
     */
    #[Override]
    public function getConnection(?string $alias = null)
    {
        // @todo work with read/write connections
        return $this->connID;
    }

    /**
     * Returns the name of the current database being used.
     */
    #[Override]
    public function getDatabase(): string
    {
        return is_string($this->database) ? $this->database : '';
    }

    /**
     * Set DB Prefix
     *
     * Set's the DB Prefix to something new without needing to reconnect
     *
     * @param string $prefix The prefix
     */
    public function setPrefix(string $prefix = ''): string
    {
        return $this->DBPrefix = $prefix;
    }

    /**
     * Returns the database prefix.
     */
    public function getPrefix(): string
    {
        return $this->DBPrefix;
    }

    /**
     * The name of the platform in use (MySQLi, Postgre, SQLite3, OCI8, etc)
     */
    #[Override]
    public function getPlatform(): string
    {
        return $this->DBDriver;
    }

    /**
     * Sets the Table Aliases to use. These are typically
     * collected during use of the Builder, and set here
     * so queries are built correctly.
     *
     * @param list<string> $aliases
     *
     * @return $this
     */
    public function setAliasedTables(array $aliases)
    {
        $this->aliasedTables = $aliases;

        return $this;
    }

    /**
     * Add a table alias to our list.
     *
     * @return $this
     */
    public function addTableAlias(string $alias)
    {
        if ($alias === '') {
            return $this;
        }

        if (! in_array($alias, $this->aliasedTables, true)) {
            $this->aliasedTables[] = $alias;
        }

        return $this;
    }

    /**
     * Executes the query against the database.
     *
     * @return false|TResult
     */
    abstract protected function execute(string $sql);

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
     *
     * @todo BC set $queryClass default as null in 4.1
     */
    #[Override]
    public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = ''): bool|object
    {
        $queryClass = $queryClass !== '' && $queryClass !== '0' ? $queryClass : $this->queryClass;

        if ($this->connID === false) {
            $this->initialize();
        }

        /** @var Query $query */
        $query = new $queryClass($this);

        $query->setQuery($sql, $binds, $setEscapeFlags);

        if ($this->swapPre !== '' && $this->DBPrefix !== '') {
            $query->swapPrefix($this->DBPrefix, $this->swapPre);
        }

        $startTime = microtime(true);

        // Always save the last query so we can use
        // the getLastQuery() method.
        $this->lastQuery = $query;

        // If $pretend is true, then we just want to return
        // the actual query object here. There won't be
        // any results to return.
        if ($this->pretend) {
            $query->setDuration($startTime);

            return $query;
        }

        // Run the query for real
        try {
            $exception           = null;
            $this->lastException = null;
            $this->resultID      = $this->simpleQuery($query->getQuery());
        } catch (DatabaseException $exception) {
            $this->resultID = false;
        }

        if ($this->resultID === false) {
            $query->setDuration($startTime, $startTime);

            // This will trigger a rollback if transactions are being used
            $this->handleTransStatus($exception ?? $this->lastException);

            if (
                $this->DBDebug
                && (
                    // Not in transactions
                    $this->transDepth === 0
                    // In transactions, do not throw exception by default.
                    || $this->transException
                )
            ) {
                // We call this function in order to roll-back queries
                // if transactions are enabled. If we don't call this here
                // the error message will trigger an exit, causing the
                // transactions to remain in limbo.
                while ($this->transDepth !== 0) {
                    $transDepth = $this->transDepth;
                    $this->transComplete();

                    if ($transDepth === $this->transDepth) {
                        log_message('error', 'Database: Failure during an automated transaction commit/rollback!');
                        break;
                    }
                }

                // Let others do something with this query.
                Events::trigger('DBQuery', $query);

                if ($exception instanceof DatabaseException) {
                    throw $exception;
                }

                return false;
            }

            // Let others do something with this query.
            Events::trigger('DBQuery', $query);

            return false;
        }

        $query->setDuration($startTime);

        // Let others do something with this query
        Events::trigger('DBQuery', $query);

        // resultID is not false, so it must be successful
        if ($this->isWriteType($sql)) {
            return true;
        }

        // query is not write-type, so it must be read-type query; return QueryResult
        $resultClass = str_replace('Connection', 'Result', static::class);

        return new $resultClass($this->connID, $this->resultID);
    }

    /**
     * Performs a basic query against the database. No binding or caching
     * is performed, nor are transactions handled. Simply takes a raw
     * query string and returns the database-specific result id.
     *
     * @return false|TResult
     */
    #[Override]
    public function simpleQuery(string $sql)
    {
        if ($this->connID === false) {
            $this->initialize();
        }

        return $this->execute($sql);
    }

    /**
     * Disable Transactions
     *
     * This permits transactions to be disabled at run-time.
     *
     * @return void
     */
    public function transOff()
    {
        $this->transEnabled = false;
    }

    /**
     * Enable/disable Transaction Strict Mode
     *
     * When strict mode is enabled, if you are running multiple groups of
     * transactions, if one group fails all subsequent groups will be
     * rolled back.
     *
     * If strict mode is disabled, each group is treated autonomously,
     * meaning a failure of one group will not affect any others
     *
     * @param bool $mode = true
     *
     * @return $this
     */
    public function transStrict(bool $mode = true)
    {
        $this->transStrict = $mode;

        return $this;
    }

    /**
     * Start Transaction
     */
    public function transStart(bool $testMode = false): bool
    {
        if (! $this->transEnabled) {
            return false;
        }

        return $this->transBegin($testMode);
    }

    /**
     * If set to true, exceptions are thrown during transactions.
     *
     * @return $this
     */
    public function transException(bool $transException)
    {
        $this->transException = $transException;

        return $this;
    }

    /**
     * Complete Transaction
     */
    public function transComplete(): bool
    {
        if (! $this->transEnabled) {
            return false;
        }

        // A failed query sets transStatus to false
        if ($this->transStatus === false || $this->transFailure === true) {
            try {
                $this->transRollback();
            } finally {
                // Non-strict mode treats each outermost transaction independently
                if ($this->transStrict === false) {
                    $this->transStatus = true;

                    // transFailure marks the outer rollback so that transStatus() can still reset here
                    if ($this->transDepth > 0) {
                        $this->transFailure = true;
                    }
                }
            }

            return false;
        }

        return $this->transCommit();
    }

    /**
     * Lets you retrieve the transaction flag to determine if it has failed
     */
    public function transStatus(): bool
    {
        return $this->transStatus;
    }

    /**
     * Checks whether this connection is inside an active transaction.
     */
    #[Override]
    public function inTransaction(): bool
    {
        return $this->transDepth > 0;
    }

    /**
     * Register a callback to run after the outermost transaction commits.
     *
     * If no transaction is active, the callback runs immediately.
     *
     * @param callable(): void $callback
     */
    #[Override]
    public function afterCommit(callable $callback): static
    {
        if ($this->transDepth === 0) {
            $callback();

            return $this;
        }

        $this->transCommitCallbacks[] = $callback;

        return $this;
    }

    /**
     * Register a callback to run after the outermost transaction rolls back.
     *
     * If no transaction is active, the callback is not run.
     *
     * @param callable(): void $callback
     */
    #[Override]
    public function afterRollback(callable $callback): static
    {
        if ($this->transDepth === 0) {
            return $this;
        }

        $this->transRollbackCallbacks[] = $callback;

        return $this;
    }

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
    #[Override]
    public function transaction(
        callable $callback,
        int $attempts = 1,
        ?bool $transException = null,
        bool $resetTransStatus = false,
    ): mixed {
        if ($attempts < 1) {
            throw new InvalidArgumentException('Transaction attempts must be a positive integer.');
        }

        $restoreTransException  = $transException !== null;
        $previousTransException = $this->transException;

        if ($restoreTransException) {
            $this->transException = $transException;
        }

        try {
            if (! $this->transEnabled) {
                return $callback($this);
            }

            $outermostTransaction = $this->transDepth === 0;

            if ($resetTransStatus && $outermostTransaction) {
                $this->resetTransStatus();
            }

            $attempts = $outermostTransaction ? $attempts : 1;

            for ($attempt = 1; $attempt <= $attempts; $attempt++) {
                if (! $this->transBegin()) {
                    return false;
                }

                try {
                    $result = $callback($this);
                } catch (Throwable $e) {
                    try {
                        $this->transRollback();
                    } catch (Throwable $rollbackException) {
                        log_message('error', 'Database: Transaction callback threw an exception before rollback failed: ' . $e);

                        throw $rollbackException;
                    } finally {
                        if ($this->transDepth > 0) {
                            $this->transStatus = false;
                        } elseif ($this->transStrict === false) {
                            $this->transStatus = true;
                        }
                    }

                    if ($this->transDepth === 0 && $e instanceof RetryableTransactionException && $attempt < $attempts) {
                        $this->prepareTransactionRetry();

                        continue;
                    }

                    throw $e;
                }

                if (! $this->transComplete()) {
                    if ($this->transDepth === 0 && $this->transFailureException instanceof RetryableTransactionException && $attempt < $attempts) {
                        $this->prepareTransactionRetry();

                        continue;
                    }

                    return false;
                }

                return $result;
            }

            return false;
        } finally {
            if ($restoreTransException) {
                $this->transException = $previousTransException;
            }
        }
    }

    /**
     * Begin Transaction
     */
    public function transBegin(bool $testMode = false): bool
    {
        if (! $this->transEnabled) {
            return false;
        }

        // When transactions are nested we only begin/commit/rollback the outermost ones
        if ($this->transDepth > 0) {
            $this->transDepth++;

            return true;
        }

        if ($this->connID === false) {
            $this->initialize();
        }

        // Reset the transaction failure flag.
        // If the $testMode flag is set to TRUE transactions will be rolled back
        // even if the queries produce a successful result.
        $this->transFailure          = $testMode;
        $this->transFailureException = null;

        if ($this->_transBegin()) {
            $this->transDepth++;

            return true;
        }

        return false;
    }

    /**
     * Commit Transaction
     */
    public function transCommit(): bool
    {
        if (! $this->transEnabled || $this->transDepth === 0) {
            return false;
        }

        // When transactions are nested we only begin/commit/rollback the outermost ones
        if ($this->transDepth > 1 || $this->_transCommit()) {
            $this->transDepth--;

            if ($this->transDepth === 0) {
                $this->transRollbackCallbacks = [];
                $this->runTransCommitCallbacks();
            }

            return true;
        }

        return false;
    }

    /**
     * Rollback Transaction
     */
    public function transRollback(): bool
    {
        if (! $this->transEnabled || $this->transDepth === 0) {
            return false;
        }

        // When transactions are nested we only begin/commit/rollback the outermost ones
        if ($this->transDepth > 1 || $this->_transRollback()) {
            $this->transDepth--;

            if ($this->transDepth === 0) {
                $this->transCommitCallbacks = [];
                $this->runTransRollbackCallbacks();
            }

            return true;
        }

        return false;
    }

    /**
     * Reset transaction status - to restart transactions after strict mode failure
     */
    public function resetTransStatus(): static
    {
        $this->transStatus = true;

        return $this;
    }

    /**
     * Resets per-request runtime state to the values the connection had right
     * after construction.
     *
     * Used in Worker Mode so changes made by one request do not leak into the
     * next request. It also clears the last executed query so its statement and
     * bound values are not retained across requests. Transaction depth and
     * status are handled separately by resetTransStatus() and the Config
     * cleanup routines.
     */
    public function resetForWorkerMode(): static
    {
        foreach ($this->workerModeInitialState as $property => $value) {
            $this->{$property} = $value;
        }

        $this->lastQuery = null;

        return $this;
    }

    /**
     * Handle transaction status when a query fails
     *
     * @internal This method is for internal database component use only
     */
    public function handleTransStatus(?DatabaseException $exception = null): void
    {
        if ($this->transDepth !== 0) {
            $this->transStatus = false;
            $this->transFailureException ??= $exception;
        }
    }

    /**
     * Reset transaction state that should not leak into a retry attempt.
     */
    protected function prepareTransactionRetry(): void
    {
        $this->transStatus           = true;
        $this->transFailureException = null;
        $this->lastException         = null;
    }

    /**
     * Run and clear callbacks registered for a successful transaction commit.
     */
    protected function runTransCommitCallbacks(): void
    {
        $callbacks                  = $this->transCommitCallbacks;
        $this->transCommitCallbacks = [];

        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    /**
     * Run and clear callbacks registered for a transaction rollback.
     */
    protected function runTransRollbackCallbacks(): void
    {
        $callbacks                    = $this->transRollbackCallbacks;
        $this->transRollbackCallbacks = [];

        foreach ($callbacks as $callback) {
            $callback();
        }
    }

    /**
     * Begin Transaction
     */
    abstract protected function _transBegin(): bool;

    /**
     * Commit Transaction
     */
    abstract protected function _transCommit(): bool;

    /**
     * Rollback Transaction
     */
    abstract protected function _transRollback(): bool;

    /**
     * Returns a non-shared new instance of the query builder for this connection.
     *
     * @param array<array-key, string>|string|TableName $tableName
     *
     * @return BaseBuilder
     *
     * @throws DatabaseException
     */
    #[Override]
    public function table($tableName)
    {
        if (in_array($tableName, ['', '0', []], true)) {
            throw new DatabaseException('You must set the database table to be used with your query.');
        }

        $className = str_replace('Connection', 'Builder', static::class);

        return new $className($tableName, $this);
    }

    /**
     * Returns a new instance of the BaseBuilder class with a cleared FROM clause.
     */
    public function newQuery(): BaseBuilder
    {
        // save table aliases
        $tempAliases         = $this->aliasedTables;
        $builder             = $this->table(',')->from([], true);
        $this->aliasedTables = $tempAliases;

        return $builder;
    }

    /**
     * Creates a prepared statement with the database that can then
     * be used to execute multiple statements against. Within the
     * closure, you would build the query in any normal way, though
     * the Query Builder is the expected manner.
     *
     * Example:
     *    $stmt = $db->prepare(function($db)
     *           {
     *             return $db->table('users')
     *                   ->where('id', 1)
     *                     ->get();
     *           })
     *
     * @param Closure(BaseConnection): mixed $func
     * @param array<string, mixed>           $options
     *
     * @return BasePreparedQuery|null
     */
    public function prepare(Closure $func, array $options = [])
    {
        if ($this->connID === false) {
            $this->initialize();
        }

        $this->pretend();

        try {
            $sql = $func($this);
        } finally {
            $this->pretend(false);
        }

        if ($sql instanceof QueryInterface) {
            $sql = $sql->getOriginalQuery();
        }

        $class = str_ireplace('Connection', 'PreparedQuery', static::class);
        /** @var BasePreparedQuery $class */
        $class = new $class($this);

        return $class->prepare($sql, $options);
    }

    /**
     * Returns the last query's statement object.
     *
     * @return Query
     */
    #[Override]
    public function getLastQuery()
    {
        return $this->lastQuery;
    }

    /**
     * Returns a string representation of the last query's statement object.
     */
    public function showLastQuery(): string
    {
        return (string) $this->lastQuery;
    }

    /**
     * Returns the time we started to connect to this database in
     * seconds with microseconds.
     *
     * Used by the Debug Toolbar's timeline.
     */
    public function getConnectStart(): ?float
    {
        return $this->connectTime;
    }

    /**
     * Returns the number of seconds with microseconds that it took
     * to connect to the database.
     *
     * Used by the Debug Toolbar's timeline.
     */
    public function getConnectDuration(int $decimals = 6): string
    {
        return number_format($this->connectDuration, $decimals);
    }

    #[Override]
    public function protectIdentifiers($item, bool $prefixSingle = false, ?bool $protectIdentifiers = null, bool $fieldExists = true): array|string
    {
        if (! is_bool($protectIdentifiers)) {
            $protectIdentifiers = $this->protectIdentifiers;
        }

        if (is_array($item)) {
            $escapedArray = [];

            foreach ($item as $k => $v) {
                $escapedArray[$this->protectIdentifiers($k)] = $this->protectIdentifiers($v, $prefixSingle, $protectIdentifiers, $fieldExists);
            }

            return $escapedArray;
        }

        if ($item instanceof TableName) {
            /** @psalm-suppress NoValue I don't know why ERROR. */
            return $this->escapeTableName($item);
        }

        // If you pass `['column1', 'column2']`, `$item` will be int because the array keys are int.
        $item = (string) $item;

        // This is basically a bug fix for queries that use MAX, MIN, etc.
        // If a parenthesis is found we know that we do not need to
        // escape the data or add a prefix. There's probably a more graceful
        // way to deal with this, but I'm not thinking of it
        //
        // Added exception for single quotes as well, we don't want to alter
        // literal strings.
        if (strcspn($item, "()'") !== strlen($item)) {
            /** @psalm-suppress NoValue I don't know why ERROR. */
            return $item;
        }

        // Do not protect identifiers and do not prefix, no swap prefix, there is nothing to do
        if ($protectIdentifiers === false && $prefixSingle === false && $this->swapPre === '') {
            /** @psalm-suppress NoValue I don't know why ERROR. */
            return $item;
        }

        // Convert tabs or multiple spaces into single spaces
        /** @psalm-suppress NoValue I don't know why ERROR. */
        $item = preg_replace('/\s+/', ' ', trim($item));

        // If the item has an alias declaration we remove it and set it aside.
        // Note: strripos() is used in order to support spaces in table names
        if ($offset = strripos($item, ' AS ')) {
            $alias = ($protectIdentifiers) ? substr($item, $offset, 4) . $this->escapeIdentifiers(substr($item, $offset + 4)) : substr($item, $offset);
            $item  = substr($item, 0, $offset);
        } elseif ($offset = strrpos($item, ' ')) {
            $alias = ($protectIdentifiers) ? ' ' . $this->escapeIdentifiers(substr($item, $offset + 1)) : substr($item, $offset);
            $item  = substr($item, 0, $offset);
        } else {
            $alias = '';
        }

        // Break the string apart if it contains periods, then insert the table prefix
        // in the correct location, assuming the period doesn't indicate that we're dealing
        // with an alias. While we're at it, we will escape the components
        if (str_contains($item, '.')) {
            return $this->protectDotItem($item, $alias, $protectIdentifiers, $fieldExists);
        }

        // In some cases, especially 'from', we end up running through
        // protect_identifiers twice. This algorithm won't work when
        // it contains the escapeChar so strip it out.
        $item = $this->trimEscapeChar($item);

        // Is there a table prefix? If not, no need to insert it
        if ($this->DBPrefix !== '') {
            // Verify table prefix and replace if necessary
            if ($this->swapPre !== '' && str_starts_with($item, $this->swapPre)) {
                $item = preg_replace('/^' . $this->swapPre . '(\S+?)/', $this->DBPrefix . '\\1', $item);
            }
            // Do we prefix an item with no segments?
            elseif ($prefixSingle && ! str_starts_with($item, $this->DBPrefix)) {
                $item = $this->DBPrefix . $item;
            }
        }

        if ($protectIdentifiers === true && ! in_array($item, $this->reservedIdentifiers, true)) {
            $item = $this->escapeIdentifiers($item);
        }

        return $item . $alias;
    }

    private function trimEscapeChar(string $item): string
    {
        return trim($item, is_array($this->escapeChar) ? implode('', $this->escapeChar) : $this->escapeChar);
    }

    private function protectDotItem(string $item, string $alias, bool $protectIdentifiers, bool $fieldExists): string
    {
        $parts = array_map($this->trimEscapeChar(...), explode('.', $item));
        $item  = implode('.', $parts);

        // Does the first segment of the exploded item match
        // one of the aliases previously identified? If so,
        // we have nothing more to do other than escape the item
        //
        // $aliasedTables is empty when QB isn't enabled.
        if ($this->aliasedTables !== [] && in_array($parts[0], $this->aliasedTables, true)) {
            if ($protectIdentifiers) {
                foreach ($parts as $key => $val) {
                    if (! in_array($val, $this->reservedIdentifiers, true)) {
                        $parts[$key] = $this->escapeIdentifiers($val);
                    }
                }

                $item = implode('.', $parts);
            }

            return $item . $alias;
        }

        // Is there a table prefix defined in the config file? If not, no need to do anything
        if ($this->DBPrefix !== '') {
            // We now add the table prefix based on some logic.
            // Do we have 4 segments (hostname.database.table.column)?
            // If so, we add the table prefix to the column name in the 3rd segment.
            if (isset($parts[3])) {
                $i = 2;
            }
            // Do we have 3 segments (database.table.column)?
            // If so, we add the table prefix to the column name in 2nd position
            elseif (isset($parts[2])) {
                $i = 1;
            }
            // Do we have 2 segments (table.column)?
            // If so, we add the table prefix to the column name in 1st segment
            else {
                $i = 0;
            }

            // This flag is set when the supplied $item does not contain a field name.
            // This can happen when this function is being called from a JOIN.
            if ($fieldExists === false) {
                $i++;
            }

            // Verify table prefix and replace if necessary
            if ($this->swapPre !== '' && str_starts_with($parts[$i], $this->swapPre)) {
                $parts[$i] = preg_replace('/^' . $this->swapPre . '(\S+?)/', $this->DBPrefix . '\\1', $parts[$i]);
            }
            // We only add the table prefix if it does not already exist
            elseif (! str_starts_with($parts[$i], $this->DBPrefix)) {
                $parts[$i] = $this->DBPrefix . $parts[$i];
            }

            // Put the parts back together
            $item = implode('.', $parts);
        }

        if ($protectIdentifiers) {
            $item = $this->escapeIdentifiers($item);
        }

        return $item . $alias;
    }

    /**
     * Escape the SQL Identifier
     *
     * This function escapes single identifier.
     *
     * @param non-empty-string|TableName $item
     */
    public function escapeIdentifier($item): string
    {
        if ($item === '') {
            return '';
        }

        if ($item instanceof TableName) {
            return $this->escapeTableName($item);
        }

        return $this->escapeChar
            . str_replace(
                $this->escapeChar,
                $this->escapeChar . $this->escapeChar,
                $item,
            )
            . $this->escapeChar;
    }

    /**
     * Returns escaped table name with alias.
     */
    private function escapeTableName(TableName $tableName): string
    {
        $alias = $tableName->getAlias();

        return $this->escapeIdentifier($tableName->getActualTableName())
            . (($alias !== '') ? ' ' . $this->escapeIdentifier($alias) : '');
    }

    /**
     * Escape the SQL Identifiers
     *
     * This function escapes column and table names
     *
     * @param array<array-key, mixed>|string $item
     *
     * @return ($item is array ? array<array-key, mixed> : string)
     */
    public function escapeIdentifiers($item)
    {
        if ($this->escapeChar === '' || in_array($item, ['', '0', []], true) || in_array($item, $this->reservedIdentifiers, true)) {
            return $item;
        }

        if (is_array($item)) {
            foreach ($item as $key => $value) {
                $item[$key] = $this->escapeIdentifiers($value);
            }

            return $item;
        }

        // Avoid breaking functions and literal values inside queries
        if (ctype_digit($item)
            || $item[0] === "'"
            || ($this->escapeChar !== '"' && $item[0] === '"')
            || str_contains($item, '(')) {
            return $item;
        }

        if ($this->pregEscapeChar === []) {
            if (is_array($this->escapeChar)) {
                $this->pregEscapeChar = [
                    preg_quote($this->escapeChar[0], '/'),
                    preg_quote($this->escapeChar[1], '/'),
                    $this->escapeChar[0],
                    $this->escapeChar[1],
                ];
            } else {
                $this->pregEscapeChar[0] = $this->pregEscapeChar[1] = preg_quote($this->escapeChar, '/');
                $this->pregEscapeChar[2] = $this->pregEscapeChar[3] = $this->escapeChar;
            }
        }

        foreach ($this->reservedIdentifiers as $id) {
            /** @psalm-suppress NoValue I don't know why ERROR. */
            if (str_contains($item, '.' . $id)) {
                return preg_replace(
                    '/' . $this->pregEscapeChar[0] . '?([^' . $this->pregEscapeChar[1] . '\.]+)' . $this->pregEscapeChar[1] . '?\./i',
                    $this->pregEscapeChar[2] . '$1' . $this->pregEscapeChar[3] . '.',
                    $item,
                );
            }
        }

        /** @psalm-suppress NoValue I don't know why ERROR. */
        return preg_replace(
            '/' . $this->pregEscapeChar[0] . '?([^' . $this->pregEscapeChar[1] . '\.]+)' . $this->pregEscapeChar[1] . '?(\.)?/i',
            $this->pregEscapeChar[2] . '$1' . $this->pregEscapeChar[3] . '$2',
            $item,
        );
    }

    /**
     * Prepends a database prefix if one exists in configuration
     *
     * @throws DatabaseException
     */
    public function prefixTable(string $table = ''): string
    {
        if ($table === '') {
            throw new DatabaseException('A table name is required for that operation.');
        }

        return $this->DBPrefix . $table;
    }

    /**
     * Returns the total number of rows affected by this query.
     */
    abstract public function affectedRows(): int;

    /**
     * "Smart" Escape String
     *
     * Escapes data based on type.
     * Sets boolean and null types
     *
     * @param mixed $str
     *
     * @return ($str is array ? array<array-key, mixed> : float|int|string)
     */
    #[Override]
    public function escape($str)
    {
        if (is_array($str)) {
            return array_map($this->escape(...), $str);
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
            return "'" . $this->escapeString($str) . "'";
        }

        if (is_bool($str)) {
            return ($str === false) ? 0 : 1;
        }

        return $str ?? 'NULL';
    }

    /**
     * @param list<string|Stringable>|string|Stringable $str  Input string
     * @param bool                                      $like Whether the string will be used in a LIKE condition
     *
     * @return list<string>|string
     */
    public function escapeString($str, bool $like = false)
    {
        if (is_array($str)) {
            foreach ($str as $key => $val) {
                $str[$key] = $this->escapeString($val, $like);
            }

            return $str;
        }

        if ($str instanceof Stringable) {
            if ($str instanceof RawSql) {
                return $str->__toString();
            }

            $str = (string) $str;
        }

        $str = $this->_escapeString($str);

        // escape LIKE condition wildcards
        if ($like) {
            return str_replace(
                [
                    $this->likeEscapeChar,
                    '%',
                    '_',
                ],
                [
                    $this->likeEscapeChar . $this->likeEscapeChar,
                    $this->likeEscapeChar . '%',
                    $this->likeEscapeChar . '_',
                ],
                $str,
            );
        }

        return $str;
    }

    /**
     * Calls the individual driver for platform
     * specific escaping for LIKE conditions
     *
     * @param list<string|Stringable>|string|Stringable $str
     *
     * @return list<string>|string
     */
    public function escapeLikeString($str)
    {
        return $this->escapeString($str, true);
    }

    /**
     * Platform independent string escape.
     *
     * Will likely be overridden in child classes.
     */
    protected function _escapeString(string $str): string
    {
        return str_replace("'", "''", remove_invisible_characters($str, false));
    }

    /**
     * This function enables you to call PHP database functions that are not natively included
     * in CodeIgniter, in a platform independent manner.
     *
     * @param mixed ...$params
     *
     * @throws DatabaseException
     */
    #[Override]
    public function callFunction(string $functionName, ...$params): bool
    {
        $driver = $this->getDriverFunctionPrefix();

        if (! str_starts_with($functionName, $driver)) {
            $functionName = $driver . $functionName;
        }

        if (! function_exists($functionName)) {
            if ($this->DBDebug) {
                throw new DatabaseException('This feature is not available for the database you are using.');
            }

            return false;
        }

        return $functionName(...$params);
    }

    /**
     * Get the prefix of the function to access the DB.
     */
    protected function getDriverFunctionPrefix(): string
    {
        return strtolower($this->DBDriver) . '_';
    }

    // --------------------------------------------------------------------
    // META Methods
    // --------------------------------------------------------------------

    /**
     * Returns an array of table names
     *
     * @return false|list<string>
     *
     * @throws DatabaseException
     */
    public function listTables(bool $constrainByPrefix = false)
    {
        if (($this->dataCache['table_names'] ?? []) !== []) {
            $tables = $constrainByPrefix
                ? preg_grep("/^{$this->DBPrefix}/", $this->dataCache['table_names'])
                : $this->dataCache['table_names'];

            return array_values($tables);
        }

        $sql = $this->_listTables($constrainByPrefix);

        if ($sql === false) {
            if ($this->DBDebug) {
                throw new DatabaseException('This feature is not available for the database you are using.');
            }

            return false;
        }

        $this->dataCache['table_names'] = [];

        $query = $this->query($sql);

        foreach ($query->getResultArray() as $row) {
            /** @var string $table */
            $table = $row['table_name'] ?? $row['TABLE_NAME'] ?? $row[array_key_first($row)];

            $this->dataCache['table_names'][] = $table;
        }

        return $this->dataCache['table_names'];
    }

    /**
     * Determine if a particular table exists
     *
     * @param bool $cached Whether to use data cache
     */
    public function tableExists(string $tableName, bool $cached = true): bool
    {
        if ($cached) {
            return in_array($this->protectIdentifiers($tableName, true, false, false), $this->listTables(), true);
        }

        if (false === ($sql = $this->_listTables(false, $tableName))) {
            if ($this->DBDebug) {
                throw new DatabaseException('This feature is not available for the database you are using.');
            }

            return false;
        }

        $tableExists = $this->query($sql)->getResultArray() !== [];

        // if cache has been built already
        if (($this->dataCache['table_names'] ?? []) !== []) {
            $key = array_search(
                strtolower($tableName),
                array_map(strtolower(...), $this->dataCache['table_names']),
                true,
            );

            // table doesn't exist but still in cache - lets reset cache, it can be rebuilt later
            // OR if table does exist but is not found in cache
            if (($key !== false && ! $tableExists) || ($key === false && $tableExists)) {
                $this->resetDataCache();
            }
        }

        return $tableExists;
    }

    /**
     * Fetch Field Names
     *
     * @param string|TableName $tableName
     *
     * @return false|list<string>
     *
     * @throws DatabaseException
     */
    public function getFieldNames($tableName)
    {
        $table = ($tableName instanceof TableName) ? $tableName->getTableName() : $tableName;

        // Is there a cached result?
        if (isset($this->dataCache['field_names'][$table])) {
            return $this->dataCache['field_names'][$table];
        }

        if ($this->connID === false) {
            $this->initialize();
        }

        if (false === ($sql = $this->_listColumns($tableName))) {
            if ($this->DBDebug) {
                throw new DatabaseException('This feature is not available for the database you are using.');
            }

            return false;
        }

        $query = $this->query($sql);

        $this->dataCache['field_names'][$table] = [];

        foreach ($query->getResultArray() as $row) {
            // Do we know from where to get the column's name?
            if (! isset($key)) {
                if (isset($row['column_name'])) {
                    $key = 'column_name';
                } elseif (isset($row['COLUMN_NAME'])) {
                    $key = 'COLUMN_NAME';
                } else {
                    // We have no other choice but to just get the first element's key.
                    $key = key($row);
                }
            }

            $this->dataCache['field_names'][$table][] = $row[$key];
        }

        return $this->dataCache['field_names'][$table];
    }

    /**
     * Determine if a particular field exists
     */
    public function fieldExists(string $fieldName, string $tableName): bool
    {
        return in_array($fieldName, $this->getFieldNames($tableName), true);
    }

    #[Override]
    public function getFieldData(string $table): array
    {
        return $this->_fieldData($this->protectIdentifiers($table, true, false, false));
    }

    /**
     * Returns an object with key data
     *
     * @return array<string, stdClass>
     */
    public function getIndexData(string $table)
    {
        return $this->_indexData($this->protectIdentifiers($table, true, false, false));
    }

    /**
     * Returns an object with foreign key data
     *
     * @return array<string, stdClass>
     */
    public function getForeignKeyData(string $table)
    {
        return $this->_foreignKeyData($this->protectIdentifiers($table, true, false, false));
    }

    /**
     * Converts array of arrays generated by _foreignKeyData() to array of objects
     *
     * @param array<array-key, array{
     *     constraint_name: string|null,
     *     table_name: string,
     *     column_name: list<string>,
     *     foreign_table_name: string,
     *     foreign_column_name: list<string>,
     *     on_delete: string,
     *     on_update: string|null,
     *     match: string|null,
     * }> $data
     *
     * @return array<string, stdClass>
     */
    protected function foreignKeyDataToObjects(array $data)
    {
        $retVal = [];

        foreach ($data as $row) {
            $name = $row['constraint_name'];

            $name ??= $row['table_name'] . '_' . implode('_', $row['column_name']) . '_foreign';

            $obj                      = new stdClass();
            $obj->constraint_name     = $name;
            $obj->table_name          = $row['table_name'];
            $obj->column_name         = $row['column_name'];
            $obj->foreign_table_name  = $row['foreign_table_name'];
            $obj->foreign_column_name = $row['foreign_column_name'];
            $obj->on_delete           = $row['on_delete'];
            $obj->on_update           = $row['on_update'];
            $obj->match               = $row['match'];

            $retVal[$name] = $obj;
        }

        return $retVal;
    }

    /**
     * Disables foreign key checks temporarily.
     *
     * @return bool
     */
    public function disableForeignKeyChecks()
    {
        $sql = $this->_disableForeignKeyChecks();

        if ($sql === '') {
            // The feature is not supported.
            return false;
        }

        return $this->query($sql);
    }

    /**
     * Enables foreign key checks temporarily.
     *
     * @return bool
     */
    public function enableForeignKeyChecks()
    {
        $sql = $this->_enableForeignKeyChecks();

        if ($sql === '') {
            // The feature is not supported.
            return false;
        }

        return $this->query($sql);
    }

    /**
     * Allows the engine to be set into a mode where queries are not
     * actually executed, but they are still generated, timed, etc.
     *
     * This is primarily used by the prepared query functionality.
     *
     * @return $this
     */
    public function pretend(bool $pretend = true)
    {
        $this->pretend = $pretend;

        return $this;
    }

    /**
     * Empties our data cache. Especially helpful during testing.
     *
     * @return $this
     */
    public function resetDataCache()
    {
        $this->dataCache = [];

        return $this;
    }

    /**
     * Determines if the statement is a write-type query or not.
     *
     * @param string $sql
     */
    #[Override]
    public function isWriteType($sql): bool
    {
        return (bool) preg_match('/^\s*(WITH\s.+(\s|[)]))?"?(SET|INSERT|UPDATE|DELETE|REPLACE|CREATE|DROP|TRUNCATE|LOAD|COPY|ALTER|RENAME|GRANT|REVOKE|LOCK|UNLOCK|REINDEX|MERGE)\s(?!.*\sRETURNING\s)/is', $sql);
    }

    /**
     * Returns the last error code and message.
     *
     * Must return an array with keys 'code' and 'message':
     *
     * @return array{code: int|string|null, message: string|null}
     */
    #[Override]
    abstract public function error(): array;

    #[Override]
    public function getLastException(): ?DatabaseException
    {
        return $this->lastException;
    }

    /**
     * Sets the exception for the last failed database operation.
     *
     * @internal This method is for internal database component use only.
     */
    public function setLastException(?DatabaseException $exception): void
    {
        $this->lastException = $exception;
    }

    /**
     * Checks whether the native database error represents a unique constraint violation.
     */
    protected function isUniqueConstraintViolation(int|string $code, string $message): bool
    {
        return false;
    }

    /**
     * Checks whether the native database error represents a foreign key constraint violation.
     */
    protected function isForeignKeyConstraintViolation(int|string $code, string $message): bool
    {
        return false;
    }

    /**
     * Checks whether the native database error represents a NOT NULL constraint violation.
     */
    protected function isNotNullConstraintViolation(int|string $code, string $message): bool
    {
        return false;
    }

    /**
     * Checks whether the native database error represents a CHECK constraint violation.
     */
    protected function isCheckConstraintViolation(int|string $code, string $message): bool
    {
        return false;
    }

    /**
     * Checks whether the native database error represents a constraint violation.
     */
    protected function isConstraintViolation(int|string $code, string $message): bool
    {
        return false;
    }

    /**
     * Checks whether the native database code represents a retryable transaction failure.
     */
    protected function isRetryableTransactionErrorCode(int|string $code): bool
    {
        return false;
    }

    /**
     * Creates the appropriate database exception for a native database error.
     *
     * @internal This method is for internal database component use only.
     */
    public function createDatabaseException(
        string $message,
        int|string $code = 0,
        ?Throwable $previous = null,
    ): DatabaseException {
        if ($this->isUniqueConstraintViolation($code, $message)) {
            return new UniqueConstraintViolationException($message, $code, $previous);
        }

        if ($this->isForeignKeyConstraintViolation($code, $message)) {
            return new ForeignKeyConstraintViolationException($message, $code, $previous);
        }

        if ($this->isNotNullConstraintViolation($code, $message)) {
            return new NotNullConstraintViolationException($message, $code, $previous);
        }

        if ($this->isCheckConstraintViolation($code, $message)) {
            return new CheckConstraintViolationException($message, $code, $previous);
        }

        if ($this->isConstraintViolation($code, $message)) {
            return new ConstraintViolationException($message, $code, $previous);
        }

        if ($this->isRetryableTransactionErrorCode($code)) {
            return new RetryableTransactionException($message, $code, $previous);
        }

        return new DatabaseException($message, $code, $previous);
    }

    #[Override]
    abstract public function insertID(): int|string;

    /**
     * Generates the SQL for listing tables in a platform-dependent manner.
     *
     * @param string|null $tableName If $tableName is provided will return only this table if exists.
     *
     * @return false|string
     */
    abstract protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null);

    /**
     * Generates a platform-specific query string so that the column names can be fetched.
     *
     * @param string|TableName $table
     *
     * @return false|string
     */
    abstract protected function _listColumns($table = '');

    /**
     * Platform-specific field data information.
     *
     * @see getFieldData()
     *
     * @return list<stdClass>
     */
    abstract protected function _fieldData(string $table): array;

    /**
     * Platform-specific index data.
     *
     * @see    getIndexData()
     *
     * @return array<string, stdClass>
     */
    abstract protected function _indexData(string $table): array;

    /**
     * Platform-specific foreign keys data.
     *
     * @see    getForeignKeyData()
     *
     * @return array<string, stdClass>
     */
    abstract protected function _foreignKeyData(string $table): array;

    /**
     * Platform-specific SQL statement to disable foreign key checks.
     *
     * If this feature is not supported, return empty string.
     *
     * @TODO This method should be moved to an interface that represents foreign key support.
     *
     * @return string
     *
     * @see disableForeignKeyChecks()
     */
    protected function _disableForeignKeyChecks()
    {
        return '';
    }

    /**
     * Platform-specific SQL statement to enable foreign key checks.
     *
     * If this feature is not supported, return empty string.
     *
     * @TODO This method should be moved to an interface that represents foreign key support.
     *
     * @return string
     *
     * @see enableForeignKeyChecks()
     */
    protected function _enableForeignKeyChecks()
    {
        return '';
    }

    /**
     * Converts a named timezone to an offset string.
     *
     * Converts timezone identifiers (e.g., 'America/New_York') to offset strings
     * (e.g., '-05:00' or '-04:00' depending on DST). This is useful because not all
     * databases have timezone tables loaded, but all support offset notation.
     *
     * @param string $timezone Named timezone (e.g., 'America/New_York', 'UTC', 'Europe/Paris')
     *
     * @return string Offset string (e.g., '+00:00', '-05:00', '+01:00')
     */
    protected function convertTimezoneToOffset(string $timezone): string
    {
        // If it's already an offset, return as-is
        if (preg_match('/^[+-]\d{2}:\d{2}$/', $timezone)) {
            return $timezone;
        }

        try {
            $offset = Time::now($timezone)->getOffset();

            // Convert offset seconds to +-HH:MM format
            $hours   = (int) ($offset / 3600);
            $minutes = abs((int) (($offset % 3600) / 60));

            return sprintf('%+03d:%02d', $hours, $minutes);
        } catch (Exception $e) {
            // If timezone conversion fails, log and return UTC
            log_message('error', "Invalid timezone '{$timezone}'. Falling back to UTC. {$e->getMessage()}.");

            return '+00:00';
        }
    }

    /**
     * Gets the timezone string to use for database session.
     *
     * Handles the timezone configuration logic:
     * - false: Don't set timezone (returns null)
     * - true: Auto-sync with app timezone from config
     * - string: Use specific timezone (converts named timezones to offsets)
     *
     * @return string|null The timezone offset string, or null if timezone should not be set
     */
    protected function getSessionTimezone(): ?string
    {
        if ($this->timezone === false) {
            return null;
        }

        // Auto-sync with app timezone
        if ($this->timezone === true) {
            $appConfig = config('App');
            $timezone  = $appConfig->appTimezone;
        } else {
            // Use specific timezone from config
            $timezone = $this->timezone;
        }

        return $this->convertTimezoneToOffset($timezone);
    }

    /**
     * Accessor for properties if they exist.
     */
    public function __get(string $key): mixed
    {
        if (property_exists($this, $key)) {
            return $this->{$key};
        }

        return null;
    }

    /**
     * Checker for properties existence.
     */
    public function __isset(string $key): bool
    {
        return property_exists($this, $key);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        $properties = $this->maskCredentials(get_object_vars($this));

        $properties['failover'] = array_map($this->maskCredentials(...), $this->failover);

        return $properties;
    }

    /**
     * @param array<string, mixed> $settings
     *
     * @return array<string, mixed>
     */
    private function maskCredentials(array $settings): array
    {
        unset($settings['failover']);

        foreach (['DSN', 'password'] as $key) {
            if (($settings[$key] ?? '') !== '') {
                unset($settings[$key]);
                $settings[$key] = '******************';
            }
        }

        return $settings;
    }
}
