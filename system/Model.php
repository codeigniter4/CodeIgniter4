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

namespace CodeIgniter;

use Closure;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Database\BaseConnection;
use CodeIgniter\Database\BaseResult;
use CodeIgniter\Database\BinaryValue;
use CodeIgniter\Database\ConnectionInterface;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Database\Exceptions\DataException;
use CodeIgniter\Database\Exceptions\UniqueConstraintViolationException;
use CodeIgniter\Database\Query;
use CodeIgniter\Database\RawSql;
use CodeIgniter\Database\ResultInterface;
use CodeIgniter\DataCaster\Cast\BinaryCast;
use CodeIgniter\DataConverter\DataConverter;
use CodeIgniter\Entity\Entity;
use CodeIgniter\Exceptions\BadMethodCallException;
use CodeIgniter\Exceptions\InvalidArgumentException;
use CodeIgniter\Exceptions\ModelException;
use CodeIgniter\Validation\ValidationInterface;
use Config\Database;
use Config\Feature;
use Generator;
use Override;
use stdClass;
use Throwable;

/**
 * The Model class extends BaseModel and provides additional
 * convenient features that makes working with a SQL database
 * table less painful.
 *
 * It will:
 *      - automatically connect to database
 *      - allow intermingling calls to the builder
 *      - removes the need to use Result object directly in most cases
 *
 * @property-read BaseConnection $db
 *
 * @phpstan-type WhenCallback        callable(BaseBuilder, mixed): mixed
 * @phpstan-type WhenDefaultCallback callable(BaseBuilder): mixed
 *
 * @phpstan-import-type row_array from BaseModel
 *
 * @method $this groupBy($by, ?bool $escape = null)
 * @method $this groupEnd()
 * @method $this groupStart()
 * @method $this having($key, $value = null, ?bool $escape = null)
 * @method $this havingBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this havingGroupEnd()
 * @method $this havingGroupStart()
 * @method $this havingIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this havingLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this havingNotBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this havingNotIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this join(RawSql|string $table, RawSql|string $cond, string $type = '', ?bool $escape = null)
 * @method $this like($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this likeAny(list<RawSql|string> $fields, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this limit(?int $value = null, ?int $offset = 0)
 * @method $this notGroupStart()
 * @method $this notHavingGroupStart()
 * @method $this notHavingLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this notLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this offset(int $offset)
 * @method $this orderBy(string $orderBy, string $direction = '', ?bool $escape = null)
 * @method $this orGroupStart()
 * @method $this orHaving($key, $value = null, ?bool $escape = null)
 * @method $this orHavingBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this orHavingGroupStart()
 * @method $this orHavingIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this orHavingLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this orHavingNotBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this orHavingNotIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this orLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this orLikeAny(list<RawSql|string> $fields, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this orNotGroupStart()
 * @method $this orNotHavingGroupStart()
 * @method $this orNotHavingLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this orNotLike($field, string $match = '', string $side = 'both', ?bool $escape = null, bool $insensitiveSearch = false)
 * @method $this orWhere($key, $value = null, ?bool $escape = null)
 * @method $this orWhereBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this orWhereColumn(string $first, string $second, ?bool $escape = null)
 * @method $this orWhereExists($subquery)
 * @method $this orWhereIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this orWhereNotBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this orWhereNotExists($subquery)
 * @method $this orWhereNotIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this select($select = '*', ?bool $escape = null)
 * @method $this selectAvg(string $select = '', string $alias = '')
 * @method $this selectCount(string $select = '', string $alias = '')
 * @method $this selectMax(string $select = '', string $alias = '')
 * @method $this selectMin(string $select = '', string $alias = '')
 * @method $this selectSum(string $select = '', string $alias = '')
 * @method $this when($condition, WhenCallback $callback, ?WhenDefaultCallback $defaultCallback = null)
 * @method $this whenNot($condition, WhenCallback $callback, ?WhenDefaultCallback $defaultCallback = null)
 * @method $this where($key, $value = null, ?bool $escape = null)
 * @method $this whereBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this whereColumn(string $first, string $second, ?bool $escape = null)
 * @method $this whereExists($subquery)
 * @method $this whereIn(?string $key = null, $values = null, ?bool $escape = null)
 * @method $this whereNotBetween(?string $key = null, array<array-key, mixed>|null $values = null, ?bool $escape = null)
 * @method $this whereNotExists($subquery)
 * @method $this whereNotIn(?string $key = null, $values = null, ?bool $escape = null)
 */
