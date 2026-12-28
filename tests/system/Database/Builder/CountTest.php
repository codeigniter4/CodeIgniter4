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
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockConnection;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class CountTest extends CIUnitTestCase
{
    protected $db;

    protected function setUp(): void
    {
        parent::setUp();

        $this->db = new MockConnection([]);
    }

    public function testCountAll(): void
    {
        $builder = new BaseBuilder('jobs', $this->db);
        $builder->testMode();

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM "jobs"';

        $this->assertSame($expectedSQL, $builder->countAll(true));
    }

    public function testCountAllResults(): void
    {
        $builder = new BaseBuilder('jobs', $this->db);
        $builder->testMode();

        $answer = $builder->where('id >', 3)->countAllResults(false);

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM "jobs" WHERE "id" > :id:';

        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer));
    }

    public function testCountAllResultsWithGroupBy(): void
    {
        $builder = new BaseBuilder('jobs', $this->db);
        $builder->groupBy('id');
        $builder->testMode();

        $answer = $builder->where('id >', 3)->countAllResults(false);

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM ( SELECT * FROM "jobs" WHERE "id" > :id: GROUP BY "id" ) CI_count_all_results';

        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer));
    }

    /**
     * @see https://github.com/codeigniter4/CodeIgniter4/issues/3651
     */
    public function testCountAllResultsWithGroupByAndPrefix(): void
    {
        $this->db = new MockConnection(['DBPrefix' => 'ci_']);

        $builder = new BaseBuilder('jobs', $this->db);
        $builder->select('jobs.*')->where('id >', 3)->groupBy('id')->testMode();

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM ( SELECT "ci_jobs".* FROM "ci_jobs" WHERE "id" > :id: GROUP BY "id" ) CI_count_all_results';

        $answer1 = $builder->countAllResults(false);
        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer1));

        // We run the query one more time to make sure the DBPrefix is added only once
        $answer2 = $builder->countAllResults(false);
        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer2));
    }

    public function testCountAllResultsWithGroupByAndHaving(): void
    {
        $builder = new BaseBuilder('jobs', $this->db);
        $builder->groupBy('id');
        $builder->having('1=1');
        $builder->testMode();

        $answer = $builder->where('id >', 3)->countAllResults(false);

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM ( SELECT * FROM "jobs" WHERE "id" > :id: GROUP BY "id" HAVING 1 = 1 ) CI_count_all_results';

        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer));
    }

    public function testCountAllResultsWithHavingOnly(): void
    {
        $builder = new BaseBuilder('jobs', $this->db);
        $builder->having('1=1');
        $builder->testMode();

        $answer = $builder->where('id >', 3)->countAllResults(false);

        $expectedSQL = 'SELECT COUNT(*) AS "numrows" FROM "jobs" WHERE "id" > :id: HAVING 1 = 1';

        $this->assertSame($expectedSQL, str_replace("\n", ' ', $answer));
    }

    public function testCountAllResultsResetClearsLimit(): void
    {
        $queries = [];
        $db      = $this->mockConnectionWithCountResult(3, $queries);

        $builder = new BaseBuilder('jobs', $db);
        $builder->where('id >', 3)->orderBy('id', 'DESC')->limit(2, 1);

        $this->assertSame(3, $builder->countAllResults(true));

        $expectedCountSQL = 'SELECT COUNT(*) AS "numrows" FROM "jobs" WHERE "id" > :id:';
        $this->assertSame($expectedCountSQL, str_replace("\n", ' ', $queries[0]));

        // The reset builder must not keep the LIMIT from the previous query.
        $expectedSelectSQL = 'SELECT * FROM "jobs"';
        $this->assertSame($expectedSelectSQL, str_replace("\n", ' ', $builder->getCompiledSelect()));
    }

    public function testCountAllResultsWithoutResetKeepsLimitAndOrder(): void
    {
        $queries = [];
        $db      = $this->mockConnectionWithCountResult(3, $queries);

        $builder = new BaseBuilder('jobs', $db);
        $builder->where('id >', 3)->orderBy('id', 'DESC')->limit(2, 1);

        $this->assertSame(3, $builder->countAllResults(false));

        $expectedCountSQL = 'SELECT COUNT(*) AS "numrows" FROM "jobs" WHERE "id" > :id:';
        $this->assertSame($expectedCountSQL, str_replace("\n", ' ', $queries[0]));

        $expectedSelectSQL = 'SELECT * FROM "jobs" WHERE "id" > 3 ORDER BY "id" DESC  LIMIT 1, 2';
        $this->assertSame($expectedSelectSQL, str_replace("\n", ' ', $builder->getCompiledSelect()));
    }

    /**
     * @param list<string> $queries
     */
    private function mockConnectionWithCountResult(int $count, array &$queries): MockConnection
    {
        $result = $this->createMock(ResultInterface::class);
        $result->method('getRow')->willReturn((object) ['numrows' => $count]);

        $db = $this->getMockBuilder(MockConnection::class)
            ->setConstructorArgs([[]])
            ->onlyMethods(['query'])
            ->getMock();

        $db->method('query')->willReturnCallback(
            static function (string $sql) use ($result, &$queries): ResultInterface {
                $queries[] = $sql;

                return $result;
            },
        );

        return $db;
    }
}
