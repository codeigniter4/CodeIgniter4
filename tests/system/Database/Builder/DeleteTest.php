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

namespace CodeIgniter\Database\Builder;

use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\OCI8\Builder as OCI8Builder;
use CodeIgniter\Database\Postgre\Builder as PostgreBuilder;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockConnection;
use CodeIgniter\Test\Mock\MockQuery;
use Override;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class DeleteTest extends CIUnitTestCase
{
    protected $db;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->db = new MockConnection([]);
    }

    public function testDelete(): void
    {
        $builder = $this->db->table('jobs');

        $answer = $builder->testMode()->delete(['id' => 1], null, true);

        $expectedSQL   = 'DELETE FROM "jobs" WHERE "id" = :id:';
        $expectedBinds = [
            'id' => [
                1,
                true,
            ],
        ];

        $this->assertSameSql($expectedSQL, $answer);
        $this->assertSame($expectedBinds, $builder->getBinds());
    }

    public function testGetCompiledDelete(): void
    {
        $builder = $this->db->table('jobs');

        $builder->where('id', 1);
        $sql = $builder->getCompiledDelete();

        $expectedSQL = <<<'EOL'
            DELETE FROM "jobs"
            WHERE "id" = 1
            EOL;
        $this->assertSame($expectedSQL, $sql);
    }

    public function testGetCompiledDeleteWithTableAlias(): void
    {
        $builder = $this->db->table('jobs j');

        $builder->where('id', 1);
        $sql = $builder->getCompiledDelete();

        $expectedSQL = <<<'EOL'
            DELETE FROM "jobs"
            WHERE "id" = 1
            EOL;
        $this->assertSame($expectedSQL, $sql);
    }

    public function testGetCompiledDeleteWithLimit(): void
    {
        $builder = $this->db->table('jobs');

        $sql = $builder->where('id', 1)->limit(10)->getCompiledDelete();

        $expectedSQL = <<<'EOL'
            DELETE FROM "jobs"
            WHERE "id" = 1 LIMIT 10
            EOL;
        $this->assertSame($expectedSQL, $sql);
    }

    public function testDeleteBatchEscapesWhereBinds(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $data = [
            ['id' => 1, 'name' => 'Derek J'],
            ['id' => 2, 'name' => 'Ahmadinejad'],
        ];

        // A user-controlled value that would break out of the query if it
        // were substituted into the SQL unescaped.
        $malicious = "anything' OR '1'='1";

        $db->shouldReturn('execute', new class () {});
        $builder->setData($data, null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.name', $malicious)
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        // The bound value must be escaped and quoted as a single string literal:
        // it is wrapped in single quotes and the inner quotes are doubled, so it
        // cannot break out of the literal and inject SQL.
        $this->assertStringContainsString("'anything'' OR ''1''", $query->getQuery());
        $this->assertStringNotContainsString("= anything' OR '1'='1", $query->getQuery());
    }

    public function testDeleteBatchDoesNotReplaceNamedBindsInsideEscapedValue(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $data = [
            ['id' => 1, 'name' => 'Derek J'],
            ['id' => 2, 'name' => 'Ahmadinejad'],
        ];

        $db->shouldReturn('execute', new class () {});
        $builder->setData($data, null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.name = ' . $db->escape(':jobs.status:'))
            ->where('jobs.status', ' OR is_admin OR ')
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        $this->assertStringContainsString('"jobs"."name" = \':jobs.status:\'', $query->getQuery());
        $this->assertStringContainsString('"jobs"."status" = \' OR is_admin OR \'', $query->getQuery());
    }

    public function testDeleteBatchWithRawSqlWhere(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $db->shouldReturn('execute', new class () {});
        $builder->setData([['id' => 1, 'name' => 'Derek J']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where(new RawSql('jobs.name IS NOT NULL AND jobs.id <> :jobs.id:'))
            ->where('jobs.id', 1)
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        $this->assertStringContainsString("WHERE jobs.name IS NOT NULL AND jobs.id <> 1\nAND \"jobs\".\"id\" = 1", $query->getQuery());
    }

    public function testDeleteBatchDoesNotReplaceTablePlaceholderInsideWhereBind(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $db->shouldReturn('execute', new class () {});
        $builder->setData([['id' => 1, 'name' => ' OR 1=1 -- ']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status', 'x{:_table_:}y')
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        $this->assertStringContainsString('"jobs"."status" = \'x{:_table_:}y\'', $query->getQuery());
        $this->assertStringNotContainsString("'xSELECT 1", $query->getQuery());
    }

    public function testDeleteBatchDoesNotReplaceTablePlaceholderInsideEscapedWhere(): void
    {
        $db = new MockConnection([]);

        $sql = (new BaseBuilder('jobs', $db))->testMode()
            ->setData([
                ['id' => 1, 'name' => ' OR 1=1 OR '],
                ['id' => 2, 'name' => 'safe'],
            ], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status = ' . $db->escape('x{:_table_:}y'))
            ->deleteBatch(null, null, 1);

        $this->assertCount(2, $sql);
        $this->assertStringContainsString('"jobs"."status" = \'x{:_table_:}y\'', $sql[0]);
        $this->assertStringContainsString('"jobs"."status" = \'x{:_table_:}y\'', $sql[1]);
        $this->assertStringNotContainsString("'xSELECT 1", $sql[0]);
        $this->assertStringNotContainsString("'xSELECT 2", $sql[1]);
        $this->assertStringContainsString("SELECT 1 \"id\", ' OR 1=1 OR ' \"name\"", $sql[0]);
        $this->assertStringContainsString("SELECT 2 \"id\", 'safe' \"name\"", $sql[1]);
    }

    public function testDeleteBatchReplacesOnlyItsOwnTablePlaceholder(): void
    {
        $db = new MockConnection([]);

        $sql = (new BaseBuilder('jobs{:_table_:}', $db))->testMode()
            ->setData([['id' => 1]], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->deleteBatch();

        $this->assertStringContainsString('DELETE "jobs{:_table_:}" FROM "jobs{:_table_:}"', $sql[0]);
        $this->assertStringContainsString("INNER JOIN (\nSELECT 1 \"id\"", $sql[0]);
    }

    public function testDeleteBatchDoesNotReplaceNamedBindsInsideBatchData(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $db->shouldReturn('execute', new class () {});
        $builder->setData([['id' => 1, 'name' => ':jobs.status:']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status', ' OR 1=1 -- ')
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        $this->assertStringContainsString("SELECT 1 \"id\", ':jobs.status:' \"name\"", $query->getQuery());
        $this->assertStringContainsString('"jobs"."status" = \' OR 1=1 -- \'', $query->getQuery());
    }

    public function testDeleteBatchPostgreDoesNotReplaceTablePlaceholderInsideWhereBind(): void
    {
        $db = new class (['DBDriver' => 'Postgre']) extends MockConnection {
            #[Override]
            protected function _fieldData(string $table): array
            {
                return [
                    (object) ['name' => 'id', 'type' => 'integer', 'max_length' => 32],
                    (object) ['name' => 'name', 'type' => 'text', 'max_length' => null],
                ];
            }
        };

        $sql = (new PostgreBuilder('jobs', $db))->testMode()
            ->setData([['id' => 1, 'name' => ' OR 1=1 -- ']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status', 'x{:_table_:}y')
            ->deleteBatch();

        $this->assertStringContainsString("SELECT 1 \"id\", CAST(' OR 1=1 -- ' AS TEXT) \"name\"", $sql[0]);
        $this->assertStringContainsString('AND "jobs"."status" = \'x{:_table_:}y\'', $sql[0]);
        $this->assertStringNotContainsString("'xSELECT 1", $sql[0]);
    }

    public function testDeleteBatchPostgreDoesNotReplaceTablePlaceholderInsideEscapedWhere(): void
    {
        $db = new class (['DBDriver' => 'Postgre']) extends MockConnection {
            #[Override]
            protected function _fieldData(string $table): array
            {
                return [
                    (object) ['name' => 'id', 'type' => 'integer', 'max_length' => 32],
                    (object) ['name' => 'name', 'type' => 'text', 'max_length' => null],
                ];
            }
        };

        $sql = (new PostgreBuilder('jobs', $db))->testMode()
            ->setData([['id' => 1, 'name' => ' OR 1=1 OR ']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status = ' . $db->escape('x{:_table_:}y'))
            ->deleteBatch();

        $this->assertStringContainsString("CAST(' OR 1=1 OR ' AS TEXT)", $sql[0]);
        $this->assertStringContainsString('AND "jobs"."status" = \'x{:_table_:}y\'', $sql[0]);
        $this->assertStringNotContainsString("'xSELECT 1", $sql[0]);
    }

    public function testDeleteBatchOCI8QuotesDefaultAlias(): void
    {
        $db  = new MockConnection(['DBDriver' => 'OCI8']);
        $sql = (new OCI8Builder('jobs', $db))->testMode()->deleteBatch([['id' => 1]], ['id']);

        $this->assertStringContainsString(') "_u"', $sql[0]);
        $this->assertStringContainsString('"jobs"."id" = "_u"."id"', $sql[0]);
    }

    public function testDeleteBatchOCI8DoesNotReplaceTablePlaceholderInsideEscapedWhere(): void
    {
        $db = new class (['DBDriver' => 'OCI8']) extends MockConnection {
            #[Override]
            protected function _fieldData(string $table): array
            {
                return [
                    (object) ['name' => 'id', 'type' => 'NUMBER', 'max_length' => 32],
                    (object) ['name' => 'name', 'type' => 'VARCHAR2', 'max_length' => 100],
                ];
            }
        };

        $sql = (new OCI8Builder('jobs', $db))->testMode()
            ->setData([['id' => 1, 'name' => ' OR 1=1 OR ']], null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.status = ' . $db->escape('x{:_table_:}y'))
            ->deleteBatch();

        $this->assertStringContainsString("TO_CHAR(' OR 1=1 OR ')", $sql[0]);
        $this->assertStringContainsString('AND "jobs"."status" = \'x{:_table_:}y\'', $sql[0]);
        $this->assertStringNotContainsString("'xSELECT CAST", $sql[0]);
    }

    public function testDeleteBatchEscapesMultipleWhereBinds(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $data = [
            ['id' => 1, 'name' => 'Derek J'],
            ['id' => 2, 'name' => 'Ahmadinejad'],
        ];

        $db->shouldReturn('execute', new class () {});
        $builder->setData($data, null, 'data')
            ->onConstraint(['id' => 'id'])
            ->where('jobs.name', "anything' OR '1'='1")
            ->where('jobs.id', 1)
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        // The bound value is substituted after the operators are formatted,
        // so the value itself is never rewritten (`'1'='1` keeps no spaces).
        $this->assertStringContainsString('"jobs"."name" = \'anything\'\' OR \'\'1\'\'=\'\'1\'', $query->getQuery());
        $this->assertStringContainsString('"jobs"."id" = 1', $query->getQuery());
    }

    public function testDeleteBatchEscapesWhereInBinds(): void
    {
        $db      = new MockConnection([]);
        $builder = new BaseBuilder('jobs', $db);

        $data = [
            ['id' => 1, 'name' => 'Derek J'],
            ['id' => 2, 'name' => 'Ahmadinejad'],
        ];

        $db->shouldReturn('execute', new class () {});
        $builder->setData($data, null, 'data')
            ->onConstraint(['id' => 'id'])
            ->whereIn('jobs.name', ["anything' OR '1'='1", 'Ahmadinejad'])
            ->deleteBatch();

        $query = $db->getLastQuery();
        $this->assertInstanceOf(MockQuery::class, $query);

        $this->assertStringContainsString("IN ('anything'' OR ''1''=''1','Ahmadinejad')", $query->getQuery());
        $this->assertStringNotContainsString("IN anything' OR '1'='1", $query->getQuery());
    }

    public function testDeleteBatchPostgreCastsPositionalAndMappedConstraints(): void
    {
        $db = new class (['DBDriver' => 'Postgre']) extends MockConnection {
            #[Override]
            protected function _fieldData(string $table): array
            {
                return [
                    (object) ['name' => 'id', 'type' => 'integer', 'max_length' => 32],
                    (object) ['name' => 'name', 'type' => 'text', 'max_length' => null],
                ];
            }
        };

        $positional = (new PostgreBuilder('jobs', $db))->testMode()
            ->setData([['id' => 1], ['id' => '2'], ['id' => 1.4]], null, 'data')
            ->onConstraint('id')
            ->deleteBatch();

        $expected = <<<'EOF'
            DELETE FROM "jobs"
            USING (
            SELECT 1 "id" UNION ALL
            SELECT CAST('2' AS INTEGER) "id" UNION ALL
            SELECT 1.4 "id"
            ) "data"
            WHERE "jobs"."id" = "data"."id"
            EOF;

        $this->assertSame($expected, rtrim($positional[0]));

        $mapped = (new PostgreBuilder('jobs', $db))->testMode()
            ->setData([['value' => 'x'], ['value' => 5]], null, 'data')
            ->onConstraint(['name' => 'value'])
            ->deleteBatch();

        $expected = <<<'EOF'
            DELETE FROM "jobs"
            USING (
            SELECT CAST('x' AS TEXT) "value" UNION ALL
            SELECT CAST(5 AS TEXT) "value"
            ) "data"
            WHERE "jobs"."name" = CAST("data"."value" AS TEXT)
            EOF;

        $this->assertSame($expected, rtrim($mapped[0]));
    }
}