class Model extends BaseModel
{
    /**
     * Name of database table.
     *
     * @var string
     */
    protected $table;

    /**
     * The table's primary key.
     *
     * @var string
     */
    protected $primaryKey = 'id';

    /**
     * Whether primary key uses auto increment.
     *
     * @var bool
     */
    protected $useAutoIncrement = true;

    /**
     * Query Builder object.
     *
     * @var BaseBuilder|null
     */
    protected $builder;

    /**
     * Holds information passed in via 'set'
     * so that we can capture it (not the builder)
     * and ensure it gets validated first.
     *
     * @var array{escape: array<array-key, bool|null>, data: row_array}|array{}
     */
    protected $tempData = [];

    /**
     * Escape array that maps usage of escape
     * flag for every parameter.
     *
     * @var array<array-key, bool|null>
     */
    protected $escape = [];

    /**
     * Builder method names that should not be used in the Model.
     *
     * @var list<string>
     */
    private array $builderMethodsNotAvailable = [
        'getCompiledInsert',
        'getCompiledSelect',
        'getCompiledUpdate',
        'hasLimitOffsetOrUnion',
    ];

    public function __construct(?ConnectionInterface $db = null, ?ValidationInterface $validation = null)
    {
        /** @var BaseConnection $db */
        $db ??= Database::connect($this->DBGroup);

        $this->db = $db;

        parent::__construct($validation);
    }

    /**
     * Specify the table associated with a model.
     *
     * @return $this
     */
    public function setTable(string $table)
    {
        $this->table = $table;

        return $this;
    }

    #[Override]
    protected function doFind(bool $singleton, $id = null)
    {
        $builder = $this->builder();
        $useCast = $this->useCasts();

        if ($useCast) {
            $returnType = $this->tempReturnType;
            $this->asArray();
        }

        if ($this->tempUseSoftDeletes) {
            $builder->where($this->table . '.' . $this->deletedField, null);
        }

        $row  = null;
        $rows = [];

        if (is_array($id)) {
            $rows = $this->getReadResult($builder->whereIn($this->table . '.' . $this->primaryKey, $id))
                ->getResult($this->tempReturnType);
        } elseif ($singleton) {
            $row = $this->getReadResult($builder->where($this->table . '.' . $this->primaryKey, $id))
                ->getFirstRow($this->tempReturnType);
        } else {
            $rows = $this->getReadResult($builder)->getResult($this->tempReturnType);
        }

        if ($useCast) {
            $this->tempReturnType = $returnType;

            if ($singleton) {
                if ($row === null) {
                    return null;
                }

                return $this->convertToReturnType($row, $returnType);
            }

            foreach ($rows as $i => $row) {
                $rows[$i] = $this->convertToReturnType($row, $returnType);
            }

            return $rows;
        }

        if ($singleton) {
            return $row;
        }

        return $rows;
    }

    #[Override]
    protected function doFindColumn(string $columnName)
    {
        return $this->select($columnName)->asArray()->find();
    }

    /**
     * {@inheritDoc}
     *
     * Works with the current Query Builder instance.
     */
    #[Override]
    protected function doFindAll(?int $limit = null, int $offset = 0)
    {
        $limitZeroAsAll = config(Feature::class)->limitZeroAsAll ?? true; // @phpstan-ignore nullCoalesce.property
        if ($limitZeroAsAll) {
            $limit ??= 0;
        }

        $builder = $this->builder();

        $useCast = $this->useCasts();
        if ($useCast) {
            $returnType = $this->tempReturnType;
            $this->asArray();
        }

        if ($this->tempUseSoftDeletes) {
            $builder->where($this->table . '.' . $this->deletedField, null);
        }

        $results = $this->getReadResult($builder->limit($limit, $offset))->getResult($this->tempReturnType);

        if ($useCast) {
            foreach ($results as $i => $row) {
                $results[$i] = $this->convertToReturnType($row, $returnType);
            }

            $this->tempReturnType = $returnType;
        }

        return $results;
    }

