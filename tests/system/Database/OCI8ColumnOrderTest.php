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

use CodeIgniter\Database\OCI8\Connection;
use CodeIgniter\Test\CIUnitTestCase;
use Override;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class OCI8ColumnOrderTest extends CIUnitTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! defined('OCI_COMMIT_ON_SUCCESS')) {
            define('OCI_COMMIT_ON_SUCCESS', 32);
        }
    }

    public function testListColumnsIsOrderedByColumnPosition(): void
    {
        $db = new Connection(['DBDriver' => 'OCI8', 'username' => 'user']);

        $sql = self::getPrivateMethodInvoker($db, '_listColumns')('job');

        $this->assertStringEndsWith('ORDER BY COLUMN_ID', $sql);
    }

    public function testFieldDataIsOrderedByColumnPosition(): void
    {
        $result = $this->createMock(BaseResult::class);
        $result->method('getResultObject')->willReturn([]);

        $db = $this->getMockBuilder(Connection::class)
            ->setConstructorArgs([['DBDriver' => 'OCI8', 'username' => 'user']])
            ->onlyMethods(['query'])
            ->getMock();
        $db->expects($this->once())
            ->method('query')
            ->with($this->stringEndsWith('ORDER BY COLUMN_ID'))
            ->willReturn($result);

        self::getPrivateMethodInvoker($db, '_fieldData')('job');
    }
}
