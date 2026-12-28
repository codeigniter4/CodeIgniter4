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

namespace CodeIgniter\Database\OCI8;

use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use ErrorException;
use OCILob;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use Tests\Support\Mock\BinaryLob;

/**
 * @internal
 */
#[Group('Others')]
final class BinaryPreparedQueryTest extends CIUnitTestCase
{
    public static bool $intercept       = false;
    public static bool $failWrite       = false;
    public static bool $failExecute     = false;
    public static int $failDescriptorAt = 0;
    public static string $sql           = '';

    /**
     * @var list<BinaryLob>
     */
    public static array $lobs = [];

    /**
     * @var list<resource>
     */
    public static array $resources = [];

    /**
     * @var array<string, array{mixed, int}>
     */
    public static array $binds = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // These symbolic constants are used only by the intercepted OCI calls.
        foreach (['OCI_COMMIT_ON_SUCCESS', 'OCI_D_LOB', 'OCI_TEMP_BLOB', 'OCI_B_BLOB', 'SQLT_BIN', 'SQLT_CHR'] as $index => $constant) {
            if (! defined($constant)) {
                define($constant, $index + 1);
            }
        }

        self::$intercept = true;
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach (self::$resources as $resource) {
            if (is_resource($resource)) {
                fclose($resource);
            }
        }
        self::$resources        = [];
        self::$lobs             = [];
        self::$binds            = [];
        self::$intercept        = false;
        self::$failExecute      = false;
        self::$failDescriptorAt = 0;
        self::$sql              = '';

        parent::tearDown();
    }

    #[RequiresPhpExtension('oci8')]
    public function testDecoderLoadsNativeLob(): void
    {
        $lob = $this->createMock(OCILob::class);
        $lob->expects($this->once())->method('load')->willReturn("a\0\xff");

        $this->assertSame("a\0\xff", (new Connection([]))->decodeBinary($lob));
    }

    #[RequiresPhpExtension('oci8')]
    public function testDecoderReportsLobReadFailure(): void
    {
        $lob = $this->createMock(OCILob::class);
        $lob->expects($this->once())->method('load')->willReturn(false);
        $this->expectException(DatabaseException::class);
        $this->expectExceptionMessage('Unable to read a binary LOB.');

        (new Connection([]))->decodeBinary($lob);
    }

    public function testPreparedBindsRawAndMultipleLobsAndFreesEveryDescriptor(): void
    {
        $query = new PreparedQuery(new Connection([]));
        $query->prepare('INSERT INTO binary_test VALUES (?, ?, ?)');

        $this->assertTrue($query->_execute([new BinaryValue("a\0b"), new BinaryValue(''), new BinaryValue(str_repeat('b', 5000))]));
        $this->assertSame(["a\0b", SQLT_BIN], self::$binds[':ci_raw_0']);
        $this->assertCount(2, self::$lobs);
        $this->assertSame('', self::$lobs[0]->bytes);
        $this->assertSame(str_repeat('b', 5000), self::$lobs[1]->bytes);

        foreach (self::$lobs as $lob) {
            $this->assertTrue($lob->freed);
        }
        $this->assertTrue($query->close());
    }

    public function testPreparedStatementIsReusedUntilBinaryBindTypesChange(): void
    {
        $query = new PreparedQuery(new Connection([]));
        $query->prepare('SELECT ?, ? FROM DUAL');

        try {
            $this->assertTrue($query->_execute([new BinaryValue('a'), 'text']));
            $this->assertTrue($query->_execute([new BinaryValue(str_repeat('b', 2000)), 'text']));
            $this->assertCount(2, self::$resources);

            $this->assertTrue($query->_execute([new BinaryValue(''), 'text']));
            $this->assertTrue($query->_execute([new BinaryValue(str_repeat('c', 2001)), 'text']));
            $this->assertCount(3, self::$resources);
            $this->assertFalse(is_resource(self::$resources[1]));
            $this->assertSame(OCI_B_BLOB, self::$binds[':ci_blob_0'][1]);

            $this->assertTrue($query->_execute([new BinaryValue('a'), 'text']));
            $this->assertSame(SQLT_BIN, self::$binds[':ci_raw_0'][1]);
            $this->assertTrue($query->_execute(['text', new BinaryValue('b')]));
            $this->assertCount(5, self::$resources);
            $this->assertSame(SQLT_CHR, self::$binds[':0'][1]);
            $this->assertSame(SQLT_BIN, self::$binds[':ci_raw_1'][1]);
        } finally {
            $query->close();
        }
    }

    public function testDescriptorAllocationFailureFreesEarlierDescriptors(): void
    {
        $query = new PreparedQuery(new Connection([]));
        $query->prepare('INSERT INTO binary_test VALUES (?, ?)');
        self::$failDescriptorAt = 2;

        try {
            $query->_execute([new BinaryValue(''), new BinaryValue('')]);
            $this->fail('Descriptor allocation must fail.');
        } catch (DatabaseException) {
            $this->assertCount(1, self::$lobs);
            $this->assertTrue(self::$lobs[0]->freed);
        } finally {
            $query->close();
        }
    }

    public function testOrdinaryQueriesBindLobsAndDoNotLeakParameters(): void
    {
        $db                = new Connection([]);
        self::$resources[] = $db->connID = fopen('php://temp', 'r+b');
        $this->assertTrue($db->query('INSERT INTO binary_test VALUES (?, ?)', [new BinaryValue(''), new BinaryValue(str_repeat('a', 5000))]));
        $this->assertStringContainsString(':ci_blob_0', self::$sql);
        $this->assertCount(2, self::$binds);

        foreach (self::$lobs as $lob) {
            $this->assertTrue($lob->freed);
        }

        $this->assertTrue($db->query('INSERT INTO binary_test VALUES (?)', ['text']));
        $this->assertSame([], self::$binds);
        $this->assertStringContainsString("'text'", self::$sql);
    }

    public function testOrdinaryQueryWriteFailureFreesLobAndRestoresExecutionMode(): void
    {
        $db                = new Connection([]);
        self::$resources[] = $db->connID = fopen('php://temp', 'r+b');
        $this->setPrivateProperty($db, 'DBDebug', false);
        self::$failWrite = true;

        $this->assertFalse($db->query('INSERT INTO binary_test VALUES (?)', [new BinaryValue('')]));
        $this->assertTrue(self::$lobs[0]->freed);
        self::$failWrite = false;
        $this->assertTrue($db->query('INSERT INTO binary_test VALUES (?)', ['after failure']));
        $this->assertSame([], self::$binds);
    }

    public function testExecutionFailureStillFreesEveryLob(): void
    {
        $query = new PreparedQuery(new Connection([]));
        $query->prepare('INSERT INTO binary_test VALUES (?, ?)');
        self::$failExecute = true;

        try {
            $query->_execute([new BinaryValue(''), new BinaryValue('')]);
            $this->fail('Execution must fail.');
        } catch (DatabaseException) {
            $this->assertCount(2, self::$lobs);

            foreach (self::$lobs as $lob) {
                $this->assertTrue($lob->freed);
            }
        } finally {
            $query->close();
        }
    }
}