    /**
     * {@inheritDoc}
     *
     * Will take any previous Query Builder calls into account
     * when determining the result set.
     */
    #[Override]
    protected function doFirst()
    {
        $builder = $this->builder();

        $useCast = $this->useCasts();
        if ($useCast) {
            $returnType = $this->tempReturnType;
            $this->asArray();
        }

        if ($this->tempUseSoftDeletes) {
            $builder->where($this->table . '.' . $this->deletedField, null);
        } elseif ($this->useSoftDeletes && ($builder->QBGroupBy === []) && $this->primaryKey !== '') {
            $builder->groupBy($this->table . '.' . $this->primaryKey);
        }

        // Some databases, like PostgreSQL, need order
        // information to consistently return correct results.
        if ($builder->QBGroupBy !== [] && ($builder->QBOrderBy === []) && $this->primaryKey !== '') {
            $builder->orderBy($this->table . '.' . $this->primaryKey, 'asc');
        }

        $row = $this->getReadResult($builder->limit(1, 0))->getFirstRow($this->tempReturnType);

        if ($useCast && $row !== null) {
            $row = $this->convertToReturnType($row, $returnType);

            $this->tempReturnType = $returnType;
        }

        return $row;
    }

    /**
     * @param BaseBuilder<BaseConnection> $builder
     *
     * @return ResultInterface<mixed, mixed>
     */
    private function getReadResult(BaseBuilder $builder): ResultInterface
    {
        $result = $builder->get();
        if ($result instanceof ResultInterface) {
            return $result;
        }

        // Query Builder can return false when database exceptions are suppressed.
        $error   = $this->db->error();
        $message = $error['message'] === '' ? 'The database query failed.' : $error['message'];

        throw new DatabaseException($message, is_int($error['code']) ? $error['code'] : 0);
    }

    #[Override]
    protected function doInsert(array $row)
    {
        $escape       = $this->escape;
        $this->escape = [];

        // Require non-empty primaryKey when
        // not using auto-increment feature
        if (! $this->useAutoIncrement) {
            if (! isset($row[$this->primaryKey])) {
                throw DataException::forEmptyPrimaryKey('insert');
            }

            // Validate the primary key value (arrays not allowed for insert)
            $this->validateID($row[$this->primaryKey], false);
        }

        $builder = $this->builder();

        // Must use the set() method to ensure to set the correct escape flag
        foreach ($row as $key => $val) {
            $builder->set($key, $val, $escape[$key] ?? null);
        }

        if ($this->allowEmptyInserts && $row === []) {
            $table = $this->db->protectIdentifiers($this->table, true, null, false);
            if ($this->db->getPlatform() === 'MySQLi') {
                $sql = 'INSERT INTO ' . $table . ' VALUES ()';
            } elseif ($this->db->getPlatform() === 'OCI8') {
                $allFields = $this->db->protectIdentifiers(
                    array_map(
                        static fn (stdClass $row) => $row->name,
                        $this->db->getFieldData($this->table),
                    ),
                    false,
                    true,
                );

                $sql = sprintf(
                    'INSERT INTO %s (%s) VALUES (%s)',
                    $table,
                    implode(',', $allFields),
                    substr(str_repeat(',DEFAULT', count($allFields)), 1),
                );
            } else {
                $sql = 'INSERT INTO ' . $table . ' DEFAULT VALUES';
            }

            $result = $this->db->query($sql);
        } else {
            $result = $builder->insert();
        }

        // If insertion succeeded then save the insert ID
        if ($result) {
            $this->insertID = $this->useAutoIncrement ? $this->db->insertID() : $row[$this->primaryKey];
        }

        return $result;
    }

