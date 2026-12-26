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

namespace CodeIgniter\Database\Exceptions;

use CodeIgniter\Exceptions\DebugTraceableTrait;
use CodeIgniter\Exceptions\RuntimeException;

class DataException extends RuntimeException implements ExceptionInterface
{
    use DebugTraceableTrait;

    /**
     * Used by the Model's trigger() method when the callback cannot be found.
     */
    public static function forInvalidMethodTriggered(string $method): static
    {
        return new static(lang('Database.invalidEvent', [$method]));
    }

    public static function forInvalidBinaryValue(string $event, string $field): static
    {
        return new static(lang('Database.invalidBinaryValue', [$event, $field]));
    }

    /**
     * Used by Model's insert/update methods when there isn't
     * any data to actually work with.
     */
    public static function forEmptyDataset(string $mode): static
    {
        return new static(lang('Database.emptyDataset', [$mode]));
    }

    /**
     * Used by Model's insert/update methods when there is no
     * primary key defined and Model has option `useAutoIncrement`
     * set to false.
     */
    public static function forEmptyPrimaryKey(string $mode): static
    {
        return new static(lang('Database.emptyPrimaryKey', [$mode]));
    }

    /**
     * Thrown when an argument for one of the Model's methods
     * were empty or otherwise invalid, and they could not be
     * to work correctly for that method.
     */
    public static function forInvalidArgument(string $argument): static
    {
        return new static(lang('Database.invalidArgument', [$argument]));
    }

    public static function forInvalidAllowedFields(string $model): static
    {
        return new static(lang('Database.invalidAllowedFields', [$model]));
    }

    /**
     * @param list<string> $fields
     */
    public static function forDisallowedFields(string $model, array $fields): static
    {
        return new static(lang('Database.disallowedFields', [$model, implode(', ', $fields)]));
    }

    /**
     * @param list<string> $fields
     */
    public static function forInsertOnlyFields(string $model, array $fields): static
    {
        return new static(lang('Database.insertOnlyFields', [$model, implode(', ', $fields)]));
    }

    public static function forTableNotFound(string $table): static
    {
        return new static(lang('Database.tableNotFound', [$table]));
    }

    public static function forEmptyInputGiven(string $argument): static
    {
        return new static(lang('Database.forEmptyInputGiven', [$argument]));
    }

    public static function forFindColumnHaveMultipleColumns(): static
    {
        return new static(lang('Database.forFindColumnHaveMultipleColumns'));
    }
}
