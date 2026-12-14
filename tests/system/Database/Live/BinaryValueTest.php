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

namespace CodeIgniter\Database\Live;

use CodeIgniter\Database\BasePreparedQuery;
use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\Query;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use OCILob;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Database\BinaryTestRowsTrait;

/**
 * @internal
 */
#[Group('DatabaseLive')]
final class BinaryValueTest extends CIUnitTestCase
{
    use BinaryTestRowsTrait;
    use DatabaseTestTrait;

    #[DataProvider('provideBinaryValues')]
    public function testBindingsPreserveBytes(string $bytes): void
    {
        $sql = $this->selectBinary('?');
        $row = $this->db->query($sql, [new BinaryValue($bytes)])->getRowArray();

        $this->assertSame($bytes, $this->bytes($row['value']));

        $sql = $this->selectBinary(':binary:');
        $row = $this->db->query($sql, ['binary' => new BinaryValue($bytes)])->getRowArray();

        $this->assertSame($bytes, $this->bytes($row['value']));
        $this->assertStringNotContainsString("\0", $this->db->getLastQuery()->getQuery());
    }

    #[DataProvider('provideBinaryValues')]
    public function testBuilderPreservesBytes(string $bytes): void
    {
        $this->assertTrue($this->db->table('type_test')->insert((object) ['type_blob' => new BinaryValue($bytes)]));
        $id                  = (int) $this->db->insertID();
        $this->insertedIds[] = $id;

        $this->assertBlob($id, $bytes);

        $this->assertTrue($this->db->table('type_test')->where('id', $id)->update(['type_blob' => new BinaryValue('updated' . $bytes)]));
        $this->assertBlob($id, 'updated' . $bytes);
        $this->assertTrue($this->db->table('type_test')->where('id', $id)->set('type_blob', new BinaryValue($bytes), false)->update());
        $this->assertBlob($id, $bytes);
    }