    #[Override]
    protected function doInsertBatch(?array $set = null, ?bool $escape = null, int $batchSize = 100, bool $testing = false)
    {
        if (is_array($set) && ! $this->useAutoIncrement) {
            foreach ($set as $row) {
                // Require non-empty $primaryKey when
                // not using auto-increment feature
                if (! isset($row[$this->primaryKey])) {
                    throw DataException::forEmptyPrimaryKey('insertBatch');
                }

                // Validate the primary key value
                $this->validateID($row[$this->primaryKey], false);
            }
        }

        return $this->builder()->testMode($testing)->insertBatch($set, $escape, $batchSize);
    }

    #[Override]
    protected function doUpdate($id = null, $row = null): bool
    {
        $escape       = $this->escape;
        $this->escape = [];

        $builder = $this->builder();

        if (is_array($id) && $id !== []) {
            $builder = $builder->whereIn($this->table . '.' . $this->primaryKey, $id);
        }

        // Must use the set() method to ensure to set the correct escape flag
        foreach ($row as $key => $val) {
            $builder->set($key, $val, $escape[$key] ?? null);
        }

        if ($builder->getCompiledQBWhere() === []) {
            throw new DatabaseException(
                'Updates are not allowed unless they contain a "where" or "like" clause.',
            );
        }

        return $builder->update();
    }

    #[Override]
    protected function doUpdateBatch(?array $set = null, ?string $index = null, int $batchSize = 100, bool $returnSQL = false)
    {
        return $this->builder()->testMode($returnSQL)->updateBatch($set, $index, $batchSize);
    }

    #[Override]
    protected function doDelete($id = null, bool $purge = false)
    {
        $set     = [];
        $builder = $this->builder();

        if (is_array($id) && $id !== []) {
            $builder = $builder->whereIn($this->primaryKey, $id);
        }

        if ($this->useSoftDeletes && ! $purge) {
            if ($builder->getCompiledQBWhere() === []) {
                throw new DatabaseException(
                    'Deletes are not allowed unless they contain a "where" or "like" clause.',
                );
            }

            $builder->where($this->deletedField);

            $set[$this->deletedField] = $this->setDate();

            if ($this->useTimestamps && $this->updatedField !== '') {
                $set[$this->updatedField] = $this->setDate();
            }

            return $builder->update($set);
        }

        return $builder->delete();
    }

    #[Override]
    protected function doPurgeDeleted()
    {
        return $this->builder()
            ->where($this->table . '.' . $this->deletedField . ' IS NOT NULL')
            ->delete();
    }

    #[Override]
    protected function doOnlyDeleted()
    {
        $this->builder()->where($this->table . '.' . $this->deletedField . ' IS NOT NULL');
    }

    #[Override]
    protected function doReplace(?array $row = null, bool $returnSQL = false)
    {
        return $this->builder()->testMode($returnSQL)->replace($row);
    }

    /**
     * {@inheritDoc}
     *
     * The return array should be in the following format:
     *  `['source' => 'message']`.
     * This method works only with dbCalls.
     */
    #[Override]
    protected function doErrors(): array
    {
        // $error is always ['code' => string|int, 'message' => string]
        $error = $this->db->error();

        if ((int) $error['code'] === 0) {
            return [];
        }

        return [$this->db::class => $error['message']];
    }

    #[Override]
    public function getIdValue($row)
    {
        // A row holds a single key. Read its bytes before an Entity cast formats them.
        if ($this->hasBinaryPrimaryKey()) {
            $id = $this->extractIdValue($row);

            return $id === null ? null : BinaryCast::set($id);
        }

        if ($row instanceof Entity && $row->{$this->primaryKey} === null) {
            return null;
        }

        return $this->extractIdValue($row);
    }

    #[Override]
    public function find($id = null)
    {
        return parent::find($this->prepareBinaryId($id));
    }

    #[Override]
    public function delete($id = null, bool $purge = false)
    {
        return parent::delete($this->prepareBinaryId($id, allowRawSql: true), $purge);
    }

    /**
     * Apply the same cast as a row write to each explicit binary key.
     * A null argument means no ID was supplied.
     */
    private function prepareBinaryId(mixed $id, bool $allowRawSql = false): mixed
    {
        if ($id === null || ! $this->hasBinaryPrimaryKey()) {
            return $id;
        }

        $cast = static fn (mixed $value): BinaryValue|RawSql => $allowRawSql && $value instanceof RawSql
            ? $value
            : BinaryCast::set($value);

        return is_array($id) ? array_map($cast, $id) : $cast($id);
    }

