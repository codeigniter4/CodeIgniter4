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
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockConnection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Throwable;
use TypeError;

/**
 * @internal
 */
#[Group('Others')]
final class BaseConnectionTest extends CIUnitTestCase
{
    /**
     * @var array<string, mixed>
     */
    private array $options = [
        'DSN'        => '',
        'hostname'   => 'localhost',
        'username'   => 'first',
        'password'   => 'last',
        'database'   => 'dbname',
        'DBDriver'   => 'MockDriver',
        'DBPrefix'   => 'test_',
        'pConnect'   => true,
        'DBDebug'    => true,
        'charset'    => 'utf8mb4',
        'DBCollat'   => 'utf8mb4_general_ci',
        'swapPre'    => '',
        'encrypt'    => false,
        'compress'   => false,
        'strictOn'   => true,
        'failover'   => [],
        'dateFormat' => [
            'date'     => 'Y-m-d',
            'datetime' => 'Y-m-d H:i:s',
            'time'     => 'H:i:s',
        ],
    ];

    /**
     * @var array<string, mixed>
     */
    private array $failoverOptions = [
        'DSN'      => '',
        'hostname' => 'localhost',
        'username' => 'failover',
        'password' => 'one',
        'database' => 'failover',
        'DBDriver' => 'MockDriver',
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
    ];

    public function testSavesConfigOptions(): void
    {
        $db = new MockConnection($this->options);

        $this->assertSame('localhost', $db->hostname);
        $this->assertSame('first', $db->username);
        $this->assertSame('last', $db->password);
        $this->assertSame('dbname', $db->database);
        $this->assertSame('MockDriver', $db->DBDriver);
        $this->assertTrue($db->pConnect);
        $this->assertTrue($db->DBDebug);
        $this->assertSame('utf8mb4', $db->charset);
        $this->assertSame('utf8mb4_general_ci', $db->DBCollat);
        $this->assertSame('', $db->swapPre);
        $this->assertFalse($db->encrypt);
        $this->assertFalse($db->compress);
        $this->assertTrue($db->strictOn);
        $this->assertSame([], $db->failover);
        $this->assertSame([
            'date'        => 'Y-m-d',
            'datetime'    => 'Y-m-d H:i:s',
            'datetime-ms' => 'Y-m-d H:i:s.v',
            'datetime-us' => 'Y-m-d H:i:s.u',
            'time'        => 'H:i:s',
        ], $db->dateFormat);
    }

    public function testDebugOutputMasksCredentials(): void
    {
        $db       = new MockConnection([...$this->options, 'DSN' => 'primary-dsn', 'password' => 'primary-secret']);
        $failover = [['DSN' => 'failover-dsn', 'password' => 'failover-secret']];
        $this->setPrivateProperty($db, 'failover', $failover);

        $output = print_r($db, true);
        $debug  = $db->__debugInfo();

        $this->assertStringNotContainsString('primary-dsn', $output);
        $this->assertStringNotContainsString('primary-secret', $output);
        $this->assertStringNotContainsString('failover-dsn', $output);
        $this->assertStringNotContainsString('failover-secret', $output);
        $this->assertArrayHasKey('DSN', $debug, 'Existing keys are: ' . implode(', ', array_keys($debug)));
        $this->assertSame('******************', $debug['DSN']);
        $this->assertArrayHasKey('password', $debug, 'Existing keys are: ' . implode(', ', array_keys($debug)));
        $this->assertSame('******************', $debug['password']);
        $this->assertSame('******************', $debug['failover'][0]['DSN']);
        $this->assertSame('******************', $debug['failover'][0]['password']);
        $this->assertArrayHasKey('hostname', $debug, 'Existing keys are: ' . implode(', ', array_keys($debug)));
        $this->assertSame('localhost', $debug['hostname']);
        $this->assertArrayHasKey('username', $debug, 'Existing keys are: ' . implode(', ', array_keys($debug)));
        $this->assertSame('first', $debug['username']);
        $this->assertSame('primary-dsn', $db->DSN);
        $this->assertSame('primary-secret', $db->password);
        $this->assertSame($failover, $db->failover);
    }

