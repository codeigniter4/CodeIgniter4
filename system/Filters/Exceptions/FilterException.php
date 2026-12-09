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

namespace CodeIgniter\Filters\Exceptions;

use CodeIgniter\Exceptions\ConfigException;

/**
 * FilterException
 */
class FilterException extends ConfigException
{
    /**
     * Thrown when the provided alias is not within
     * the list of configured filter aliases.
     */
    public static function forNoAlias(string $alias): static
    {
        return new static(lang('Filters.noFilter', [$alias]));
    }

    /**
     * Thrown when the filter class does not implement FilterInterface.
     */
    public static function forIncorrectInterface(string $class): static
    {
        return new static(lang('Filters.incorrectInterface', [$class]));
    }
}