    private function hasBinaryPrimaryKey(): bool
    {
        return isset($this->converter?->getBinaryFields()[$this->primaryKey]);
    }

    /**
     * Returns the primary key exactly as the row holds it.
     *
     * @param object|row_array $row
     */
    private function extractIdValue($row): mixed
    {
        $primaryKey = null;

        if ($row instanceof Entity) {
            $cast = $row->cast();
            $row->cast(false);

            try {
                $primaryKey = $row->{$this->primaryKey};
            } finally {
                $row->cast($cast);
            }
        } elseif (is_object($row) && isset($row->{$this->primaryKey})) {
            $primaryKey = $row->{$this->primaryKey};
        } elseif (is_array($row) && isset($row[$this->primaryKey])) {
            $primaryKey = $row[$this->primaryKey];
        }

        return $primaryKey;
    }

    #[Override]
    public function countAllResults(bool $reset = true, bool $test = false)
    {
        $this->prepareSoftDeleteQuery($reset);

        return $this->builder()->testMode($test)->countAllResults($reset);
    }

    /**
     * Explains the current Model query.
     *
     * @return BaseResult|false|Query|string Returns a SQL string if in test mode.
     */
    public function explain(bool $reset = true, bool $test = false)
    {
        $this->prepareSoftDeleteQuery($reset);

        return $this->builder()->testMode($test)->explain($reset);
    }

    /**
     * Determines whether the current Model query would return at least one row.
     *
     * @return bool|string Returns a SQL string if in test mode.
     */
    public function exists(bool $reset = true, bool $test = false)
    {
        $this->prepareSoftDeleteQuery($reset);

        return $this->builder()->testMode($test)->exists($reset);
    }

    /**
     * Determines whether the current Model query would not return any rows.
     *
     * @return bool|string Returns a SQL string if in test mode.
     */
    public function doesntExist(bool $reset = true, bool $test = false)
    {
        $this->prepareSoftDeleteQuery($reset);

        return $this->builder()->testMode($test)->doesntExist($reset);
    }

    /**
     * Runs the callback with a row reloaded inside a transaction and locked for update.
     *
     * @template TReturn
     *
     * @param callable(object|row_array, static): TReturn $callback
     *
     * @return false|TReturn|null
     */
    public function withLockedRow(BinaryValue|int|string $id, callable $callback): mixed
    {
        return $this->db->transaction(function () use ($id, $callback): mixed {
            $row = $this->findLockedRow($id);

            if ($row === null) {
                return null;
            }

            return $callback($row, $this);
        });
    }

    /**
     * Applies the Model soft-delete constraint before terminal Builder operations.
     */
    private function prepareSoftDeleteQuery(bool $reset): void
    {
        if ($this->tempUseSoftDeletes) {
            $this->builder()->where($this->table . '.' . $this->deletedField, null);
        }

        // When $reset === false, the $tempUseSoftDeletes will be
        // dependent on $useSoftDeletes value because we don't
        // want to add the same "where" condition for the second time.
        $this->tempUseSoftDeletes = $reset
            ? $this->useSoftDeletes
            : ($this->useSoftDeletes ? false : $this->useSoftDeletes);
    }

    /**
     * Reloads a row with a database lock, without allowing find callbacks to short-circuit it.
     */
    private function findLockedRow(BinaryValue|int|string $id): mixed
    {
        $builder                  = $this->builder();
        $tempAllowCallbacks       = $this->tempAllowCallbacks;
        $this->tempAllowCallbacks = false;

        try {
            $builder->lockForUpdate();

            return $this->find($id);
        } catch (Throwable $e) {
            $this->builder            = null;
            $this->tempReturnType     = $this->returnType;
            $this->tempUseSoftDeletes = $this->useSoftDeletes;

            throw $e;
        } finally {
            $this->tempAllowCallbacks = $tempAllowCallbacks;
        }
    }