    #[DataProvider('provideBinaryValues')]
    public function testPreparedQueriesPreserveBytes(string $bytes): void
    {
        $sql       = $this->selectBinary('?');
        $statement = $this->db->prepare(static fn ($db): Query => (new Query($db))->setQuery($sql));

        try {
            foreach ([$bytes, 'next', '', $bytes] as $value) {
                $this->assertPreparedValue($value, $statement->execute(new BinaryValue($value)));
            }
        } finally {
            $statement->close();
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideBinaryValues(): iterable
    {
        yield 'empty' => [''];

        yield 'ASCII' => ['ABC'];

        yield 'numeric ASCII' => ['00123'];

        yield 'UTF-8' => ['Zażółć'];

        yield 'NUL' => ["a\0b\0"];

        yield 'SQL syntax' => ["a'\0'); DROP TABLE type_test; --\\"];

        yield 'all bytes' => [implode('', array_map(chr(...), range(0, 255)))];

        yield 'large' => [str_repeat("\0\xff'", 20000)];
    }

    public function testBatchWritesAndDeletes(): void
    {
        $this->useExplicitIds(90001, 90002, 90003);
        $this->assertSame(2, $this->db->table('type_test')->insertBatch([
            ['id' => 90001, 'type_blob' => new BinaryValue('ASCII')],
            ['id' => 90002, 'type_blob' => new BinaryValue("a\0b")],
        ], null, 1));
        $this->assertBlob(90001, 'ASCII');
        $this->assertBlob(90002, "a\0b");

        // Batch data is embedded as literals, which Oracle limits to non-empty RAW values of 2000 bytes.
        $oracle = $this->db->DBDriver === 'OCI8';
        $short  = $oracle ? "\0" : '';
        $long   = str_repeat("\0\xff", $oracle ? 1000 : 20000);

        $this->assertSame(2, $this->db->table('type_test')->updateBatch([
            ['id' => 90001, 'type_blob' => new BinaryValue($short)],
            ['id' => 90002, 'type_blob' => new BinaryValue($long)],
        ], 'id'));
        $this->assertBlob(90001, $short);
        $this->assertBlob(90002, $long);

        $this->assertNotFalse($this->db->table('type_test')->onConstraint('id')->upsertBatch([
            ['id' => 90001, 'type_blob' => new BinaryValue('upserted')],
            ['id' => 90003, 'type_blob' => new BinaryValue("\0new")],
        ]));
        $this->assertBlob(90001, 'upserted');
        $this->assertBlob(90003, "\0new");
        $this->assertSame(2, $this->db->table('type_test')->deleteBatch([['id' => 90001], ['id' => 90003]], ['id']));
    }

    public function testPreparedWriteDiagnosticsAndRecoveryAfterFailure(): void
    {
        $this->useExplicitIds(90004, 90007);
        $this->assertTrue($this->db->table('type_test')->insert(['id' => 90004, 'type_blob' => new BinaryValue('sentinel')]));
        $queries = [];
        Events::on('DBQuery', static function (Query $query) use (&$queries): void {
            $queries[] = $query->getQuery();
        });
        $statement = $this->db->prepare(static fn ($db) => $db->table('type_test')->insert(['id' => 0, 'type_blob' => '']));
        $debug     = $this->getPrivateProperty($this->db, 'DBDebug');

        try {
            $this->disableDBDebug();
            $this->assertFalse($statement->execute(90004, new BinaryValue("a'\0b")));
            $this->setPrivateProperty($this->db, 'DBDebug', $debug);
            $this->assertTrue($statement->execute(90007, new BinaryValue("a'\0b")));
            $this->assertBlob(90004, 'sentinel');
            $this->assertBlob(90007, "a'\0b");
            $this->assertNotEmpty($queries);

            foreach ($queries as $sql) {
                $this->assertStringNotContainsString("\0", $sql);
            }
        } finally {
            $this->setPrivateProperty($this->db, 'DBDebug', $debug);
            $statement->close();
        }
    }

    public function testBinaryPredicatesAndSubqueries(): void
    {
        if ($this->db->DBDriver === 'OCI8') {
            $this->markTestSkipped('Oracle LOB equality requires DBMS_LOB.COMPARE; RAW keys are covered by model tests.');
        }

        $this->useExplicitIds(90005, 90006);
        $this->db->table('type_test')->insertBatch([
            ['id' => 90005, 'type_blob' => new BinaryValue("a'\0b")],
            ['id' => 90006, 'type_blob' => new BinaryValue('other')],
        ]);
        $this->assertSame(1, $this->db->table('type_test')->where('type_blob', new BinaryValue("a'\0b"))->countAllResults());
        $this->assertSame(1, $this->db->table('type_test')->whereIn('type_blob', [new BinaryValue("a'\0b")])->countAllResults());
        $this->assertSame(1, $this->db->table('type_test')->where('type_blob', new BinaryValue("a'\0b"), false)->countAllResults());
        $this->assertSame(1, $this->db->table('type_test')->whereIn('type_blob', [new BinaryValue("a'\0b")], false)->countAllResults());

        $subquery = $this->db->table('type_test')->select('id')->where('type_blob', new BinaryValue("a'\0b"));
        $this->assertSame(1, $this->db->table('type_test')->whereIn('id', $subquery)->countAllResults());

        $this->assertTrue($this->db->table('type_test')->where('type_blob', new BinaryValue("a'\0b"))->delete());
        $this->assertSame(0, $this->db->table('type_test')->where('id', 90005)->countAllResults());
    }

    public function testPreparedParameterCanChangeBetweenBinaryAndText(): void
    {
        $statement = $this->db->prepare(fn ($db): Query => (new Query($db))->setQuery($this->selectBinary('?')));

        try {
            foreach ([new BinaryValue('ABC'), 'text', new BinaryValue("\0")] as $value) {
                $expected = $value instanceof BinaryValue ? $value->getValue() : $value;
                $this->assertPreparedValue($expected, $statement->execute($value));
            }
        } finally {
            $statement->close();
        }
    }

    public function testPreparedQueryCanBeReusedAfterFreeResult(): void
    {
        $statement = $this->db->prepare(fn ($db): Query => (new Query($db))->setQuery($this->selectBinary('?')));
        $this->assertInstanceOf(BasePreparedQuery::class, $statement);

        try {
            foreach (["a\0", "b\xff"] as $bytes) {
                $result = $statement->execute(new BinaryValue($bytes));
                $this->assertInstanceOf(ResultInterface::class, $result);
                $this->assertSame($bytes, $this->bytes($result->getRowArray()['value']));
                $result->freeResult();
            }

            $this->assertPreparedValue('text', $statement->execute('text'));
        } finally {
            $statement->close();
        }
    }

    public function testPreparedQueryCanBeClosedAfterFreeResult(): void
    {
        $statement = $this->db->prepare(fn ($db): Query => (new Query($db))->setQuery($this->selectBinary('?')));
        $this->assertInstanceOf(BasePreparedQuery::class, $statement);

        $result = $statement->execute(new BinaryValue("a\0"));
        $this->assertInstanceOf(ResultInterface::class, $result);
        $result->freeResult();

        $this->assertTrue($statement->close());
    }

    public function testRepeatedQueryPreservesBytesAcrossRawAndBlobSizes(): void
    {
        $sql = $this->selectBinary('?');

        foreach (['a', str_repeat("\xff", 2000), '', str_repeat("\0", 2001), 'b'] as $bytes) {
            $result = $this->db->query($sql, [new BinaryValue($bytes)]);
            $this->assertSame($bytes, $this->bytes($result->getRowArray()['value']));
            $result->freeResult();
        }
    }

    public function testScalarSubqueryPreservesBinaryBindings(): void
    {
        // Oracle limits a RAW literal to 2000 bytes.
        $bytes    = str_repeat("a\0", $this->db->DBDriver === 'OCI8' ? 1000 : 3000);
        $subquery = $this->db->newQuery()->select(new RawSql($this->db->escape(new BinaryValue($bytes))));
        $outer    = $this->db->newQuery();
        if ($this->db->DBDriver === 'OCI8') {
            $prefix = $this->db->getPrefix();
            $this->db->setPrefix('');

            try {
                $subquery->from('DUAL');
                $outer->from('DUAL');
            } finally {
                $this->db->setPrefix($prefix);
            }
        }

        $row = $outer->selectSubquery($subquery, 'value')->get()->getRowArray();
        $this->assertSame($bytes, $this->bytes($row['value']));
    }

    public function testInsertFromBinaryQueryData(): void
    {
        $this->useExplicitIds(90008, 90009);
        $this->db->table('type_test')->insert(['id' => 90008, 'type_blob' => new BinaryValue("source\0")]);
        $source = $this->db->table('type_test')->select(new RawSql('90009 AS id'))->select('type_blob')->where('id', 90008);

        $this->assertNotFalse($this->db->table('type_test')->setQueryAsData($source, null, ['id', 'type_blob'])->insertBatch());
        $this->assertBlob(90009, "source\0");
    }

    public function testSingleRowBatchAndUpsertWithBinaryField(): void
    {
        $this->useExplicitIds(90010);
        $this->assertSame(1, $this->db->table('type_test')->insertBatch(['type_blob' => new BinaryValue('initial'), 'id' => 90010]));

        $this->assertNotFalse($this->db->table('type_test')->onConstraint('id')
            ->upsert(['id' => 90010, 'type_blob' => new BinaryValue("incoming\0")]));
        $this->assertBlob(90010, "incoming\0");
    }

    private function selectBinary(string $placeholder): string
    {
        $cast = $this->db->DBDriver === 'Postgre' ? '::bytea' : '';

        return 'SELECT ' . $placeholder . $cast . ' AS ' . $this->db->escapeIdentifiers('value')
            . ($this->db->DBDriver === 'OCI8' ? ' FROM DUAL' : '');
    }

    private function bytes(mixed $value): string
    {
        if ($value instanceof OCILob) {
            return $value->load();
        }

        return $this->db->DBDriver === 'Postgre' ? pg_unescape_bytea($value) : $value;
    }

    private function assertPreparedValue(string $expected, bool|ResultInterface $result): void
    {
        $this->assertInstanceOf(ResultInterface::class, $result);
        $this->assertSame($expected, $this->bytes($result->getRowArray()['value']));

        // OCI8 and SQLSRV share the handle with the prepared statement, which the caller closes.
        if (! in_array($this->db->DBDriver, ['OCI8', 'SQLSRV'], true)) {
            $result->freeResult();
        }
    }

    private function assertBlob(int $id, string $expected): void
    {
        $row = $this->db->table('type_test')->select('type_blob')->where('id', $id)->get()->getRowArray();

        $this->assertSame($expected, $this->bytes($row['type_blob']));
    }
}
