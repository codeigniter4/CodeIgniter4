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

namespace CodeIgniter\Database\Postgre;

use CodeIgniter\Database\BasePreparedQuery;
use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\SqlPlaceholderScanner;
use CodeIgniter\Exceptions\BadMethodCallException;
use Exception;
use Override;
use PgSql\Connection as PgSqlConnection;
use PgSql\Result as PgSqlResult;

/**
 * Prepared query for Postgre
 *
 * @extends BasePreparedQuery<PgSqlConnection, PgSqlResult, PgSqlResult, Connection>
 */
class PreparedQuery extends BasePreparedQuery
{
    /**
     * Stores the name this query can be
     * used under by postgres. Only used internally.
     *
     * @var string
     */
    protected $name;

    /**
     * The result resource from a successful
     * pg_exec. Or false.
     *
     * @var false|PgSqlResult
     */
    protected $result;

    /**
     * @throws Exception
     */
    #[Override]
    public function _prepare(string $sql, array $options = []): PreparedQuery
    {
        $this->name = (string) random_int(1, 10_000_000_000_000_000);

        $sql = $this->parameterize($sql);

        // Update the query object since the parameters are slightly different
        // than what was put in.
        $this->query->setQuery($sql);

        if (! $this->statement = pg_prepare($this->db->connID, $this->name, $sql)) {
            $this->errorCode   = 0;
            $this->errorString = pg_last_error($this->db->connID);

            if ($this->db->DBDebug) {
                throw $this->db->createDatabaseException($this->errorString, $this->errorCode);
            }
        }

        return $this;
    }

    #[Override]
    public function _execute(array $data): bool
    {
        if (! isset($this->statement)) {
            throw new BadMethodCallException('You must call prepare before trying to execute a prepared statement.');
        }

        foreach ($data as &$item) {
            if ($item instanceof BinaryValue) {
                $item = '\\x' . bin2hex($item->getValue());
            } elseif (is_string($item) && $this->isBinary($item)) {
                $item = pg_escape_bytea($this->db->connID, $item);
            }
        }

        $sent = pg_send_execute($this->db->connID, $this->name, $data);

        if ($sent === false || $sent === 0) {
            $this->errorCode         = 0;
            $this->errorString       = pg_last_error($this->db->connID);
            $this->databaseException = $this->db->createDatabaseException($this->errorString, $this->errorCode);

            return false;
        }

        $this->result = pg_get_result($this->db->connID);

        if ($this->result === false) {
            $this->errorCode         = 0;
            $this->errorString       = pg_last_error($this->db->connID);
            $this->databaseException = $this->db->createDatabaseException($this->errorString, $this->errorCode);

            return false;
        }

        $lastResult   = $this->result;
        $failedResult = pg_result_status($this->result) === PGSQL_FATAL_ERROR ? $this->result : null;

        while (($next = pg_get_result($this->db->connID)) !== false) {
            $lastResult = $next;

            if (! $failedResult instanceof PgSqlResult && pg_result_status($next) === PGSQL_FATAL_ERROR) {
                $failedResult = $next;
            }
        }

        $this->result = $lastResult;

        if ($failedResult instanceof PgSqlResult) {
            $sqlstate                = (string) pg_result_error_field($failedResult, PGSQL_DIAG_SQLSTATE);
            $this->errorCode         = 0;
            $this->errorString       = (string) pg_result_error($failedResult);
            $this->databaseException = $this->db->createDatabaseException($this->errorString, $sqlstate);

            if ($this->db->DBDebug) {
                throw $this->databaseException;
            }

            return false;
        }

        return true;
    }

    /**
     * @return PgSqlResult|null
     */
    #[Override]
    public function _getResult()
    {
        return $this->result;
    }

    #[Override]
    protected function _close(): bool
    {
        return pg_query($this->db->connID, 'DEALLOCATE "' . $this->db->escapeIdentifiers($this->name) . '"') !== false;
    }

    /**
     * Replaces the ? placeholders with $1, $2, etc parameters for use
     * within the prepared query.
     */
    public function parameterize(string $sql): string
    {
        $positions = (new SqlPlaceholderScanner($this->db))->findPositionalPlaceholders($sql);
        $result    = '';
        $offset    = 0;

        foreach ($positions as $index => $position) {
            $result .= substr($sql, $offset, $position - $offset) . '$' . ($index + 1);
            $offset = $position + 1;
        }

        return $result . substr($sql, $offset);
    }
}
