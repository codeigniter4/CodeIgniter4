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

namespace CodeIgniter\Commands;

use Closure;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\Commands\Database\Migrate;
use CodeIgniter\Commands\Database\MigrateRefresh;
use CodeIgniter\Commands\Database\MigrateRollback;
use CodeIgniter\Database\MigrationRunner;
use CodeIgniter\Exceptions\RuntimeException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;

/**
 * @todo To figure out how to transfer this test to `tests/system/Commands/Database/` without breaking DatabaseLive group.
 *
 * @internal
 */
#[Group('DatabaseLive')]
final class DatabaseCommandsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use StreamFilterTrait;

    protected function tearDown(): void
    {
        Services::resetSingle('migrations');
        command('migrate:rollback');

        parent::tearDown();
    }

    protected function getBuffer(): string
    {
        return $this->getStreamFilterBuffer();
    }

    protected function clearBuffer(): void
    {
        $this->resetStreamFilterBuffer();
    }

    public function testMigrate(): void
    {
        command('migrate --all');
        $this->assertStringContainsString('Migrations complete.', $this->getBuffer());
        command('migrate:rollback');

        $this->clearBuffer();
        command('migrate -n Tests\\\\Support');
        $this->assertStringContainsString('Migrations complete.', $this->getBuffer());
    }

    public function testMigrateRollbackValidBatchNumber(): void
    {
        command('migrate --all');
        $this->clearBuffer();

        command('migrate:rollback -b 1');
        $this->assertStringContainsString('Done rolling back migrations.', $this->getBuffer());
    }

    public function testMigrateRollbackInvalidBatchNumber(): void
    {
        command('migrate --all');
        $this->clearBuffer();

        command('migrate:rollback -b x');
        $this->assertStringContainsString('Invalid batch number: x', $this->getBuffer());
    }

    public function testMigrateRollback(): void
    {
        command('migrate --all -g tests');
        $this->clearBuffer();

        command('migrate:rollback -g tests');
        $this->assertStringContainsString('Done rolling back migrations.', $this->getBuffer());
    }

    public function testMigrateRefresh(): void
    {
        command('migrate --all');
        $this->clearBuffer();

        command('migrate:refresh');
        $this->assertStringContainsString('Migrations complete.', $this->getBuffer());
    }

    /**
     * @param class-string<BaseCommand> $class
     */
    #[DataProvider('provideMigrationCommandReportsFailure')]
    public function testMigrationCommandReportsFailedResult(string $class, string $method): void
    {
        $runner = $this->createMock(MigrationRunner::class);
        $runner->method($method)->willReturn(false);
        $runner->method('getCliMessages')->willReturn(['Runner detail.']);
        Services::injectMock('migrations', $runner);

        $command = new $class(service('logger'), service('commands'));

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertStringContainsString(lang('Migrations.generalFault'), $this->getBuffer());
        $this->assertStringContainsString('Runner detail.', $this->getBuffer());
        $this->assertStringNotContainsString('Migrations complete.', $this->getBuffer());
        $this->assertStringNotContainsString('Done rolling back migrations.', $this->getBuffer());
        $this->assertFalse($this->getPrivateProperty($command, 'signalsBlocked'));
    }

    /**
     * @param class-string<BaseCommand> $class
     */
    #[DataProvider('provideMigrationCommandReportsFailure')]
    public function testMigrationCommandReportsThrownError(string $class, string $method): void
    {
        $runner = $this->createMock(MigrationRunner::class);
        $runner->method($method)->willThrowException(new RuntimeException('Migration failed.'));
        Services::injectMock('migrations', $runner);

        $command = new $class(service('logger'), service('commands'));

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertStringContainsString('Migration failed.', $this->getBuffer());
        $this->assertStringNotContainsString('Migrations complete.', $this->getBuffer());
        $this->assertStringNotContainsString('Done rolling back migrations.', $this->getBuffer());
        $this->assertFalse($this->getPrivateProperty($command, 'signalsBlocked'));
    }

    /**
     * @return iterable<string, array{class-string<BaseCommand>, string}>
     */
    public static function provideMigrationCommandReportsFailure(): iterable
    {
        yield 'migrate' => [Migrate::class, 'latest'];

        yield 'migrate:rollback' => [MigrateRollback::class, 'regress'];
    }

    /**
     * @param Closure(): bool $fail
     */
    #[DataProvider('provideMigrateRefreshFailures')]
    public function testMigrateRefreshStopsWhenRollbackFails(Closure $fail): void
    {
        $runner = $this->createMock(MigrationRunner::class);
        $runner->method('regress')->willReturnCallback($fail);
        $runner->expects($this->never())->method('latest');
        Services::injectMock('migrations', $runner);

        $command = new MigrateRefresh(service('logger'), service('commands'));

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertFalse($this->getPrivateProperty($command, 'signalsBlocked'));
    }

    /**
     * @param Closure(): bool $fail
     */
    #[DataProvider('provideMigrateRefreshFailures')]
    public function testMigrateRefreshReportsFailedMigration(Closure $fail): void
    {
        $runner = $this->createMock(MigrationRunner::class);
        $runner->method('regress')->willReturn(true);
        $runner->expects($this->once())->method('latest')->willReturnCallback($fail);
        Services::injectMock('migrations', $runner);

        $command = new MigrateRefresh(service('logger'), service('commands'));

        $this->assertSame(EXIT_ERROR, $command->run([]));
        $this->assertFalse($this->getPrivateProperty($command, 'signalsBlocked'));
    }

    /**
     * @return iterable<string, array{Closure(): bool}>
     */
    public static function provideMigrateRefreshFailures(): iterable
    {
        yield 'returns false' => [static fn (): bool => false];

        yield 'throws' => [static fn (): never => throw new RuntimeException('Migration failed.')];
    }

    public function testMigrateRefreshReturnsSuccess(): void
    {
        $runner = $this->createMock(MigrationRunner::class);
        $runner->expects($this->once())->method('regress')->willReturn(true);
        $runner->expects($this->once())->method('latest')->willReturn(true);
        Services::injectMock('migrations', $runner);

        $this->assertSame(EXIT_SUCCESS, service('commands')->run('migrate:refresh', []));
        $this->assertStringContainsString('Migrations complete.', $this->getBuffer());
    }

    public function testMigrateStatus(): void
    {
        command('migrate --all');
        $this->clearBuffer();

        command('migrate:status -g tests');
        $this->assertStringContainsString('Namespace', $this->getBuffer());
        $this->assertStringContainsString('Version', $this->getBuffer());
        $this->assertStringContainsString('Filename', $this->getBuffer());
    }

    public function testSeed(): void
    {
        command('migrate --all');
        $this->clearBuffer();

        // use '\\\\' to prevent escaping
        command('db:seed Tests\\\\Support\\\\Database\\\\Seeds\\\\CITestSeeder');
        $this->assertStringContainsString('Seeded', $this->getBuffer());
        $this->clearBuffer();

        command('db:seed Foobar.php');
        $this->assertStringContainsString('The specified seeder is not a valid file:', $this->getBuffer());
    }
}
