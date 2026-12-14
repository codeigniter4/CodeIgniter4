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

use CodeIgniter\Database\BasePreparedQuery;
use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\SqlPlaceholderScanner;
use CodeIgniter\Exceptions\BadMethodCallException;
use ErrorException;
use Override;

/**
 * Prepared query for OCI8
 *
 * @extends BasePreparedQuery<resource, resource, resource, Connection>
 */
class PreparedQuery extends BasePreparedQuery
{
    /**
     * Latest inserted table name.
     */
    private ?string $lastInsertTableName = null;

    private string $sql;

    /**
     * @var array<int, string> Native binary parameter names by position.
     */
    private array $binaryNames = [];

    #[Override]
    public function _prepare(string $sql, array $options = []): PreparedQuery
    {
        $this->sql                 = $sql;
        $this->binaryNames         = [];
        $this->lastInsertTableName = $this->db->parseInsertTableName($sql);
        $this->parseStatement($this->parameterize($sql));

        return $this;
    }

    private function parseStatement(string $sql): void
    {
        if (! $this->statement = oci_parse($this->db->connID, $sql)) {
            $error             = oci_error($this->db->connID);
            $this->errorCode   = $error['code'] ?? 0;
            $this->errorString = $error['message'] ?? '';

            if ($this->db->DBDebug) {
                throw $this->db->createDatabaseException($this->errorString, $this->errorCode);
            }
        }
    }

    #[Override]
    public function _execute(array $data): bool
    {
        if (! isset($this->statement)) {
            throw new BadMethodCallException('You must call prepare before trying to execute a prepared statement.');
        }

        $binaryNames = [];

        foreach ($data as $key => $value) {
            if ($value instanceof BinaryValue) {
                $binaryNames[$key] = BinaryParameterBinder::parameterName($key, $value->getValue());
            } elseif (is_string($value) && $this->isBinary($value)) {
                $binaryNames[$key] = BinaryParameterBinder::parameterName($key, $value, true);
            }
        }

        if ($this->binaryNames !== $binaryNames || ! is_resource($this->statement)) {
            if (is_resource($this->statement)) {
                oci_free_statement($this->statement);
            }
            $this->parseStatement($this->parameterizeSql($this->sql, $binaryNames));

            if ($this->statement === false) {
                return false;
            }
            $this->binaryNames = $binaryNames;
        }

        $cleanup = [];

        try {
            foreach (array_keys($data) as $key) {
                if (isset($binaryNames[$key])) {
                    $explicitBinary = $data[$key] instanceof BinaryValue;
                    if ($explicitBinary) {
                        $data[$key] = $data[$key]->getValue();
                    }

                    BinaryParameterBinder::bind($this->db->connID, $this->statement, ':' . $binaryNames[$key], $data[$key], $cleanup, ! $explicitBinary);
                } elseif (! oci_bind_by_name($this->statement, ':' . $key, $data[$key])) {
                    throw new ErrorException('Unable to bind a prepared parameter.');
                }
            }

            $result = oci_execute($this->statement, $this->db->commitMode);
        } catch (ErrorException $e) {
            $databaseException = $this->setDatabaseExceptionFromStatement($e);

            if ($this->db->DBDebug) {
                throw $databaseException;
            }

            return false;
        } finally {
            foreach ($cleanup as $free) {
                $free();
            }
        }

        if ($result === false) {
            $databaseException = $this->setDatabaseExceptionFromStatement();

            if ($this->db->DBDebug) {
                throw $databaseException;
            }
        }

        if ($result && $this->lastInsertTableName !== '') {
            $this->db->lastInsertedTableName = $this->lastInsertTableName;
        }

        return $result;
    }

    /**
     * @return resource|null
     */
    #[Override]
    public function _getResult()
    {
        return $this->statement;
    }

    #[Override]
    protected function _close(): bool
    {
        return ! is_resource($this->statement) || oci_free_statement($this->statement);
    }

    /**
     * Captures the native OCI statement error for shared database exception classification.
     */
    private function setDatabaseExceptionFromStatement(?ErrorException $previous = null): DatabaseException
    {
        $error                   = oci_error($this->statement);
        $this->errorCode         = $error['code'] ?? 0;
        $this->errorString       = $error['message'] ?? $previous?->getMessage() ?? '';
        $this->databaseException = $this->db->createDatabaseException($this->errorString, $this->errorCode, $previous);

        return $this->databaseException;
    }

    /**
     * Replaces the ? placeholders with :0, :1, etc parameters for use
     * within the prepared query.
     */
    public function parameterize(string $sql): string
    {
        return $this->parameterizeSql($sql, []);
    }

    /**
     * @param array<int, string> $binaryNames
     */
    private function parameterizeSql(string $sql, array $binaryNames): string
    {
        $positions = (new SqlPlaceholderScanner($this->db))->findPositionalPlaceholders($sql);
        $result    = '';
        $offset    = 0;

        foreach ($positions as $index => $position) {
            $result .= substr($sql, $offset, $position - $offset) . ':' . ($binaryNames[$index] ?? $index);
            $offset = $position + 1;
        }

        return $result . substr($sql, $offset);
    }
}