    public function testDebugOutputDoesNotChangeReferencedCredentials(): void
    {
        $db       = new MockConnection($this->options);
        $dsn      = 'failover-dsn';
        $password = 'failover-secret';
        $this->setPrivateProperty($db, 'failover', [['DSN' => &$dsn, 'password' => &$password]]);

        $db->__debugInfo();

        $this->assertSame('failover-dsn', $dsn);
        $this->assertSame('failover-secret', $password);
    }

    public function testDebugOutputOmitsNestedFailover(): void
    {
        $db = new MockConnection($this->options);
        $this->setPrivateProperty($db, 'failover', [['failover' => [['password' => 'nested-secret']]]]);

        $output = print_r($db, true);

        $this->assertStringNotContainsString('nested-secret', $output);
        $this->assertArrayNotHasKey('failover', $db->__debugInfo()['failover'][0]);
    }

    public function testDebugOutputKeepsEmptyCredentials(): void
    {
        $db = new MockConnection([...$this->options, 'password' => '']);

        $output = $db->__debugInfo();

        $this->assertArrayHasKey('DSN', $output, 'Existing keys are: ' . implode(', ', array_keys($output)));
        $this->assertSame('', $output['DSN']);
        $this->assertArrayHasKey('password', $output, 'Existing keys are: ' . implode(', ', array_keys($output)));
        $this->assertSame('', $output['password']);
    }

    public function testCastsStringConfigValuesToTypedProperties(): void
    {
        $db = new class ([...$this->options, 'synchronous' => '1', 'busyTimeout' => '4000', 'typedBool' => '0', 'nullInt' => 'null']) extends MockConnection {
            protected ?int $synchronous = null;
            protected ?int $busyTimeout = null;
            protected bool $typedBool   = true;
            protected ?int $nullInt     = 1;

            public function getSynchronous(): ?int
            {
                return $this->synchronous;
            }

            public function getBusyTimeout(): ?int
            {
                return $this->busyTimeout;
            }

            public function isTypedBool(): bool
            {
                return $this->typedBool;
            }

            public function getNullInt(): ?int
            {
                return $this->nullInt;
            }
        };

        $this->assertSame(1, $db->getSynchronous());
        $this->assertSame(4000, $db->getBusyTimeout());
        $this->assertFalse($db->isTypedBool());
        $this->assertNull($db->getNullInt());
    }

    public function testCastsExtendedBoolStringsToBool(): void
    {
        $db = new class ([...$this->options, 'enabledYes' => 'yes', 'enabledOn' => 'on', 'disabledNo' => 'no', 'disabledOff' => 'off']) extends MockConnection {
            protected bool $enabledYes  = false;
            protected bool $enabledOn   = false;
            protected bool $disabledNo  = true;
            protected bool $disabledOff = true;

            public function isEnabledYes(): bool
            {
                return $this->enabledYes;
            }

            public function isEnabledOn(): bool
            {
                return $this->enabledOn;
            }

            public function isDisabledNo(): bool
            {
                return $this->disabledNo;
            }

            public function isDisabledOff(): bool
            {
                return $this->disabledOff;
            }
        };

        $this->assertTrue($db->isEnabledYes());
        $this->assertTrue($db->isEnabledOn());
        $this->assertFalse($db->isDisabledNo());
        $this->assertFalse($db->isDisabledOff());
    }

    public function testCastsFalseAndTrueStandaloneUnionTypes(): void
    {
        $db = new class ([...$this->options, 'withFalse' => 'false', 'withTrue' => 'true']) extends MockConnection {
            protected false|int $withFalse = 0;
            protected int|true $withTrue   = 0;

            public function getWithFalse(): false|int
            {
                return $this->withFalse;
            }

            public function getWithTrue(): int|true
            {
                return $this->withTrue;
            }
        };

        $this->assertFalse($db->getWithFalse());
        $this->assertTrue($db->getWithTrue());
    }

