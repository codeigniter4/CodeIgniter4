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
use CodeIgniter\Database\Postgre\Connection as PostgreConnection;
use CodeIgniter\Database\SQLite3\Connection as SQLite3Connection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\ReflectionHelper;
use CodeIgniter\Test\TestLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\MockObject\MockObject;
use RuntimeException;

/**
 * @internal
 */
#[Group('Others')]
final class ConfigTest extends CIUnitTestCase
{
    use ReflectionHelper;

    /**
     * @var array<string, mixed>
     */
    private array $group = [
        'DSN'      => '',
        'hostname' => 'localhost',
        'username' => 'first',
        'password' => 'last',
        'database' => 'dbname',
        'DBDriver' => 'MySQLi',
        'DBPrefix' => 'test_',
        'pConnect' => true,
        'DBDebug'  => true,
        'charset'  => 'utf8mb4',
        'DBCollat' => 'utf8mb4_general_ci',
        'swapPre'  => '',
        'encrypt'  => false,
        'compress' => false,
        'strictOn' => true,
        'failover' => [],
        'port'     => 3306,
    ];

    /**
     * @var array<string, mixed>
     */
    private array $dsnGroup = [
        'DSN'      => 'MySQLi://user:pass@localhost:3306/dbname?DBPrefix=test_&pConnect=true&charset=latin1&DBCollat=latin1_swedish_ci',
        'hostname' => '',
        'username' => '',
        'password' => '',
        'database' => '',
        'DBDriver' => 'SQLite3',
        'DBPrefix' => 't_',
        'pConnect' => false,
        'DBDebug'  => true,
        'charset'  => 'utf8mb4',
        'DBCollat' => 'utf8mb4_general_ci',
        'swapPre'  => '',
        'encrypt'  => false,
        'compress' => false,
        'strictOn' => true,
        'failover' => [],
        'port'     => 3306,
    ];

    /**
     * @var array<string, mixed>
     */
    private array $dsnGroupPostgre = [
        'DSN'      => 'Postgre://user:pass@localhost:5432/dbname?DBPrefix=test_&connect_timeout=5&sslmode=1',
        'hostname' => '',
        'username' => '',
        'password' => '',
        'database' => '',
        'DBDriver' => 'SQLite3',
        'DBPrefix' => 't_',
        'pConnect' => false,
        'DBDebug'  => true,
        'charset'  => 'utf8mb4',
        'DBCollat' => 'utf8mb4_general_ci',
        'swapPre'  => '',
        'encrypt'  => false,
        'compress' => false,
        'strictOn' => true,
        'failover' => [],
        'port'     => 5432,
    ];

    /**
     * @var array<string, mixed>
     */
    private array $dsnGroupPostgreNative = [
        'DSN'      => 'pgsql:host=localhost;port=5432;dbname=database_name',
        'hostname' => '',
        'username' => '',
        'password' => '',
        'database' => '',
        'DBDriver' => 'Postgre',
        'DBPrefix' => 't_',
        'pConnect' => false,
        'DBDebug'  => true,
        'charset'  => 'utf8mb4',
        'DBCollat' => 'utf8mb4_general_ci',
        'swapPre'  => '',
        'encrypt'  => false,
        'compress' => false,
        'strictOn' => true,
        'failover' => [],
        'port'     => 5432,
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setPrivateProperty(TestLogger::class, 'op_logs', []);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->setPrivateProperty(Config::class, 'instances', []);
        $this->setPrivateProperty(TestLogger::class, 'op_logs', []);
    }

    public function testConnectionGroup(): void
    {
        $conn = Config::connect($this->group, false);
        $this->assertInstanceOf(BaseConnection::class, $conn);

        $this->assertSame($this->group['DSN'], $this->getPrivateProperty($conn, 'DSN'));
        $this->assertSame($this->group['hostname'], $this->getPrivateProperty($conn, 'hostname'));
        $this->assertSame($this->group['username'], $this->getPrivateProperty($conn, 'username'));
        $this->assertSame($this->group['password'], $this->getPrivateProperty($conn, 'password'));
        $this->assertSame($this->group['database'], $this->getPrivateProperty($conn, 'database'));
        $this->assertSame($this->group['port'], $this->getPrivateProperty($conn, 'port'));
        $this->assertSame($this->group['DBDriver'], $this->getPrivateProperty($conn, 'DBDriver'));
        $this->assertSame($this->group['DBPrefix'], $this->getPrivateProperty($conn, 'DBPrefix'));
        $this->assertSame($this->group['pConnect'], $this->getPrivateProperty($conn, 'pConnect'));
        $this->assertSame($this->group['charset'], $this->getPrivateProperty($conn, 'charset'));
        $this->assertSame($this->group['DBCollat'], $this->getPrivateProperty($conn, 'DBCollat'));
    }

