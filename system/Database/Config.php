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

use CodeIgniter\Config\BaseConfig;
use CodeIgniter\Exceptions\InvalidArgumentException;
use Config\Database as DbConfig;
use SensitiveParameter;
use Throwable;

class Config extends BaseConfig
{
    /**
     * Cache for instance of any connections that
     * have been requested as a "shared" instance.
     *
     * @var array<string, BaseConnection>
     */
    protected static $instances = [];

    /**
     * The main instance used to manage all of
     * our open database connections.
     *
     * @var Database|null
     */
    protected static $factory;

    /**
     * Returns the database connection
     *
     * @param array<string, mixed>|BaseConnection|non-empty-string|null $group     The name of the connection group to use,
     *                                                                             or an array of configuration settings.
     * @param bool                                                      $getShared Whether to return a shared instance of the connection.
     *
     * @return BaseConnection
     */
    public static function connect(#[SensitiveParameter] $group = null, bool $getShared = true)
    {
        // If a DB connection is passed in, just pass it back
        if ($group instanceof BaseConnection) {
            return $group;
        }

        if (is_array($group)) {
            $config = $group;
            $group  = 'custom-' . md5(json_encode($config));
        } else {
            $dbConfig = config(DbConfig::class);

            $group ??= service('environment')->isTesting() ? 'tests' : $dbConfig->defaultGroup;

            assert(is_string($group));

            if (! isset($dbConfig->{$group})) {
                throw new InvalidArgumentException('"' . $group . '" is not a valid database connection group.');
            }

            $config = $dbConfig->{$group};
        }

        if ($getShared && isset(static::$instances[$group])) {
            return static::$instances[$group];
        }

        static::ensureFactory();

        $connection = static::$factory->load($config, $group);

        if ($getShared) {
            static::$instances[$group] = $connection;
        }

        return $connection;
    }

    /**
     * Returns an array of all db connections currently made.
     *
     * @return array<string, BaseConnection>
     */
    public static function getConnections(): array
    {
        return static::$instances;
    }

    /**
     * Loads and returns an instance of the Forge for the specified
     * database group, and loads the group if it hasn't been loaded yet.
     *
     * @param array<string, mixed>|ConnectionInterface|string|null $group
     *
     * @return Forge
     */
    public static function forge($group = null)
    {
        $db = static::connect($group);

        return static::$factory->loadForge($db);
    }

    /**
     * Returns a new instance of the Database Utilities class.
     *
     * @param array<string, mixed>|string|null $group
     *
     * @return BaseUtils
     */
    public static function utils($group = null)
    {
        $db = static::connect($group);

        return static::$factory->loadUtils($db);
    }

    /**
     * Returns a new instance of the Database Seeder.
     *
     * @param non-empty-string|null $group
     */
    public static function seeder(?string $group = null): Seeder
    {
        $config = config(DbConfig::class);

        return new Seeder($config, static::connect($group));
    }

    /**
     * Ensures the database Connection Manager/Factory is loaded and ready to use.
     *
     * @return void
     */
    protected static function ensureFactory()
    {
        if (static::$factory instanceof Database) {
            return;
        }

        static::$factory = new Database();
    }

    /**
     * Reconnect database connections for worker mode at the start of a request.
     *
     * This should be called at the beginning of each request in worker mode,
     * before the application runs.
     */
    public static function reconnectForWorkerMode(): void
    {
        foreach (static::$instances as $connection) {
            $connection->reconnect();
            $connection->resetTransStatus();
        }
    }

    /**
     * Cleanup database connections for worker mode.
     *
     * Rolls back any uncommitted transactions and resets transaction status
     * to ensure a clean state for the next request.
     *
     * Uncommitted transactions at this point indicate a bug in the
     * application code (transactions should be completed before request ends).
     *
     * Called at the END of each request to clean up state.
     */
    public static function cleanupForWorkerMode(): void
    {
        foreach (static::$instances as $group => $connection) {
            $rollbackFailed = false;

            if ($connection->transDepth > 0) {
                log_message('error', "Uncommitted transaction detected in database group '{$group}'. Transactions must be completed before request ends.");

                while ($connection->transDepth > 0) {
                    $transDepth = $connection->transDepth;

                    try {
                        $rolledBack = $connection->transRollback();
                    } catch (Throwable $e) {
                        if ($connection->transDepth < $transDepth) {
                            log_message('critical', $e->getMessage());

                            continue;
                        }

                        log_message('error', "Database: Failed to roll back an uncommitted transaction in database group '{$group}'. Transaction cleanup aborted: " . $e->getMessage());
                        $rollbackFailed = true;

                        break;
                    }

                    if (! $rolledBack || $connection->transDepth >= $transDepth) {
                        log_message('error', "Database: Failed to roll back an uncommitted transaction in database group '{$group}'. Transaction cleanup aborted.");
                        $rollbackFailed = true;

                        break;
                    }
                }
            }

            if ($rollbackFailed) {
                // A live connection would carry the open transaction into the
                // next request. reconnectForWorkerMode() clears the remaining
                // transaction depth before it establishes a new connection.
                $connection->close();
            }

            $connection->resetTransStatus();
            $connection->resetForWorkerMode();
        }
    }
}