    public function testCachesTypedPropertiesIncrementally(): void
    {
        $factory = static fn (array $options): MockConnection => new class ($options) extends MockConnection {
            protected ?int $synchronous = null;
            protected ?int $busyTimeout = null;

            public function getSynchronous(): ?int
            {
                return $this->synchronous;
            }

            public function getBusyTimeout(): ?int
            {
                return $this->busyTimeout;
            }
        };

        $first  = $factory([...$this->options, 'synchronous' => '1']);
        $second = $factory([...$this->options, 'busyTimeout' => '4000']);

        $this->assertSame(1, $first->getSynchronous());
        $this->assertSame(4000, $second->getBusyTimeout());
    }

    public function testInvalidStringValueForTypedPropertyThrowsTypeError(): void
    {
        $this->expectException(TypeError::class);

        new class ([...$this->options, 'synchronous' => 'not-an-int']) extends MockConnection {
            protected ?int $synchronous = null;
        };
    }

    public function testConnectionThrowExceptionWhenCannotConnect(): void
    {
        try {
            $db = new MockConnection($this->options);
            $db->shouldReturn('connect', false)->initialize();
        } catch (Throwable $e) {
            $this->assertInstanceOf(DatabaseException::class, $e);
            $this->assertStringContainsString('Unable to connect to the database.', $e->getMessage());
        }
    }

    public function testCanConnectAndStoreConnection(): void
    {
        $conn = new class () {};

        $db = new MockConnection($this->options);
        $db->shouldReturn('connect', $conn)->initialize();

        $this->assertSame($conn, $db->getConnection());
    }

    public function testCanConnectToFailoverWhenNoConnectionAvailable(): void
    {
        $options = [
            ...$this->options,
            ...['failover' => [$this->failoverOptions]],
        ];

        $conn = new class () {};

        $db = new class ($options, $conn) extends MockConnection {
            /**
             * @param array<string, mixed> $params
             */
            public function __construct(array $params, object $return)
            {
                // need to call it here before any initialization
                // we cannot do it directly in the property as objects
                // cannot be set directly in properties
                $this->shouldReturn('connect', [false, $return]);

                parent::__construct($params);
            }
        };

        $this->assertSame($conn, $db->getConnection());
        $this->assertSame('failover', $db->username);
    }