    public function testConnectionGroupWithDSN(): void
    {
        $conn = Config::connect($this->dsnGroup, false);
        $this->assertInstanceOf(BaseConnection::class, $conn);

        $this->assertSame('', $this->getPrivateProperty($conn, 'DSN'));
        $this->assertSame('localhost', $this->getPrivateProperty($conn, 'hostname'));
        $this->assertSame('user', $this->getPrivateProperty($conn, 'username'));
        $this->assertSame('pass', $this->getPrivateProperty($conn, 'password'));
        $this->assertSame('dbname', $this->getPrivateProperty($conn, 'database'));
        $this->assertSame('3306', $this->getPrivateProperty($conn, 'port'));
        $this->assertSame('MySQLi', $this->getPrivateProperty($conn, 'DBDriver'));
        $this->assertSame('test_', $this->getPrivateProperty($conn, 'DBPrefix'));
        $this->assertTrue($this->getPrivateProperty($conn, 'pConnect'));
        $this->assertSame('latin1', $this->getPrivateProperty($conn, 'charset'));
        $this->assertSame('latin1_swedish_ci', $this->getPrivateProperty($conn, 'DBCollat'));
        $this->assertTrue($this->getPrivateProperty($conn, 'strictOn'));
        $this->assertSame([], $this->getPrivateProperty($conn, 'failover'));
    }

    public function testConnectionGroupWithDSNPostgre(): void
    {
        $conn = Config::connect($this->dsnGroupPostgre, false);
        $this->assertInstanceOf(PostgreConnection::class, $conn);

        $this->assertSame('', $this->getPrivateProperty($conn, 'DSN'));
        $this->assertSame('localhost', $this->getPrivateProperty($conn, 'hostname'));
        $this->assertSame('user', $this->getPrivateProperty($conn, 'username'));
        $this->assertSame('pass', $this->getPrivateProperty($conn, 'password'));
        $this->assertSame('dbname', $this->getPrivateProperty($conn, 'database'));
        $this->assertSame('5432', $this->getPrivateProperty($conn, 'port'));
        $this->assertSame('Postgre', $this->getPrivateProperty($conn, 'DBDriver'));
        $this->assertSame('test_', $this->getPrivateProperty($conn, 'DBPrefix'));
        $this->assertFalse($this->getPrivateProperty($conn, 'pConnect'));
        $this->assertSame('utf8mb4', $this->getPrivateProperty($conn, 'charset'));
        $this->assertSame('utf8mb4_general_ci', $this->getPrivateProperty($conn, 'DBCollat'));
        $this->assertTrue($this->getPrivateProperty($conn, 'strictOn'));
        $this->assertSame([], $this->getPrivateProperty($conn, 'failover'));
        $this->assertSame('5', $this->getPrivateProperty($conn, 'connect_timeout'));
        $this->assertSame('1', $this->getPrivateProperty($conn, 'sslmode'));

        $method = self::getPrivateMethodInvoker($conn, 'buildDSN');
        $method();

        $expected = "host=localhost port=5432 user=user password='pass' dbname=dbname connect_timeout='5' sslmode='1'";
        $this->assertSame($expected, $this->getPrivateProperty($conn, 'DSN'));
    }