    /**
     * Iterates over the result set in chunks of the specified size.
     *
     * @param int $size The number of records to retrieve in each chunk.
     *
     * @return Generator<list<array<string, string>>|list<object>>
     */
    private function iterateChunks(int $size): Generator
    {
        $this->assertValidChunkSize($size);

        $total  = $this->builder()->countAllResults(false);
        $offset = 0;

        while ($offset < $total) {
            $builder = clone $this->builder();
            $rows    = $builder->get($size, $offset);

            if (! $rows) {
                throw DataException::forEmptyDataset('chunk');
            }

            $rows = $rows->getResult($this->tempReturnType);

            $offset += $size;

            if ($rows === []) {
                continue;
            }

            yield $rows;
        }
    }

    /**
     * Iterates over the result set in chunks of the specified size ordered by the primary key.
     *
     * @param int $size The number of records to retrieve in each chunk.
     *
     * @return Generator<list<array<string, string>>|list<object>>
     */
    private function iterateChunksById(int $size): Generator
    {
        $this->assertValidChunkSize($size);

        if ($this->primaryKey === '') {
            throw new InvalidArgumentException('ID-based chunking requires a primary key.');
        }

        $builder             = clone $this->builder();
        $qualifiedPrimaryKey = $this->table . '.' . $this->primaryKey;
        $lastPrimaryKey      = null;
        $hasLastPrimaryKey   = false;

        if ($builder->QBOrderBy !== []) {
            throw new InvalidArgumentException('ID-based chunking cannot be used with orderBy().');
        }

        if ($builder->QBGroupBy !== []) {
            throw new InvalidArgumentException('ID-based chunking cannot be used with groupBy().');
        }

        if ($builder->hasLimitOffsetOrUnion()) {
            throw new InvalidArgumentException('ID-based chunking cannot be used with limit(), offset() or union().');
        }

        while (true) {
            $chunkBuilder = clone $builder;

            if ($this->tempUseSoftDeletes) {
                $chunkBuilder->where($this->table . '.' . $this->deletedField, null);
            }

            if ($hasLastPrimaryKey) {
                $chunkBuilder->where($qualifiedPrimaryKey . ' >', $lastPrimaryKey);
            }

            $rows = $chunkBuilder
                ->orderBy($qualifiedPrimaryKey, 'ASC')
                ->get($size);

            if (! $rows) {
                throw DataException::forEmptyDataset('chunkById');
            }

            $rows = $rows->getResult($this->tempReturnType);

            if ($rows === []) {
                return;
            }

            // Chunk rows hold raw database values, and the cursor is used as is.
            // Only a binary key is converted, because the driver's result
            // format is not a valid condition value.
            $lastRow = $rows[array_key_last($rows)];
            if ($this->hasBinaryPrimaryKey()) {
                $lastPrimaryKey = $this->extractIdValue($lastRow);
                if ($lastPrimaryKey !== null) {
                    $lastPrimaryKey = new BinaryValue($this->db->decodeBinary($lastPrimaryKey));
                }
            } else {
                $lastPrimaryKey = $this->getIdValue($lastRow);
            }

            if ($lastPrimaryKey === null) {
                throw new InvalidArgumentException('The primary key must be selected for ID-based chunking.');
            }

            $hasLastPrimaryKey = true;

            yield $rows;

            if (count($rows) < $size) {
                return;
            }
        }
    }