    public function testStoresConnectionTimings(): void
    {
        $start = microtime(true);

        $db = new MockConnection($this->options);
        $db->initialize();

        $this->assertGreaterThan($start, $db->getConnectStart());
        $this->assertGreaterThanOrEqual(0.0, $db->getConnectDuration());
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/5535
     */
    public function testStoresConnectionTimingsNotConnected(): void
    {
        $db = new MockConnection($this->options);

        $this->assertSame('0.000000', $db->getConnectDuration());
    }

    public function testMagicIssetTrue(): void
    {
        $db = new MockConnection($this->options);

        $this->assertSame($db->charset !== null, isset($db->charset)); // @phpstan-ignore isset.property
    }

    public function testMagicIssetFalse(): void
    {
        $db = new MockConnection($this->options);

        $this->assertFalse(isset($db->foobar)); // @phpstan-ignore property.notFound
    }

    public function testMagicGet(): void
    {
        $db = new MockConnection($this->options);

        $this->assertSame('utf8mb4', $db->charset);
    }

    public function testMagicGetMissing(): void
    {
        $db = new MockConnection($this->options);

        $this->assertNull($db->foobar); // @phpstan-ignore property.notFound
    }

    /**
     * These tests are intended to confirm the current behavior.
     * We do not know if all of these are the correct behavior.
     */
    #[DataProvider('provideProtectIdentifiers')]
    public function testProtectIdentifiers(
        bool $prefixSingle,
        bool $protectIdentifiers,
        bool $fieldExists,
        string $item,
        string $expected,
    ): void {
        $db = new MockConnection($this->options);

        $return = $db->protectIdentifiers($item, $prefixSingle, $protectIdentifiers, $fieldExists);

        $this->assertSame($expected, $return);
    }

    /**
     * @return iterable<string, array{bool, bool, bool, string, string}>
     */
    public static function provideProtectIdentifiers(): iterable
    {
        yield from [
            // $prefixSingle, $protectIdentifiers, $fieldExists, $item, $expected
            'empty string'        => [false, true, true, '', ''],
            'empty string prefix' => [true, true, true, '', '"test_"'], // Incorrect usage? or should be ''?

            'single table'        => [false, true, false, 'jobs', '"jobs"'],
            'single table prefix' => [true, true, false, 'jobs', '"test_jobs"'],

            'string'        => [false, true, true, "'Accountant'", "'Accountant'"],
            'single prefix' => [true, true, true, "'Accountant'", "'Accountant'"],

            'numbers only'        => [false, true, false, '12345', '12345'], // Should be quoted?
            'numbers only prefix' => [true, true, false, '12345', '"test_12345"'],

            'table AS alias'        => [false, true, false, 'role AS myRole', '"role" AS "myRole"'],
            'table AS alias prefix' => [true, true, false, 'role AS myRole', '"test_role" AS "myRole"'],

            'quoted table'        => [false, true, false, '"jobs"', '"jobs"'],
            'quoted table prefix' => [true, true, false, '"jobs"', '"test_jobs"'],

            'quoted table alias'        => [false, true, false, '"jobs" "j"', '"jobs" "j"'],
            'quoted table alias prefix' => [true, true, false, '"jobs" "j"', '"test_jobs" "j"'],

            'schema.table'                   => [false, true, false, 'tenant.jobs', '"tenant"."test_jobs"'],
            'schema.table prefix'            => [true, true, false, 'tenant.jobs', '"tenant"."test_jobs"'],
            'quoted schema.table prefix'     => [true, true, false, '"tenant"."test_jobs"', '"tenant"."test_jobs"'],
            'quoted schema.table no-protect' => [true, false, false, '"tenant"."test_jobs"', 'tenant.test_jobs'],

            'table.*'             => [false, true, true, 'jobs.*', '"test_jobs".*'], // Prefixed because it has segments
            'table.* prefix'      => [true, true, true, 'jobs.*', '"test_jobs".*'],
            'table.column'        => [false, true, true, 'users.id', '"test_users"."id"'], // Prefixed because it has segments
            'table.column prefix' => [true, true, true, 'users.id', '"test_users"."id"'],
            'table.column AS'     => [
                false, true, true,
                'users.id AS user_id',
                '"test_users"."id" AS "user_id"', // Prefixed because it has segments
            ],
            'table.column AS prefix' => [
                true, true, true,
                'users.id AS user_id',
                '"test_users"."id" AS "user_id"',
            ],

            'function table.column'        => [false, true, true, 'LOWER(jobs.name)', 'LOWER(jobs.name)'],
            'function table.column prefix' => [true, true, true, 'LOWER(jobs.name)', 'LOWER(jobs.name)'],

            'function only'   => [false, true, true, 'RAND()', 'RAND()'],
            'function column' => [false, true, true, 'SUM(id)', 'SUM(id)'],

            'function column AS' => [
                false, true, true,
                'COUNT(payments) AS myAlias',
                'COUNT(payments) AS myAlias',
            ],
            'function column AS prefix' => [
                true, true, true,
                'COUNT(payments) AS myAlias',
                'COUNT(payments) AS myAlias',
            ],

            'function quoted table column AS' => [
                false, true, true,
                'MAX("db"."payments") AS "payments"',
                'MAX("db"."payments") AS "payments"',
            ],

            'quoted column operator AS' => [
                false, true, true,
                '"numericValue1" + "numericValue2" AS "numericResult"',
                '"numericValue1"" + ""numericValue2" AS "numericResult"', // Cannot process correctly
            ],
            'quoted column operator AS no-protect' => [
                false, false, true,
                '"numericValue1" + "numericValue2" AS "numericResult"',
                '"numericValue1" + "numericValue2" AS "numericResult"',
            ],

            'sub query' => [
                false, true, true,
                '(SELECT SUM(payments.amount) FROM payments WHERE payments.invoice_id=4) AS amount_paid)',
                '(SELECT SUM(payments.amount) FROM payments WHERE payments.invoice_id=4) AS amount_paid)',
            ],
            'sub query with missing `)` at the end' => [
                false, true, true,
                '(SELECT MAX(advance_amount) FROM "orders" WHERE "id" > 2',
                '(SELECT MAX(advance_amount) FROM "orders" WHERE "id" > 2',
            ],
        ];
    }

    public function testProtectIdentifiersWithBracketEscapeChar(): void
    {
        $db             = new MockConnection($this->options);
        $db->escapeChar = ['[', ']'];

        $this->assertSame('[test_jobs]', $db->protectIdentifiers('jobs', true, true, false));
        $this->assertSame('[test_jobs]', $db->protectIdentifiers('[test_jobs]', true, true, false));
        $this->assertSame('test_jobs', $db->protectIdentifiers('[test_jobs]', true, false, false));
        $this->assertSame('[test_jobs].[id]', $db->protectIdentifiers('jobs.id'));
        $this->assertSame('[test_jobs].[id]', $db->protectIdentifiers('[test_jobs].[id]'));
        $this->assertSame('test_jobs.id', $db->protectIdentifiers('[test_jobs].[id]', true, false));
    }

    public function testProtectIdentifiersStripsQuotesFromDottedItemWithoutPrefix(): void
    {
        $db = new MockConnection([...$this->options, 'DBPrefix' => '']);

        $this->assertSame('public.jobs', $db->protectIdentifiers('"public"."jobs"', true, false, false));
        $this->assertSame('"public"."jobs"', $db->protectIdentifiers('"public"."jobs"', true, true, false));
    }

    /**
     * These tests are intended to confirm the current behavior.
     */
    #[DataProvider('provideEscapeIdentifiers')]
    public function testEscapeIdentifiers(string $item, string $expected): void
    {
        $db = new MockConnection($this->options);

        $return = $db->escapeIdentifiers($item);

        $this->assertSame($expected, $return);
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function provideEscapeIdentifiers(): iterable
    {
        yield from [
            // $item, $expected
            'simple'    => ['test', '"test"'],
            'with dots' => ['com.sitedb.web', '"com"."sitedb"."web"'],
        ];
    }

    #[DataProvider('provideEscapeIdentifier')]
    public function testEscapeIdentifier(string $item, string $expected): void
    {
        $db = new MockConnection($this->options);

        $return = $db->escapeIdentifier($item);

        $this->assertSame($expected, $return);
    }

    /**
     * @return iterable<string, list<string>>
     */
    public static function provideEscapeIdentifier(): iterable
    {
        yield from [
            // $item, $expected
            'simple'    => ['test', '"test"'],
            'with dots' => ['com.sitedb.web', '"com.sitedb.web"'],
        ];
    }

    public function testTableExistsReturnsFalseWhenQueryFailsAndDBDebugIsDisabled(): void
    {
        $db = new class ([...$this->options, 'DBDebug' => false]) extends MockConnection {
            protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): string
            {
                return 'SELECT 1';
            }

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                return false;
            }
        };

        $this->assertFalse($db->tableExists('any_table', false));
    }