    public function testConnectionGroupWithDSNPostgreNative(): void
    {
        $conn = Config::connect($this->dsnGroupPostgreNative, false);
        $this->assertInstanceOf(BaseConnection::class, $conn);

        $this->assertSame('pgsql:host=localhost;port=5432;dbname=database_name', $this->getPrivateProperty($conn, 'DSN'));
        $this->assertSame('', $this->getPrivateProperty($conn, 'hostname'));
        $this->assertSame('', $this->getPrivateProperty($conn, 'username'));
        $this->assertSame('', $this->getPrivateProperty($conn, 'password'));
        $this->assertSame('', $this->getPrivateProperty($conn, 'database'));
        $this->assertSame(5432, $this->getPrivateProperty($conn, 'port'));
        $this->assertSame('Postgre', $this->getPrivateProperty($conn, 'DBDriver'));
        $this->assertSame('t_', $this->getPrivateProperty($conn, 'DBPrefix'));
        $this->assertFalse($this->getPrivateProperty($conn, 'pConnect'));
        $this->assertSame('utf8mb4', $this->getPrivateProperty($conn, 'charset'));
        $this->assertSame('utf8mb4_general_ci', $this->getPrivateProperty($conn, 'DBCollat'));
        $this->assertTrue($this->getPrivateProperty($conn, 'strictOn'));
        $this->assertSame([], $this->getPrivateProperty($conn, 'failover'));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/7550
     */
    #[DataProvider('provideConvertDSN')]
    public function testConvertDSN(string $input, string $expected): void
    {
        // @TODO This format is for PDO_PGSQL.
        //      https://www.php.net/manual/en/ref.pdo-pgsql.connection.php
        //      Should deprecate?
        $this->dsnGroupPostgreNative['DSN'] = $input;
        $conn                               = Config::connect($this->dsnGroupPostgreNative, false);
        $this->assertInstanceOf(PostgreConnection::class, $conn);

        $method = self::getPrivateMethodInvoker($conn, 'convertDSN');
        $method();

        $this->assertSame($expected, $this->getPrivateProperty($conn, 'DSN'));
    }

    /**
     * @return iterable<int, array{string, string}>
     */
    public static function provideConvertDSN(): iterable
    {
        yield from [
            [
                'pgsql:host=localhost;port=5432;dbname=database_name;user=username;password=password',
                'host=localhost port=5432 dbname=database_name user=username password=password',
            ],
            [
                'pgsql:host=localhost;port=5432;dbname=database_name;user=username;password=we;port=we',
                'host=localhost port=5432 dbname=database_name user=username password=we;port=we',
            ],
            [
                'pgsql:host=localhost;port=5432;dbname=database_name',
                'host=localhost port=5432 dbname=database_name',
            ],
            [
                "pgsql:host=localhost;port=5432;dbname=database_name;options='--client_encoding=UTF8'",
                "host=localhost port=5432 dbname=database_name options='--client_encoding=UTF8'",
            ],
            [
                'pgsql:host=localhost;port=5432;dbname=database_name;something=stupid',
                'host=localhost port=5432 dbname=database_name;something=stupid',
            ],
        ];
    }

    public function testCleanupForWorkerModeRollsBackUncommittedTransactions(): void
    {
        $depth      = 3;
        $connection = $this->createConnectionMock($depth);
        $connection->expects($this->never())
            ->method('close');
        $connection->expects($this->exactly($depth))
            ->method('transRollback')
            ->willReturnCallback(static function () use (&$depth): bool {
                $depth--;

                return true;
            });

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame(0, $depth);
        $this->assertFalse(TestLogger::didLog('error', 'Transaction cleanup aborted.', false));
    }

    public function testCleanupForWorkerModeStopsWhenRollbackFails(): void
    {
        $depth      = 2;
        $connection = $this->createConnectionMock($depth);
        $connection->expects($this->once())
            ->method('transRollback')
            ->willReturn(false);
        $connection->expects($this->once())
            ->method('close');
        $connection->expects($this->once())
            ->method('resetTransStatus');

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame(2, $depth);
        $this->assertLogged('error', "Database: Failed to roll back an uncommitted transaction in database group 'tests'. Transaction cleanup aborted.");
    }

    public function testCleanupForWorkerModeStopsWhenRollbackMakesNoProgress(): void
    {
        $depth      = 2;
        $connection = $this->createConnectionMock($depth);
        $connection->expects($this->once())
            ->method('transRollback')
            ->willReturn(true);
        $connection->expects($this->once())
            ->method('close');
        $connection->expects($this->once())
            ->method('resetTransStatus');

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame(2, $depth);
        $this->assertLogged('error', "Database: Failed to roll back an uncommitted transaction in database group 'tests'. Transaction cleanup aborted.");
    }

    public function testCleanupForWorkerModeStopsWhenRollbackThrows(): void
    {
        $depth      = 2;
        $connection = $this->createConnectionMock($depth);
        $connection->expects($this->once())
            ->method('transRollback')
            ->willThrowException(new RuntimeException('MySQL server has gone away'));
        $connection->expects($this->once())
            ->method('close');
        $connection->expects($this->once())
            ->method('resetTransStatus');

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame(2, $depth);
        $this->assertLogged('error', "Database: Failed to roll back an uncommitted transaction in database group 'tests'. Transaction cleanup aborted: MySQL server has gone away");
    }

    public function testReconnectForWorkerModeAllowsNewTransactionAfterFailedRollback(): void
    {
        $connection = new class (['DSN' => '', 'database' => ':memory:', 'DBDriver' => 'SQLite3', 'DBDebug' => true]) extends SQLite3Connection {
            public bool $failRollback = true;

            protected function _transRollback(): bool
            {
                if ($this->failRollback) {
                    return false;
                }

                return parent::_transRollback();
            }
        };

        $connection->initialize();
        $this->assertTrue($connection->transStart());
        $this->assertSame(1, $connection->transDepth);

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame(1, $connection->transDepth);
        $this->assertFalse($this->getPrivateProperty($connection, 'connID'));
        $this->assertLogged('error', "Database: Failed to roll back an uncommitted transaction in database group 'tests'. Transaction cleanup aborted.");

        $connection->failRollback = false;

        Config::reconnectForWorkerMode();

        $this->assertSame(0, $connection->transDepth);
        $this->assertTrue($connection->transStatus());
        $this->assertTrue($connection->transStart());
        $this->assertSame(1, $connection->transDepth);
        $this->assertTrue($connection->transComplete());
        $this->assertSame(0, $connection->transDepth);
        $this->assertTrue($connection->transStatus());
    }

    /**
     * @param array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string} $overrides
     * @param array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string} $baseline
     * @param array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string} $mutated
     */
    #[DataProvider('provideCleanupForWorkerModeResetsConnectionState')]
    public function testCleanupForWorkerModeResetsConnectionState(array $overrides, array $baseline, array $mutated): void
    {
        $connection = $this->createMemoryConnection($overrides);
        $this->setConnectionStateFlags($connection, $mutated);
        $this->assertConnectionStateFlags($connection, $mutated);

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertConnectionStateFlags($connection, $baseline);

        // A connection in pretend mode returns the Query object, not a result.
        $this->assertInstanceOf(
            $baseline['pretend'] ? Query::class : BaseResult::class,
            $connection->query('SELECT 1'),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>, array<string, mixed>}>
     */
    public static function provideCleanupForWorkerModeResetsConnectionState(): iterable
    {
        yield 'defaults' => [
            [],
            self::defaultConnectionStateFlags(),
            self::mutatedConnectionStateFlags(),
        ];

        yield 'constructor overrides are preserved' => [
            self::constructorOverrideFlags(),
            self::constructorOverrideFlags(),
            self::mutatedConstructorOverrideStateFlags(),
        ];
    }

    public function testCleanupForWorkerModeRestoresPrefixForQueries(): void
    {
        $connection = $this->createMemoryConnection(['DBPrefix' => 'app_']);
        $connection->query('CREATE TABLE app_items (name TEXT)');
        $connection->query("INSERT INTO app_items (name) VALUES ('ok')");

        $connection->setPrefix('tenant_');
        $connection->pretend(true);
        $this->assertSame('tenant_items', $connection->prefixTable('items'));

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertSame('app_', $connection->getPrefix());
        $this->assertSame('app_items', $connection->prefixTable('items'));

        $result = $connection->table('items')->get();
        $this->assertInstanceOf(BaseResult::class, $result);
        $this->assertSame([['name' => 'ok']], $result->getResultArray());
    }

    public function testResetForWorkerModeReturnsSelfAndIsIdempotent(): void
    {
        $connection = $this->createMemoryConnection();
        $this->setConnectionStateFlags($connection, self::mutatedConnectionStateFlags());

        $this->assertSame($connection, $connection->resetForWorkerMode());
        $this->assertConnectionStateFlags($connection, self::defaultConnectionStateFlags());

        $this->assertSame($connection, $connection->resetForWorkerMode());
        $this->assertConnectionStateFlags($connection, self::defaultConnectionStateFlags());
    }

    public function testReconnectForWorkerModeUpdatesBaselineOnFailover(): void
    {
        $config = [
            'DSN'      => '',
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBDebug'  => true,
            'DBPrefix' => 'main_',
            'failover' => [
                [
                    'DSN'      => '',
                    'database' => ':memory:',
                    'DBDriver' => 'SQLite3',
                    'DBDebug'  => true,
                    'DBPrefix' => 'backup_',
                ],
            ],
        ];

        $connection = new class ($config) extends SQLite3Connection {
            public bool $failPrimary = false;

            public function connect(bool $persistent = false)
            {
                if ($this->failPrimary && $this->DBPrefix !== 'backup_') {
                    throw new DatabaseException('Simulated primary connection failure.');
                }

                return parent::connect($persistent);
            }

            protected function _ping(): bool
            {
                if ($this->failPrimary && $this->DBPrefix !== 'backup_') {
                    return false;
                }

                return parent::_ping();
            }

            /**
             * @param array<array-key, string>|string|TableName $tableName
             */
            public function table($tableName): BaseBuilder
            {
                // An anonymous connection class cannot resolve its companion
                // Result class, so delegate the query to a real connection
                // sharing the same SQLite3 handle and prefix.
                $proxy = new SQLite3Connection([
                    'DSN'      => '',
                    'database' => ':memory:',
                    'DBDriver' => 'SQLite3',
                    'DBDebug'  => true,
                    'DBPrefix' => $this->DBPrefix,
                ]);
                $proxy->connID = $this->connID;

                return $proxy->table($tableName);
            }
        };

        $this->assertConnectionPrefix($connection, 'main_');

        $connection->setPrefix('tenant_');
        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);
        Config::cleanupForWorkerMode();
        $this->assertConnectionPrefix($connection, 'main_');

        $connection->failPrimary = true;

        Config::reconnectForWorkerMode();

        $this->assertConnectionPrefix($connection, 'backup_');

        $this->assertTrue($connection->query('CREATE TABLE backup_items (name TEXT)'));
        $this->assertTrue($connection->query("INSERT INTO backup_items (name) VALUES ('ok')"));

        $connection->setPrefix('tenant_');
        Config::cleanupForWorkerMode();
        $this->assertConnectionPrefix($connection, 'backup_');

        Config::reconnectForWorkerMode();

        $this->assertConnectionPrefix($connection, 'backup_');
        $this->assertSame('backup_items', $connection->prefixTable('items'));

        $result = $connection->table('items')->get();
        $this->assertInstanceOf(BaseResult::class, $result);
        $this->assertSame([['name' => 'ok']], $result->getResultArray());
    }

    public function testResetForWorkerModeAfterDirectFailoverDiscardsTemporaryPrefixAndPreservesFailoverBaseline(): void
    {
        $config = [
            'DSN'      => '',
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBDebug'  => true,
            'DBPrefix' => 'main_',
            'failover' => [
                [
                    'DSN'      => '',
                    'database' => ':memory:',
                    'DBDriver' => 'SQLite3',
                    'DBDebug'  => true,
                    'DBPrefix' => 'backup_',
                ],
            ],
        ];

        $connection = new class ($config) extends SQLite3Connection {
            public bool $failPrimary = false;

            public function connect(bool $persistent = false)
            {
                if ($this->failPrimary && $this->DBPrefix !== 'backup_') {
                    throw new DatabaseException('Simulated primary connection failure.');
                }

                return parent::connect($persistent);
            }
        };

        $this->assertConnectionPrefix($connection, 'main_');

        $connection->pretend(true);
        $connection->setPrefix('tenant_');

        $connection->failPrimary = true;
        $connection->close();
        $connection->initialize();

        $this->assertConnectionPrefix($connection, 'backup_');

        $connection->resetForWorkerMode();

        $this->assertConnectionPrefix($connection, 'backup_');
        $this->assertFalse($this->getPrivateProperty($connection, 'pretend'));
    }

    public function testWorkerModeResetsLastQuery(): void
    {
        $connection = $this->createMemoryConnection();

        $this->assertInstanceOf(BaseResult::class, $connection->query('SELECT ? AS token', ['secret-value']));
        $this->assertInstanceOf(Query::class, $connection->getLastQuery());
        $this->assertStringContainsString('secret-value', $connection->showLastQuery());

        $this->setPrivateProperty(Config::class, 'instances', ['tests' => $connection]);

        Config::cleanupForWorkerMode();

        $this->assertNull($connection->getLastQuery());
        $this->assertSame('', $connection->showLastQuery());

        $this->assertInstanceOf(BaseResult::class, $connection->query('SELECT ? AS token', ['another-secret']));
        $this->assertStringContainsString('another-secret', $connection->showLastQuery());

        Config::cleanupForWorkerMode();

        $this->assertNull($connection->getLastQuery());
        $this->assertSame('', $connection->showLastQuery());
    }

    private function assertConnectionPrefix(BaseConnection $connection, string $expected): void
    {
        $this->assertSame($expected, $connection->getPrefix());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createMemoryConnection(array $overrides = []): SQLite3Connection
    {
        $connection = new SQLite3Connection(array_merge([
            'DSN'      => '',
            'database' => ':memory:',
            'DBDriver' => 'SQLite3',
            'DBDebug'  => true,
        ], $overrides));

        $connection->initialize();

        return $connection;
    }

    /**
     * @return array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string}
     */
    private static function defaultConnectionStateFlags(): array
    {
        return [
            'transEnabled'       => true,
            'transStrict'        => true,
            'transException'     => false,
            'transFailure'       => false,
            'pretend'            => false,
            'aliasedTables'      => [],
            'protectIdentifiers' => true,
            'dataCache'          => [],
            'DBPrefix'           => '',
        ];
    }

    /**
     * @return array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string}
     */
    private static function constructorOverrideFlags(): array
    {
        return [
            'transEnabled'       => false,
            'transStrict'        => false,
            'transException'     => true,
            'transFailure'       => true,
            'pretend'            => true,
            'aliasedTables'      => ['configured_alias'],
            'protectIdentifiers' => false,
            'dataCache'          => ['table_names' => ['configured_table']],
            'DBPrefix'           => 'app_',
        ];
    }

    /**
     * @return array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string}
     */
    private static function mutatedConnectionStateFlags(): array
    {
        return [
            'transEnabled'       => false,
            'transStrict'        => false,
            'transException'     => true,
            'transFailure'       => true,
            'pretend'            => true,
            'aliasedTables'      => ['legacy_alias'],
            'protectIdentifiers' => false,
            'dataCache'          => ['table_names' => ['users']],
            'DBPrefix'           => 'tenant_',
        ];
    }

    /**
     * @return array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string}
     */
    private static function mutatedConstructorOverrideStateFlags(): array
    {
        return [
            'transEnabled'       => true,
            'transStrict'        => true,
            'transException'     => false,
            'transFailure'       => false,
            'pretend'            => false,
            'aliasedTables'      => ['configured_alias', 'request_alias'],
            'protectIdentifiers' => true,
            'dataCache'          => [
                'table_names' => ['configured_table'],
                'request_key' => 'request_value',
            ],
            'DBPrefix' => 'tenant_',
        ];
    }

    /**
     * Mutates the connection state flags the way a request would.
     *
     * @param array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string} $flags
     */
    private function setConnectionStateFlags(BaseConnection $connection, array $flags): void
    {
        $connection->transEnabled = $flags['transEnabled'];
        $connection->transStrict($flags['transStrict']);
        $connection->transException($flags['transException']);
        $this->setPrivateProperty($connection, 'transFailure', $flags['transFailure']);
        $connection->pretend($flags['pretend']);
        $this->setPrivateProperty($connection, 'aliasedTables', $flags['aliasedTables']);
        $connection->protectIdentifiers = $flags['protectIdentifiers'];
        $connection->dataCache          = $flags['dataCache'];
        $connection->setPrefix($flags['DBPrefix']);
    }

    /**
     * @param array{transEnabled: bool, transStrict: bool, transException: bool, transFailure: bool, pretend: bool, aliasedTables: list<string>, protectIdentifiers: bool, dataCache: array<string, mixed>, DBPrefix: string} $expected
     */
    private function assertConnectionStateFlags(BaseConnection $connection, array $expected): void
    {
        $this->assertSame($expected['transEnabled'], $connection->transEnabled);
        $this->assertSame($expected['transStrict'], $connection->transStrict);
        $this->assertSame($expected['transException'], $this->getPrivateProperty($connection, 'transException'));
        $this->assertSame($expected['transFailure'], $this->getPrivateProperty($connection, 'transFailure'));
        $this->assertSame($expected['pretend'], $this->getPrivateProperty($connection, 'pretend'));
        $this->assertSame($expected['aliasedTables'], $this->getPrivateProperty($connection, 'aliasedTables'));
        $this->assertSame($expected['protectIdentifiers'], $connection->protectIdentifiers);
        $this->assertSame($expected['dataCache'], $connection->dataCache);
        $this->assertSame($expected['DBPrefix'], $connection->getPrefix());
    }

    /**
     * @param int $depth Current transaction depth reported by the connection.
     *
     * @return BaseConnection&MockObject
     */
    private function createConnectionMock(int &$depth): BaseConnection
    {
        $connection = $this->createMock(BaseConnection::class);
        $connection->method('__get')->willReturnCallback(static function (string $key) use (&$depth): ?int {
            return $key === 'transDepth' ? $depth : null;
        });
        $connection->method('resetTransStatus')->willReturnSelf();

        return $connection;
    }
}
