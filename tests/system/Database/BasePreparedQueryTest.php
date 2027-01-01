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

use CodeIgniter\Database\MySQLi\Connection as MySQLiConnection;
use CodeIgniter\Database\OCI8\Connection as OCI8Connection;
use CodeIgniter\Database\OCI8\PreparedQuery as OCI8PreparedQuery;
use CodeIgniter\Database\Postgre\Connection as PostgreConnection;
use CodeIgniter\Database\Postgre\PreparedQuery as PostgrePreparedQuery;
use CodeIgniter\Database\SQLSRV\Connection as SQLSRVConnection;
use CodeIgniter\Database\SQLSRV\PreparedQuery as SQLSRVPreparedQuery;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\Mock\MockConnection;
use Override;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Mock\MockPreparedQuery;

/**
 * @internal
 */
#[Group('Others')]
final class BasePreparedQueryTest extends CIUnitTestCase
{
    public function testExecuteDetectsWriteTypeFromOriginalQuery(): void
    {
        $query = $this->createPreparedQuery();
        $query->prepare('INSERT INTO documents (payload) VALUES (?)');

        // A bound value must not affect how the statement is classified.
        $this->assertTrue($query->execute('foo RETURNING bar'));
    }

    public function testExecuteClassifiesWriteWithoutRenderingBinaryParameters(): void
    {
        // MockConnection cannot render binary literals. A native write does not need one.
        $query = $this->createPreparedQuery();
        $query->prepare('INSERT INTO documents (payload) VALUES (?)');

        $this->assertTrue($query->execute(new BinaryValue("a\0\xff")));
    }

    public function testPrepareConvertsNamedPlaceholdersToPositionalPlaceholders(): void
    {
        $query = $this->createPreparedQuery();

        $query->prepare('SELECT * FROM users WHERE id = :id: AND name = :name');

        $this->assertSame('SELECT * FROM users WHERE id = ? AND name = ?', $query->preparedSql);
    }

    public function testPrepareDoesNotConvertPostgreStyleCastSyntax(): void
    {
        $query = $this->createPreparedQuery();

        $query->prepare('SELECT :name::text AS name, :time:::date AS updated, created_at::timestamp AS created FROM users WHERE id = :id:');

        $this->assertSame(
            'SELECT ?::text AS name, ?::date AS updated, created_at::timestamp AS created FROM users WHERE id = ?',
            $query->preparedSql,
        );
    }

    public function testPrepareDoesNotConvertTimeLikeLiterals(): void
    {
        $query = $this->createPreparedQuery();

        $query->prepare("SELECT '12:34' AS time_value, :id: AS id");

        $this->assertSame("SELECT '12:34' AS time_value, ? AS id", $query->preparedSql);
    }

    public function testPreparePreservesNamedPlaceholdersInQuotedTextAndComments(): void
    {
        $query = $this->createPreparedQuery();
        $query->prepare(<<<'SQL'
            SELECT 'it''s a:b and :name:' AS "a:name:", `b:name` /* :name: */
            -- :name
            FROM users WHERE id = :id: AND name = :name
            SQL);

        $this->assertSame(<<<'SQL'
            SELECT 'it''s a:b and :name:' AS "a:name:", `b:name` /* :name: */
            -- :name
            FROM users WHERE id = ? AND name = ?
            SQL, $query->preparedSql);
    }

    public function testPreparePreservesNamedPlaceholderInsideBackslashEscapedString(): void
    {
        $db = new class ([]) extends MySQLiConnection {
            #[Override]
            protected function _escapeString(string $str): string
            {
                return addslashes($str);
            }
        };
        $query = new MockPreparedQuery($db);

        $query->prepare("SELECT 'A\\' :name:' AS literal, :name: AS bound_value");

        $this->assertSame("SELECT 'A\\' :name:' AS literal, ? AS bound_value", $query->preparedSql);
    }

    public function testPostgreParameterizeNumbersOnlyPlaceholders(): void
    {
        $db = new class ([]) extends PostgreConnection {
            #[Override]
            protected function _escapeString(string $str): string
            {
                return addslashes($str);
            }
        };
        $query = new PostgrePreparedQuery($db);

        $sql = <<<'SQL'
            SELECT '?', E'it\'s ?', "ok?", $$a?$$, $tag$b?$tag$, ?::text /* /* ? */ ? */
            -- ?
            , ?
            SQL;

        $this->assertSame(<<<'SQL'
            SELECT '?', E'it\'s ?', "ok?", $$a?$$, $tag$b?$tag$, $1::text /* /* ? */ ? */
            -- ?
            , $2
            SQL, $query->parameterize($sql));
    }

    public function testPostgreParameterizeRecognizesLineCommentEndings(): void
    {
        $query = new PostgrePreparedQuery(new PostgreConnection([]));

        foreach (['CR' => "\r", 'LF' => "\n", 'CRLF' => "\r\n"] as $name => $lineEnd) {
            $this->assertSame(
                "SELECT \$1 -- ?{$lineEnd}, \$2",
                $query->parameterize("SELECT ? -- ?{$lineEnd}, ?"),
                $name,
            );
        }
    }

    public function testOCI8ParameterizeNumbersOnlyPlaceholders(): void
    {
        if (! defined('OCI_COMMIT_ON_SUCCESS')) {
            define('OCI_COMMIT_ON_SUCCESS', 32);
        }

        $query = new OCI8PreparedQuery(new OCI8Connection([]));

        $this->assertSame(
            "SELECT q'[it's ?]', :0 AS \"ok?\", :1 /* ? */ FROM dual",
            $query->parameterize("SELECT q'[it's ?]', ? AS \"ok?\", ? /* ? */ FROM dual"),
        );
    }

    public function testSQLSRVParameterizeCountsOnlyPlaceholders(): void
    {
        $query        = new SQLSRVPreparedQuery(new SQLSRVConnection([]));
        $parameterize = self::getPrivateMethodInvoker($query, 'parameterize');

        $this->assertSame([null, null], $parameterize("SELECT '?', ? AS [ok?], ? /* /* ? */ ? */ -- ?", []));
    }

    public function testSQLSRVParameterizeRecognizesLineCommentEndings(): void
    {
        $query        = new SQLSRVPreparedQuery(new SQLSRVConnection([]));
        $parameterize = self::getPrivateMethodInvoker($query, 'parameterize');

        foreach (['CR' => "\r", 'LF' => "\n", 'CRLF' => "\r\n"] as $name => $lineEnd) {
            $this->assertSame([null, null], $parameterize("SELECT ? -- ?{$lineEnd}, ?", []), $name);
        }
    }

    private function createPreparedQuery(): MockPreparedQuery
    {
        return new MockPreparedQuery(new MockConnection([]));
    }
}
