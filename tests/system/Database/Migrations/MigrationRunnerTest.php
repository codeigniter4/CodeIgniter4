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

namespace CodeIgniter\Database\Migrations;

use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Database\SQLSRV\Connection as SQLSRVConnection;
use CodeIgniter\Events\Events;
use CodeIgniter\Exceptions\ConfigException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Database;
use Config\Migrations;
use org\bovigo\vfs\vfsStream;
use org\bovigo\vfs\vfsStreamDirectory;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\MigrationTestMigrations\Database\Migrations\Migration_another_migration;
use Tests\Support\MigrationTestMigrations\Database\Migrations\Migration_some_migration;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class MigrationRunnerTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh = true;

    // Do not migrate automatically, because we test migrations.
    protected $migrate = false;

    // Use specific migration files for this test case.
    protected $namespace = 'Tests\Support\MigrationTestMigrations';
    private vfsStreamDirectory $root;
    private Migrations $config;

    #[Override]
    protected function setUp(): void
    {
        $this->setUpMethods[] = 'setUpAddNamespace';

        parent::setUp();

        $this->root   = vfsStream::setup('root');
        $this->config = new Migrations();

        $this->config->enabled = true;
    }

    protected function setUpAddNamespace(): void
    {
        service('autoloader')->addNamespace(
            'Tests\Support\MigrationTestMigrations',
            SUPPORTPATH . 'MigrationTestMigrations',
        );
    }

    #[Override]
    protected function tearDown(): void
    {
        parent::tearDown();

        // To delete data with `$this->regressDatabase()`, set it true.
        $this->migrate = true;
        $this->regressDatabase();
    }

    public function testLoadsDefaultDatabaseWhenNoneSpecified(): void
    {
        $dbConfig = new Database();
        $runner   = new MigrationRunner($this->config);

        $db = $this->getPrivateProperty($runner, 'db');

        $this->assertInstanceOf(BaseConnection::class, $db);
        $database = (
            $dbConfig->tests['DBDriver'] === 'SQLite3'
            && $dbConfig->tests['database'] !== ':memory:'
            ? WRITEPATH : ''
        ) . $dbConfig->tests['database'];
        $this->assertSame(
            $database,
            $this->getPrivateProperty($db, 'database'),
        );
        $this->assertSame($dbConfig->tests['DBDriver'], $this->getPrivateProperty($db, 'DBDriver'));
    }

    public function testGetCliMessages(): void
    {
        $runner = new MigrationRunner($this->config);

        $messages = ['foo', 'bar'];

        $this->setPrivateProperty($runner, 'cliMessages', $messages);

        $this->assertSame($messages, $runner->getCliMessages());
    }

    public function testGetHistory(): void
    {
        $runner = new MigrationRunner($this->config);
        $runner->ensureTable();

        $expected = [
            'id'        => 4,
            'version'   => 'abc123',
            'class'     => 'changesomething',
            'group'     => 'default',
            'namespace' => 'App',
            'time'      => time(),
            'batch'     => 1,
        ];

        if ($this->db->DBDriver === 'SQLSRV') {
            $this->assertInstanceOf(SQLSRVConnection::class, $this->db);
            $this->db->simpleQuery('SET IDENTITY_INSERT ' . $this->db->escapeIdentifiers($this->db->schema) . '.' . $this->db->prefixTable('migrations') . ' ON');
        }

        $this->hasInDatabase('migrations', $expected);

        $history = (array) $runner->getHistory()[0];
        $history = array_map(static function ($value) {
            if (is_numeric($value)) {
                return (int) $value;
            }

            return $value;
        }, $history);

        $this->assertSame($expected, $history);

        if ($this->db->DBDriver === 'SQLSRV') {
            $this->assertInstanceOf(SQLSRVConnection::class, $this->db);
            $this->db->simpleQuery('SET IDENTITY_INSERT ' . $this->db->escapeIdentifiers($this->db->schema) . '.' . $this->db->prefixTable('migrations') . ' OFF');
            $db = $this->getPrivateProperty($runner, 'db');
            $db->table('migrations')->delete(['id' => 4]);
        }
    }

    public function testGetHistoryReturnsEmptyArrayWithNoResults(): void
    {
        $runner = new MigrationRunner($this->config);
        $runner->ensureTable();

        $this->assertSame([], $runner->getHistory());
    }

    public function testGetMigrationNumberAllDigits(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationNumber');

        $this->assertSame('20190806235100', $method('20190806235100_Foo'));
    }

    public function testGetMigrationNumberDashes(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationNumber');

        $this->assertSame('2019-08-06-235100', $method('2019-08-06-235100_Foo'));
    }

    public function testGetMigrationNumberUnderscores(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationNumber');

        $this->assertSame('2019_08_06_235100', $method('2019_08_06_235100_Foo'));
    }

    public function testGetMigrationNumberReturnsZeroIfNoneFound(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationNumber');

        $this->assertSame('0', $method('Foo'));
    }

    public function testGetMigrationNameDashes(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationName');

        $this->assertSame('Foo_bar', $method('2019-08-06-235100_Foo_bar'));
    }

    public function testGetMigrationNameUnderscores(): void
    {
        $runner = new MigrationRunner($this->config);

        $method = self::getPrivateMethodInvoker($runner, 'getMigrationName');

        $this->assertSame('Foo_bar', $method('2019_08_06_235100_Foo_bar'));
    }

    public function testSetSilentStoresValue(): void
    {
        $runner = new MigrationRunner($this->config);

        $runner->setSilent(true);
        $this->assertTrue($this->getPrivateProperty($runner, 'silent'));

        $runner->setSilent(false);
        $this->assertFalse($this->getPrivateProperty($runner, 'silent'));
    }

    public function testSetNameStoresValue(): void
    {
        $runner = new MigrationRunner($this->config);

        $runner->setName('foo');
        $this->assertSame('foo', $this->getPrivateProperty($runner, 'name'));
    }

    public function testSetGroupStoresValue(): void
    {
        $runner = new MigrationRunner($this->config);

        $runner->setGroup('foo');
        $this->assertSame('foo', $this->getPrivateProperty($runner, 'group'));
    }

    public function testSetNamespaceStoresValue(): void
    {
        $runner = new MigrationRunner($this->config);

        $runner->setNamespace('foo');
        $this->assertSame('foo', $this->getPrivateProperty($runner, 'namespace'));
    }

    public function testFindMigrationsReturnsEmptyArrayWithNoneFound(): void
    {
        $config = $this->config;
        $runner = new MigrationRunner($config);

        $this->assertSame([], $runner->findMigrations());
    }

    public function testFindMigrationsSuccessTimestamp(): void
    {
        $config = $this->config;
        $runner = new MigrationRunner($config);

        $runner = $runner->setNamespace('Tests\Support\MigrationTestMigrations');

        $mig1 = (object) [
            'version'   => '2018-01-24-102301',
            'name'      => 'Some_migration',
            'path'      => realpath(TESTPATH . '_support/MigrationTestMigrations/Database/Migrations/2018-01-24-102301_Some_migration.php'),
            'class'     => Migration_some_migration::class,
            'namespace' => 'Tests\Support\MigrationTestMigrations',
        ];
        $mig1->uid = $runner->getObjectUid($mig1);

        $mig2 = (object) [
            'version'   => '2018-01-24-102302',
            'name'      => 'Another_migration',
            'path'      => realpath(TESTPATH . '_support/MigrationTestMigrations/Database/Migrations/2018-01-24-102302_Another_migration.php'),
            'class'     => Migration_another_migration::class,
            'namespace' => 'Tests\Support\MigrationTestMigrations',
            'uid'       => '20180124102302Tests\Support\MigrationTestMigrations\Database\Migrations\Migration_another_migration',
        ];
        $mig1->uid = $runner->getObjectUid($mig1);

        $migrations = $runner->findMigrations();

        $this->assertCount(2, $migrations);
        $this->assertSame((array) $mig1, (array) array_shift($migrations));
        $this->assertSame((array) $mig2, (array) array_shift($migrations));
    }

    public function testMigrationThrowsDisabledException(): void
    {
        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Migrations have been loaded but are disabled or setup incorrectly.');

        $config          = $this->config;
        $config->enabled = false;
        $runner          = new MigrationRunner($config);

        $runner->setSilent(false);

        $runner = $runner->setNamespace('Tests\Support\MigrationTestMigrations');

        vfsStream::copyFromFileSystem(
            TESTPATH . '_support/MigrationTestMigrations/Database/Migrations',
            $this->root,
        );

        $this->expectException(ConfigException::class);
        $this->expectExceptionMessage('Migrations have been loaded but are disabled or setup incorrectly.');

        $runner->latest();
    }

    public function testVersionReturnsUpDownSuccess(): void
    {
        $forge = Database::forge();
        $forge->dropTable('foo', true);

        $config = $this->config;
        $runner = new MigrationRunner($config);
        $runner->setSilent(false);
        $runner->clearHistory();

        $runner = $runner->setNamespace('Tests\Support\MigrationTestMigrations');

        $runner->latest();
        $version = $runner->getBatchEnd($runner->getLastBatch());

        $this->assertSame('2018-01-24-102302', $version);
        $this->seeInDatabase('foo', ['key' => 'foobar']);

        $runner->regress(0);
        $version = $runner->getBatchEnd($runner->getLastBatch());

        $this->assertSame('0', $version);
        $this->assertFalse($this->db->tableExists('foo'));
    }

    public function testLatestSuccess(): void
    {
        $runner = new MigrationRunner($this->config);
        $runner->setSilent(false)
            ->setNamespace('Tests\Support\MigrationTestMigrations')
            ->clearHistory();

        $runner->latest();
        $version = $runner->getBatchEnd($runner->getLastBatch());

        $this->assertSame('2018-01-24-102302', $version);
        $this->assertTrue(db_connect()->tableExists('foo'));

        $this->seeInDatabase('migrations', [
            'batch' => 1,
        ]);
    }

    public function testRegressSuccess(): void
    {
        $forge = Database::forge();
        $forge->dropTable('foo', true);

        $runner = new MigrationRunner($this->config);
        $runner->setSilent(false)
            ->setNamespace('Tests\Support\MigrationTestMigrations')
            ->clearHistory();

        $runner->latest();
        $runner->regress();

        $version = $runner->getBatchEnd($runner->getLastBatch());

        $this->assertSame('0', $version);
        $this->assertFalse(db_connect()->tableExists('foo'));

        $history = $runner->getHistory();
        $this->assertEmpty($history);
    }

    public function testLatestTriggersEvent(): void
    {
        $forge = Database::forge();
        $forge->dropTable('foo', true);

        $runner = new MigrationRunner($this->config);
        $runner->setSilent(false)
            ->setNamespace('Tests\Support\MigrationTestMigrations');

        $result = null;

        Events::removeAllListeners();
        Events::on('migrate', static function ($arg) use (&$result): void {
            $result = $arg;
        });

        $runner->latest();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('method', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame('latest', $result['method']);
    }

    public function testRegressTriggersEvent(): void
    {
        $forge = Database::forge();
        $forge->dropTable('foo', true);

        $runner = new MigrationRunner($this->config);
        $runner->setSilent(false)
            ->setNamespace('Tests\Support\MigrationTestMigrations');

        $result = null;
        Events::removeAllListeners();
        Events::on('migrate', static function ($arg) use (&$result): void {
            $result = $arg;
        });

        $runner->latest();
        $runner->regress();

        $this->assertIsArray($result);
        $this->assertArrayHasKey('method', $result, 'Existing keys are: ' . implode(', ', array_keys($result)));
        $this->assertSame('regress', $result['method']);
    }

    public function testHistoryRecordsBatches(): void
    {
        $config = $this->config;
        $runner = new MigrationRunner($config);
        $runner->setSilent(false);
        $runner->clearHistory();
        $this->resetTables();

        $runner = $runner->setNamespace('Tests\Support\MigrationTestMigrations');

        $runner->latest();
        $version = $runner->getBatchEnd($runner->getLastBatch());

        $this->assertSame('2018-01-24-102302', $version);

        $history = $runner->getHistory('tests');

        $this->assertSame(1, (int) $history[0]->batch);
        $this->assertSame(1, (int) $history[1]->batch);

        $this->seeInDatabase('migrations', ['batch' => 1]);
    }

    public function testGetBatchVersions(): void
    {
        $config = $this->config;
        $runner = new MigrationRunner($config);
        $runner->setSilent(false);
        $runner->clearHistory();
        $this->resetTables();

        $runner = $runner->setNamespace('Tests\Support\MigrationTestMigrations');

        $runner->latest();

        $this->assertSame('2018-01-24-102301', $runner->getBatchStart(1));
        $this->assertSame('2018-01-24-102302', $runner->getBatchEnd(1));
    }

    public function testMigrationUsesSameConnectionAsMigrationRunner(): void
    {
        $config = ['database' => WRITEPATH . 'runner.sqlite', 'DBDriver' => 'SQLite3', 'DBDebug' => true];

        $database = Database::connect($config, false);
        $this->resetTables($database);

        $runner = new MigrationRunner(config(Migrations::class), $database);
        $runner->clearCliMessages();
        $runner->clearHistory();
        $runner->setNamespace('Tests\Support\MigrationTestMigrations');
        $runner->latest();

        $tables = $database->listTables();
        $database->close();

        $this->assertCount(2, $tables);
        $this->assertArrayHasKey(0, $tables, 'Existing keys are: ' . implode(', ', array_keys($tables)));
        $this->assertSame('migrations', $tables[0]);
        $this->assertArrayHasKey(1, $tables, 'Existing keys are: ' . implode(', ', array_keys($tables)));
        $this->assertSame('foo', $tables[1]);

        if (is_file($config['database'])) {
            unlink($config['database']);
        }
    }

    /**
     * @param array<string, mixed>|ConnectionInterface|string|null $db
     */
    protected function resetTables($db = null): void
    {
        $forge = Database::forge($db);

        /** @var BaseConnection $conn */
        $conn = $forge->getConnection();
        $conn->resetDataCache();

        foreach (db_connect($db)->listTables() as $table) {
            $table = str_replace('db_', '', $table);
            $forge->dropTable($table, true);
        }
    }

    public function testLatestWithLockingEnabledSucceeds(): void
    {
        $this->config->lock = true;

        $runner = new MigrationRunner($this->config);
        $runner->setNamespace('Tests\Support\MigrationTestMigrations')
            ->clearHistory();

        $this->assertTrue($runner->latest());
        $this->assertTrue($this->db->tableExists('foo'));

        $this->dontSeeInDatabase('migrations_lock', ['lock_name' => 'migration_process']);
    }

    public function testRegressWithLockingEnabled(): void
    {
        $this->config->lock = true;

        $runner = new MigrationRunner($this->config);
        $runner->setNamespace('Tests\Support\MigrationTestMigrations')
            ->clearHistory();

        // First run migrations
        $runner->latest();
        $this->assertTrue($this->db->tableExists('foo'));

        // Then regress them
        $result = $runner->regress(0);
        $this->assertTrue($result);
        $this->assertFalse($this->db->tableExists('foo'));
    }

    public function testLockAcquisitionAndReleaseBasic(): void
    {
        $this->config->lock = true;

        $runner = new MigrationRunner($this->config);

        $acquireLock = $this->getPrivateMethodInvoker($runner, 'acquireMigrationLock');
        $releaseLock = $this->getPrivateMethodInvoker($runner, 'releaseMigrationLock');

        // Should acquire lock successfully
        $this->assertTrue($acquireLock());
        $this->seeInDatabase('migrations_lock', ['lock_name' => 'migration_process']);

        // Should release successfully
        $this->assertTrue($releaseLock());
        $this->dontSeeInDatabase('migrations_lock', ['lock_name' => 'migration_process']);
    }

    public function testLockPreventsConcurrentAccess(): void
    {
        if ($this->db->DBDriver === 'SQLite3' && $this->db->database === ':memory:') {
            $this->markTestSkipped('SQLite3 :memory: is not shared between connections.');
        }

        $this->config->lock = true;

        // Create two runners with separate database connections
        $runner1 = new MigrationRunner($this->config, $this->db);
        $runner2 = new MigrationRunner($this->config, db_connect(null, false));

        $acquireLock1 = $this->getPrivateMethodInvoker($runner1, 'acquireMigrationLock');
        $releaseLock1 = $this->getPrivateMethodInvoker($runner1, 'releaseMigrationLock');
        $acquireLock2 = $this->getPrivateMethodInvoker($runner2, 'acquireMigrationLock');
        $releaseLock2 = $this->getPrivateMethodInvoker($runner2, 'releaseMigrationLock');

        // Runner1 should acquire lock successfully
        $this->assertTrue($acquireLock1());

        // Runner2 should fail to acquire lock while runner1 holds it
        $this->assertFalse($acquireLock2());

        // Release lock with runner1
        $this->assertTrue($releaseLock1());

        // Now runner2 should be able to acquire lock
        $this->assertTrue($acquireLock2());

        // Clean up
        $this->assertTrue($releaseLock2());
    }
}
