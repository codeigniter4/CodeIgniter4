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
use CodeIgniter\Database\OCI8\BinaryParameterBinder;
use CodeIgniter\Database\SQLite3\Connection;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockConnection;
use PHPUnit\Framework\Attributes\Group;
use WeakReference;

/**
 * @internal
 */
#[Group('Others')]
final class BinaryQueryTest extends CIUnitTestCase
{
    public function testNativeBindingsDoNotChangeDiagnosticSql(): void
    {
        $db     = new Connection(['database' => ':memory:']);
        $binary = new BinaryValue("a'\0b");
        $query  = (new Query($db))->setQuery("SELECT :bin:, ':ci_raw_0:', :bin: -- :bin:", ['bin' => $binary]);

        try {
            $diagnostic         = $query->getQuery();
            [$sql, $parameters] = $query->getBinaryQuery(BinaryParameterBinder::parameterName(...));

            $this->assertSame("SELECT :ci_raw_0, ':ci_raw_0:', :ci_raw_0 -- :bin:", $sql);
            $this->assertSame(['ci_raw_0' => $binary], $parameters);
            $this->assertSame($diagnostic, $query->getQuery());

            $query->setBinds(['bin' => 'text']);
            [$sql, $parameters] = $query->getBinaryQuery(BinaryParameterBinder::parameterName(...));
            $this->assertSame([], $parameters);
            $this->assertSame("SELECT 'text', ':ci_raw_0:', 'text' -- :bin:", $sql);
        } finally {
            $db->close();
        }
    }

    public function testArrayAndPositionalBinaryParameters(): void
    {
        $db = new Connection(['database' => ':memory:']);
        $a  = new BinaryValue('');
        $b  = new BinaryValue('ASCII');

        try {
            $query              = (new Query($db))->setQuery('SELECT ? IN ?', [$a, [$a, $b]]);
            [$sql, $parameters] = $query->getBinaryQuery(BinaryParameterBinder::parameterName(...));

            $this->assertSame('SELECT :ci_blob_0 IN (:ci_blob_1,:ci_raw_2)', $sql);
            $this->assertSame([$a, $a, $b], array_values($parameters));
        } finally {
            $db->close();
        }
    }

    public function testUnusedBinaryParametersAreNotSentToTheDriver(): void
    {
        $db     = new Connection(['database' => ':memory:']);
        $binary = new BinaryValue('used');

        try {
            $query              = (new Query($db))->setQuery('SELECT :value:', ['value' => $binary, 'unused' => new BinaryValue('unused')]);
            [$sql, $parameters] = $query->getBinaryQuery(BinaryParameterBinder::parameterName(...));

            $this->assertSame('SELECT :ci_raw_0', $sql);
            $this->assertSame(['ci_raw_0' => $binary], $parameters);
        } finally {
            $db->close();
        }
    }

    public function testBinaryCompilationDoesNotRetainRequestData(): void
    {
        $db     = new Connection(['database' => ':memory:']);
        $binary = new BinaryValue(str_repeat('binary', 1000));
        $weak   = WeakReference::create($binary);
        $query  = (new Query($db))->setQuery('SELECT ?', [$binary]);

        $query->getBinaryQuery(BinaryParameterBinder::parameterName(...));
        unset($binary, $query);
        $this->assertNull($weak->get());
        $db->close();
    }

    public function testSetDataAcceptsSingleAndBatchedRowsWithBinaryFirstField(): void
    {
        $db  = new Connection(['database' => ':memory:']);
        $row = ['payload' => new BinaryValue("a\0b"), 'id' => 1];

        try {
            foreach ([$row, (object) $row, [$row], [(object) $row]] as $set) {
                $batch = $db->table('documents')->testMode()->setData($set)->insertBatch();
                $this->assertIsArray($batch);
                $this->assertStringContainsString("X'610062'", $batch[0]);
            }
        } finally {
            $db->close();
        }
    }

    public function testBuilderEmbedsBinaryLiteralsOutsideBindings(): void
    {
        $db     = new Connection(['database' => ':memory:']);
        $binary = new BinaryValue("a\0b");

        try {
            $batch = $db->table('documents')->testMode()->setData([['payload' => $binary]], false)->insertBatch();
            $this->assertIsArray($batch);
            $this->assertStringContainsString("X'610062'", $batch[0]);

            $outer = $db->table('documents')->whereIn('id', $db->table('documents')->select('id')->where('payload', $binary));
            $this->assertStringContainsString("= X'610062'", $outer->getCompiledSelect());
        } finally {
            $db->close();
        }
    }

    public function testUnsupportedDriverReportsBinaryCapability(): void
    {
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Binary values are not supported');

        (new MockConnection([]))->escape(new BinaryValue('ASCII'));
    }
}