    /**
     * Asserts the chunk size is valid.
     */
    private function assertValidChunkSize(int $size): void
    {
        if ($size <= 0) {
            throw new InvalidArgumentException('$size must be a positive integer.');
        }
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function chunk(int $size, Closure $userFunc)
    {
        foreach ($this->iterateChunks($size) as $rows) {
            foreach ($rows as $row) {
                if ($userFunc($row) === false) {
                    return;
                }
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function chunkById(int $size, Closure $userFunc)
    {
        foreach ($this->iterateChunksById($size) as $rows) {
            foreach ($rows as $row) {
                if ($userFunc($row) === false) {
                    return;
                }
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function chunkRows(int $size, Closure $userFunc): void
    {
        foreach ($this->iterateChunks($size) as $rows) {
            if ($userFunc($rows) === false) {
                return;
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function chunkRowsById(int $size, Closure $userFunc): void
    {
        foreach ($this->iterateChunksById($size) as $rows) {
            if ($userFunc($rows) === false) {
                return;
            }
        }
    }

    /**
     * Provides a shared instance of the Query Builder.
     *
     * @param non-empty-string|null $table
     *
     * @return BaseBuilder
     *
     * @throws ModelException
     */
    public function builder(?string $table = null)
    {
        // Check for an existing Builder
        if ($this->builder instanceof BaseBuilder) {
            // Make sure the requested table matches the builder
            if ((string) $table !== '' && $this->builder->getTable() !== $table) {
                return $this->db->table($table);
            }

            return $this->builder;
        }

        // We're going to force a primary key to exist
        // so we don't have overly convoluted code,
        // and future features are likely to require them.
        if ($this->primaryKey === '') {
            throw ModelException::forNoPrimaryKey(static::class);
        }

        $table = ((string) $table === '') ? $this->table : $table;

        // Ensure we have a good db connection
        if (! $this->db instanceof BaseConnection) {
            $this->db = Database::connect($this->DBGroup);
        }

        $builder = $this->db->table($table);

        // Only consider it "shared" if the table is correct
        if ($table === $this->table) {
            $this->builder = $builder;
        }

        return $builder;
    }

    /**
     * Captures the builder's set() method so that we can validate the
     * data here. This allows it to be used with any of the other
     * builder methods and still get validated data, like replace.
     *
     * @param object|row_array|string           $key    Field name, or an array of field/value pairs, or an object
     * @param bool|float|int|object|string|null $value  Field value, if $key is a single field
     * @param bool|null                         $escape Whether to escape values
     *
     * @return $this
     */
    public function set($key, $value = '', ?bool $escape = null)
    {
        if (is_object($key)) {
            $key = $key instanceof stdClass ? (array) $key : $this->objectToArray($key);
        }

        $data = is_array($key) ? $key : [$key => $value];

        foreach (array_keys($data) as $k) {
            $this->tempData['escape'][$k] = $escape;
        }

        $this->tempData['data'] = array_merge($this->tempData['data'] ?? [], $data);

        return $this;
    }

    #[Override]
    protected function shouldUpdate($row): bool
    {
        if (parent::shouldUpdate($row) === false) {
            return false;
        }

        if ($this->useAutoIncrement === true) {
            return true;
        }

        // When useAutoIncrement feature is disabled, check
        // in the database if given record already exists
        return $this->where($this->primaryKey, $this->getIdValue($row))->countAllResults() === 1;
    }

    #[Override]
    public function insert($row = null, bool $returnID = true)
    {
        if (isset($this->tempData['data'])) {
            if ($row === null) {
                $row = $this->tempData['data'];
            } else {
                $row = $this->transformDataToArray($row, 'insert');
                $row = array_merge($this->tempData['data'], $row);
            }
        }

        $this->escape   = $this->tempData['escape'] ?? [];
        $this->tempData = [];

        return parent::insert($row, $returnID);
    }

    #[Override]
    protected function doProtectFieldsForInsert(array $row): array
    {
        if (! $this->protectFields) {
            return $row;
        }

        if ($this->allowedFields === []) {
            throw DataException::forInvalidAllowedFields(static::class);
        }

        $this->ensureNoDisallowedFields($row, $this->useAutoIncrement === false ? [$this->primaryKey] : []);

        foreach (array_keys($row) as $key) {
            // Do not remove the non-auto-incrementing primary key data.
            if ($this->useAutoIncrement === false && $key === $this->primaryKey) {
                continue;
            }

            if (! in_array($key, $this->allowedFields, true)) {
                unset($row[$key]);
            }
        }

        return $row;
    }

    #[Override]
    protected function doProtectFieldsForUpdate(array $row): array
    {
        $row = $this->doProtectInsertOnlyFieldsForUpdate($row, [$this->primaryKey]);
        $this->ensureNoDisallowedFields($row, [$this->primaryKey]);

        return $this->doProtectFields($row);
    }

    /**
     * Finds the first row matching attributes or inserts a new row.
     *
     * Note: without a DB unique constraint, this is not race-safe.
     *
     * @param array<string, mixed>|object $attributes
     * @param array<string, mixed>|object $values
     *
     * @return array<string, mixed>|false|object
     */
    public function firstOrInsert(array|object $attributes, array|object $values = []): array|false|object
    {
        if (is_object($attributes)) {
            $attributes = $this->transformDataToArray($attributes, 'insert');
        } elseif ($this->converter instanceof DataConverter) {
            $attributes = $this->converter->castBinaryFields($attributes);
        }

        if ($attributes === []) {
            throw new InvalidArgumentException('firstOrInsert() requires non-empty $attributes.');
        }

        $row = $this->where($attributes)->first();
        if ($row !== null) {
            return $row;
        }

        if (is_object($values)) {
            $values = $this->transformDataToArray($values, 'insert');
        }

        $data = array_merge($attributes, $values);

        try {
            $id = $this->insert($data);
        } catch (UniqueConstraintViolationException) {
            return $this->where($attributes)->first() ?? false;
        }

        if ($id === false) {
            if ($this->db->getLastException() instanceof UniqueConstraintViolationException) {
                return $this->where($attributes)->first() ?? false;
            }

            return false;
        }

        return $this->where($this->primaryKey, $id)->first() ?? false;
    }

    #[Override]
    protected function doProtectFieldsForReplace(array $row): array
    {
        $primaryKey   = array_intersect_key($row, [$this->primaryKey => true]);
        $protectedRow = $this->doProtectFields($row);

        // Reject data reduced to an identifier, but preserve explicit identifier-only calls.
        if ($row !== $primaryKey && array_diff_key($protectedRow, $primaryKey) === []) {
            throw DataException::forEmptyDataset('replace');
        }

        $protectedRow += $primaryKey;

        // PostgreSQL's replace() uses the first field to match an existing row.
        return array_replace(array_intersect_key($row, $protectedRow), $protectedRow);
    }

    #[Override]
    public function update($id = null, $row = null): bool
    {
        if (isset($this->tempData['data'])) {
            if ($row === null) {
                $row = $this->tempData['data'];
            } else {
                $row = $this->transformDataToArray($row, 'update');
                $row = array_merge($this->tempData['data'], $row);
            }
        }

        $this->escape   = $this->tempData['escape'] ?? [];
        $this->tempData = [];

        return parent::update($this->prepareBinaryId($id, allowRawSql: true), $row);
    }

    /**
     * Provides/instantiates the builder/db connection and model's table/primary key names and return type.
     *
     * @return mixed
     */
    #[Override]
    public function __get(string $name)
    {
        if (parent::__isset($name)) {
            return parent::__get($name);
        }

        return $this->builder()->{$name} ?? null;
    }

    /**
     * Checks for the existence of properties across this model, builder, and db connection.
     */
    #[Override]
    public function __isset(string $name): bool
    {
        if (parent::__isset($name)) {
            return true;
        }

        return isset($this->builder()->{$name});
    }

    /**
     * Provides direct access to method in the builder (if available)
     * and the database connection.
     *
     * @return mixed
     */
    #[Override]
    public function __call(string $name, array $params)
    {
        $builder = $this->builder();
        $result  = null;

        if (method_exists($this->db, $name)) {
            $result = $this->db->{$name}(...$params);
        } elseif (method_exists($builder, $name)) {
            $this->checkBuilderMethod($name);

            $result = $builder->{$name}(...$params);
        } else {
            throw new BadMethodCallException('Call to undefined method ' . static::class . '::' . $name);
        }

        if ($result instanceof BaseBuilder) {
            return $this;
        }

        return $result;
    }

    /**
     * Checks the Builder method name that should not be used in the Model.
     */
    private function checkBuilderMethod(string $name): void
    {
        if (in_array($name, $this->builderMethodsNotAvailable, true)) {
            throw ModelException::forMethodNotAvailable(static::class, $name . '()');
        }
    }
}
