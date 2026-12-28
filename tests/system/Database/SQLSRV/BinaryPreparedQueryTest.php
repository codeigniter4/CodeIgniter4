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

namespace CodeIgniter\Database\SQLSRV;

use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Test\CIUnitTestCase;
use Override;
use PHPUnit\Framework\Attributes\Group;

/**
 * @internal
 */
#[Group('Others')]
final class BinaryPreparedQueryTest extends CIUnitTestCase
{
    public static bool $intercept   = false;
    public static bool $failPrepare = false;

    /**
     * @var list<array{sql: string, parameters: array<int, mixed>, statement: resource}>
     */
    public static array $preparations = [];

    /**
     * @var list<list<mixed>>
     */
    public static array $executions = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        if (! extension_loaded('sqlsrv')) {
            $this->markTestSkipped('SQLSRV type constructors require ext-sqlsrv.');
        }

        self::$intercept = true;
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (self::$preparations as $preparation) {
            if (is_resource($preparation['statement'])) {
                fclose($preparation['statement']);
            }
        }
        self::$preparations = [];
        self::$executions   = [];
        self::$intercept    = false;
        self::$failPrepare  = false;

        parent::tearDown();
    }

    public function testBinaryBindingAndParameterTypeTransitions(): void
    {
        $query = new PreparedQuery(new Connection([]));
        $query->prepare('SELECT ?');

        $this->assertTrue($query->_execute([new BinaryValue("a\0b")]));
        $this->assertCount(2, self::$preparations);
        $parameter = self::$preparations[1]['parameters'][0];
        $this->assertArrayHasKey(2, $parameter, 'Existing keys are: ' . implode(', ', array_keys($parameter)));
        $this->assertSame(SQLSRV_PHPTYPE_STRING(SQLSRV_ENC_BINARY), $parameter[2]);
        $this->assertArrayHasKey(3, $parameter, 'Existing keys are: ' . implode(', ', array_keys($parameter)));
        $this->assertSame(SQLSRV_SQLTYPE_VARBINARY('max'), $parameter[3]);
        $this->assertSame([["a\0b"]], self::$executions);

        $this->assertTrue($query->_execute([new BinaryValue('')]));
        $this->assertCount(2, self::$preparations);
        $this->assertSame([''], self::$executions[1]);

        $this->assertTrue($query->_execute(['text']));
        $this->assertCount(3, self::$preparations);
        $this->assertSame(['text'], self::$executions[2]);
        $this->assertTrue($query->close());
    }

    public function testFailedTypeChangeCanBeRetried(): void
    {
        $db = $this->createPartialMock(Connection::class, ['error', 'getAllErrorMessages']);
        $db->method('error')->willReturn(['code' => 1, 'message' => 'prepare failed']);
        $db->method('getAllErrorMessages')->willReturn('prepare failed');
        $this->setPrivateProperty($db, 'DBDebug', false);
        $query = new PreparedQuery($db);
        $query->prepare('SELECT ?');

        self::$failPrepare = true;
        $this->assertFalse($query->_execute([new BinaryValue('ABC')]));
        $this->assertTrue($query->_execute([new BinaryValue('ABC')]));
        $this->assertSame([['ABC']], self::$executions);
        $this->assertTrue($query->close());
    }
}

/**
 * @param false|resource    $connection
 * @param array<int, mixed> $parameters
 *
 * @return false|resource
 */
function sqlsrv_prepare($connection, string $sql, array $parameters)
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \sqlsrv_prepare($connection, $sql, $parameters);
    }

    if (BinaryPreparedQueryTest::$failPrepare) {
        BinaryPreparedQueryTest::$failPrepare = false;

        return false;
    }

    $statement                               = fopen('php://temp', 'r+b');
    BinaryPreparedQueryTest::$preparations[] = ['sql' => $sql, 'parameters' => $parameters, 'statement' => $statement];

    return $statement;
}

/**
 * @param resource $statement
 */
function sqlsrv_execute($statement): bool
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \sqlsrv_execute($statement);
    }

    $parameters                            = BinaryPreparedQueryTest::$preparations[array_key_last(BinaryPreparedQueryTest::$preparations)]['parameters'];
    BinaryPreparedQueryTest::$executions[] = array_map(static fn ($parameter) => is_array($parameter) ? $parameter[0] : $parameter, $parameters);

    return true;
}

/**
 * @param resource $statement
 */
function sqlsrv_free_stmt($statement): bool
{
    return BinaryPreparedQueryTest::$intercept ? fclose($statement) : \sqlsrv_free_stmt($statement);
}