    public function testTableExistsCachedReturnsFalseWhenListTablesFailsAndDBDebugIsDisabled(): void
    {
        $db = new class ([...$this->options, 'DBDebug' => false]) extends MockConnection {
            protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): string
            {
                return 'SELECT 1';
            }

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                return false;
            }
        };

        $this->assertFalse($db->tableExists('any_table'));
    }

    public function testListTablesReturnsFalseWhenQueryFailsAndDBDebugIsDisabled(): void
    {
        $db = new class ([...$this->options, 'DBDebug' => false]) extends MockConnection {
            protected function _listTables(bool $constrainByPrefix = false, ?string $tableName = null): string
            {
                return 'SELECT 1';
            }

            public function query(string $sql, $binds = null, bool $setEscapeFlags = true, string $queryClass = '')
            {
                return false;
            }
        };

        $this->assertFalse($db->listTables());
    }

    public function testCallFunctionDoesNotDoublePrefixAlreadyPrefixedName(): void
    {
        $db = new class ($this->options) extends MockConnection {
            protected function getDriverFunctionPrefix(): string
            {
                return 'str_';
            }
        };

        $this->assertTrue($db->callFunction('str_contains', 'CodeIgniter', 'Ignite'));
    }

    public function testCallFunctionPrefixesUnprefixedName(): void
    {
        $db = new class ($this->options) extends MockConnection {
            protected function getDriverFunctionPrefix(): string
            {
                return 'str_';
            }
        };

        $this->assertTrue($db->callFunction('contains', 'CodeIgniter', 'Ignite'));
    }

    public function testNonStrictNestedFailureRollsBackOutermostTransaction(): void
    {
        $db = $this->getMockBuilder(MockConnection::class)
            ->setConstructorArgs([$this->options])
            ->onlyMethods(['_transCommit', '_transRollback'])
            ->getMock();
        $db->expects($this->once())->method('_transRollback')->willReturn(true);
        $db->expects($this->once())->method('_transCommit')->willReturn(true);
        $db->transStrict(false);

        $db->transStart();
        $db->transStart();
        $db->handleTransStatus();

        $this->assertFalse($db->transComplete());
        $this->assertFalse($db->transComplete());

        $db->transStart();
        $this->assertTrue($db->transComplete());
    }

    public function testNonStrictFailedOutermostRollbackCannotBeCommitted(): void
    {
        $db = $this->getMockBuilder(MockConnection::class)
            ->setConstructorArgs([$this->options])
            ->onlyMethods(['_transCommit', '_transRollback'])
            ->getMock();
        $db->expects($this->exactly(2))->method('_transRollback')->willReturn(false);
        $db->expects($this->never())->method('_transCommit');
        $db->transStrict(false);

        $db->transStart();
        $db->handleTransStatus();

        $this->assertFalse($db->transComplete());
        $this->assertFalse($db->transComplete());
    }

    public function testNonStrictNextGroupCommitsAfterManualOutermostRollback(): void
    {
        $db = new MockConnection($this->options);
        $db->transStrict(false);

        $db->transBegin();
        $db->transStart();
        $db->handleTransStatus();
        $db->transComplete();
        $db->transRollback();

        $db->transStart();
        $this->assertTrue($db->transComplete());
    }

    public function testNonStrictStatusStaysFailedAfterManualRollback(): void
    {
        $db = new MockConnection($this->options);
        $db->transStrict(false);

        $db->transBegin();
        $db->handleTransStatus();
        $db->transRollback();

        $this->assertFalse($db->transStatus());
    }

    public function testNonStrictStatusResetsWhenCompletingLostTransaction(): void
    {
        $db = new MockConnection($this->options);
        $db->transStrict(false);

        $db->transStart();
        self::getPrivateMethodInvoker($db, 'abandonLostTransaction')();

        $this->assertFalse($db->transComplete());
        $this->assertTrue($db->transStatus());
    }

    public function testStrictStatusStaysFailedAfterOutermostRollback(): void
    {
        $db = new MockConnection($this->options);

        $db->transStart();
        $db->handleTransStatus();
        $db->transComplete();

        $this->assertFalse($db->transStatus());
    }
}
