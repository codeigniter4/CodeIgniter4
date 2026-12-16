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

use CodeIgniter\Test\CIUnitTestCase;
use Config\Migrations;
use PHPUnit\Framework\Attributes\Group;
use Psr\Log\LoggerInterface;

/**
 * @internal
 */
#[Group('Others')]
final class MigrationRunnerLoggerTest extends CIUnitTestCase
{
    public function testFailedLockReleaseLogsThroughInjectedLogger(): void
    {
        $builder = $this->createMock(BaseBuilder::class);
        $builder->method('where')->willReturnSelf();
        $builder->method('delete')->willReturn(false);

        $db = $this->createMock(BaseConnection::class);
        $db->method('table')->willReturn($builder);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with('Failed to release migration lock');

        $runner = $this->getMockBuilder(MigrationRunner::class)
            ->setConstructorArgs([new Migrations(), $db, $logger])
            ->onlyMethods(['ensureLockTable'])
            ->getMock();
        $runner->method('ensureLockTable')->willReturn('migrations_lock');

        $this->getPrivateMethodInvoker($runner, 'releaseMigrationLock')();
    }
}