/**
 * @param false|resource $connection
 *
 * @return false|resource
 */
function oci_parse($connection, string $sql)
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \oci_parse($connection, $sql);
    }
    BinaryPreparedQueryTest::$sql         = $sql;
    BinaryPreparedQueryTest::$binds       = [];
    BinaryPreparedQueryTest::$resources[] = $statement = fopen('php://temp', 'r+b');

    return $statement;
}

/**
 * @param resource $statement
 */
function oci_bind_by_name($statement, string $name, mixed &$value, int $length = -1, ?int $type = null): bool
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \oci_bind_by_name($statement, $name, $value, $length, $type ?? 0);
    }
    BinaryPreparedQueryTest::$binds[$name] = [$value, $type ?? SQLT_CHR];

    return true;
}

/**
 * @param false|resource $connection
 *
 * @return BinaryLob|false|OCILob
 */
function oci_new_descriptor($connection, int $type): BinaryLob|bool|OCILob
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \oci_new_descriptor($connection, $type);
    }
    if (count(BinaryPreparedQueryTest::$lobs) + 1 === BinaryPreparedQueryTest::$failDescriptorAt) {
        return false;
    }
    BinaryPreparedQueryTest::$lobs[] = $lob = new BinaryLob();
    $lob->writeSucceeds              = ! BinaryPreparedQueryTest::$failWrite;

    return $lob;
}

/**
 * @param resource $statement
 */
function oci_execute($statement, ?int $mode = null): bool
{
    if (! BinaryPreparedQueryTest::$intercept) {
        return \oci_execute($statement, $mode ?? OCI_COMMIT_ON_SUCCESS);
    }
    if (BinaryPreparedQueryTest::$failExecute) {
        throw new ErrorException('mock execution failure');
    }

    return true;
}

/**
 * @param resource|null $statement
 *
 * @return array{code: int, message: string}|false
 */
function oci_error($statement = null): array|bool
{
    return BinaryPreparedQueryTest::$intercept ? ['code' => 1, 'message' => 'mock OCI failure'] : \oci_error($statement);
}

/**
 * @param resource $statement
 */
function oci_free_statement($statement): bool
{
    return BinaryPreparedQueryTest::$intercept ? fclose($statement) : \oci_free_statement($statement);
}

/**
 * @param resource $statement
 */
function oci_set_prefetch($statement, int $rows): bool
{
    return BinaryPreparedQueryTest::$intercept || \oci_set_prefetch($statement, $rows);
}
