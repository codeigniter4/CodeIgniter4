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

use CodeIgniter\Exceptions\ConfigException;
use CodeIgniter\Exceptions\CriticalError;
use CodeIgniter\Exceptions\InvalidArgumentException;
use SensitiveParameter;

/**
 * Database Connection Factory
 *
 * Creates and returns an instance of the appropriate Database Connection.
 */
class Database
{
    /**
     * Maintains an array of the instances of all connections that have
     * been created.
     *
     * Helps to keep track of all open connections for performance
     * monitoring, logging, etc.
     *
     * @var array<string, BaseConnection>
     */
    protected $connections = [];

    /**
     * Parses the connection binds and creates a Database Connection instance.
     *
     * @param array<string, mixed> $params
     *
     * @return BaseConnection
     *
     * @throws InvalidArgumentException
     */
    public function load(#[SensitiveParameter] array $params = [], string $alias = '')
    {
        if ($alias === '') {
            throw new InvalidArgumentException('You must supply the parameter: alias.');
        }

        if (($params['DSN'] ?? '') !== '' && str_contains($params['DSN'], '://')) {
            $params = $this->parseDSN($params);
        }

        if (($params['DBDriver'] ?? '') === '') {
            throw new InvalidArgumentException('You have not selected a database type to connect to.');
        }

        $this->checkDbExtension($params['DBDriver']);

        $this->connections[$alias] = $this->initDriver($params['DBDriver'], 'Connection', $params);

        return $this->connections[$alias];
    }

    /**
     * Creates a Forge instance for the current database type.
     *
     * @param BaseConnection $db
     */
    public function loadForge(ConnectionInterface $db): Forge
    {
        if ($db->connID === false) {
            $db->initialize();
        }

        return $this->initDriver($db->DBDriver, 'Forge', $db);
    }

    /**
     * Creates an instance of Utils for the current database type.
     *
     * @param BaseConnection $db
     */
    public function loadUtils(ConnectionInterface $db): BaseUtils
    {
        if ($db->connID === false) {
            $db->initialize();
        }

        return $this->initDriver($db->DBDriver, 'Utils', $db);
    }

    /**
     * Parses universal DSN string
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException
     */
    protected function parseDSN(#[SensitiveParameter] array $params): array
    {
        $dsn = parse_url($params['DSN']);

        if (in_array($dsn, [0, '', '0', [], false, null], true)) {
            throw new InvalidArgumentException('Your DSN connection string is invalid.');
        }

        $dsnParams = [
            'DSN'      => '',
            'DBDriver' => $dsn['scheme'],
            'hostname' => isset($dsn['host']) ? rawurldecode($dsn['host']) : '',
            'port'     => isset($dsn['port']) ? rawurldecode((string) $dsn['port']) : '',
            'username' => isset($dsn['user']) ? rawurldecode($dsn['user']) : '',
            'password' => isset($dsn['pass']) ? rawurldecode($dsn['pass']) : '',
            'database' => isset($dsn['path']) ? rawurldecode(substr($dsn['path'], 1)) : '',
        ];

        if (isset($dsn['query']) && ($dsn['query'] !== '')) {
            parse_str($dsn['query'], $extra);

            foreach ($extra as $key => $val) {
                if (is_string($val) && in_array(strtolower($val), ['true', 'false', 'null'], true)) {
                    $val = $val === 'null' ? null : filter_var($val, FILTER_VALIDATE_BOOLEAN);
                }

                $dsnParams[$key] = $val;
            }
        }

        return array_merge($params, $dsnParams);
    }

    /**
     * Creates a database object.
     *
     * @param string                                   $driver   Driver name. FQCN can be used.
     * @param string                                   $class    'Connection'|'Forge'|'Utils'
     * @param array<string, mixed>|ConnectionInterface $argument The constructor parameter or DB connection
     *
     * @return BaseConnection|BaseUtils|Forge
     */
    protected function initDriver(string $driver, string $class, $argument): object
    {
        $classname = str_contains($driver, '\\')
            ? $driver . '\\' . $class
            : "CodeIgniter\\Database\\{$driver}\\{$class}";

        return new $classname($argument);
    }

    /**
     * Check if the PHP database extension is loaded.
     *
     * @param string $driver DB driver or FQCN for custom driver
     *
     * @throws ConfigException if the driver is invalid
     * @throws CriticalError   if the required PHP extension is not loaded
     */
    private function checkDbExtension(string $driver): void
    {
        if (str_contains($driver, '\\')) {
            return; // Cannot check a fully qualified classname for a custom driver.
        }

        $extensionMap = [
            // DBDriver => PHP extension
            'MySQLi'  => 'mysqli',
            'SQLite3' => 'sqlite3',
            'Postgre' => 'pgsql',
            'SQLSRV'  => 'sqlsrv',
            'OCI8'    => 'oci8',
        ];

        $extension = $extensionMap[$driver]
            ?? throw new ConfigException(sprintf('Invalid DBDriver name: "%s".', $driver));

        if (extension_loaded($extension)) {
            return;
        }

        throw new CriticalError(sprintf(
            'The required PHP extension "%s" is not loaded. Install and enable it to use "%s" driver.',
            $extension,
            $driver,
        ));
    }
}
